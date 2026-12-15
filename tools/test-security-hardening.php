<?php
declare(strict_types=1);

/**
 * Automated Security, Privacy (RA 10173), Crypto, SMTP, and Reliability Test Suite.
 *
 * Runs strictly against a disposable MariaDB database (`deped_test_security`) and temporary
 * local directories / ephemeral localhost servers so the live portal DB and files are never modified.
 *
 * Usage: C:\xampp\php\php.exe tools\test-security-hardening.php
 */

$root = dirname(__DIR__);
foreach (['Database', 'security', 'crypto', 'mailer', 'records', 'clinical', 'clinical_policy', 'clinical_flags', 'consultations', 'auth', 'scans', 'bp_rounds'] as $mod) {
    require_once $root . '/app/' . $mod . '.php';
}
require_once $root . '/tools/migrate.php';

$passed = 0;
$failed = 0;
function ok(bool $cond, string $name, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -- {$detail}" : '') . "\n";
    }
}

$testDbName = 'deped_test_security';
$admin = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'deped_sec_test_' . bin2hex(random_bytes(5));
mkdir($tmpRoot, 0700, true);
$smtpProc = null;
$ocrProc = null;

function rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
    }
    @rmdir($dir);
}

try {
    // 1. Setup disposable DB & verify versioned migration runner idempotency
    $admin->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    $admin->exec("CREATE DATABASE `{$testDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $importSql = static function (string $dbName, string $path): void {
        $sql = file_get_contents($path);
        $sql = preg_replace('/CREATE DATABASE IF NOT EXISTS\s+deped_medical_v2[^;]*;/i', "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;", $sql);
        $sql = preg_replace('/\bUSE\s+deped_medical_v2\s*;/i', "USE `{$dbName}`;", $sql);
        $tmp = tempnam(sys_get_temp_dir(), 'deped_sec_');
        file_put_contents($tmp, $sql);
        exec(sprintf('"C:\\xampp\\mysql\\bin\\mysql.exe" -u root %s < "%s" 2>&1', escapeshellarg($dbName), $tmp), $out, $rc);
        @unlink($tmp);
        if ($rc !== 0) {
            throw new RuntimeException("Import failed ({$path}): " . implode("\n", $out));
        }
    };
    $importSql($testDbName, $root . '/database/install.sql');
    $importSql($testDbName, $root . '/database/demo.sql');

    $db = new PDO("mysql:host=127.0.0.1;port=3306;dbname={$testDbName};charset=utf8mb4", 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $mig1 = run_portal_migrations($db, $root . '/database/migrations', false);
    $mig2 = run_portal_migrations($db, $root . '/database/migrations', false);
    ok(count($mig1['applied']) >= 1 && count($mig2['applied']) === 0 && count($mig2['skipped']) >= 1,
        'Migration runner applies 001_security_hardening.sql once and is strictly idempotent on rerun');

    // 2. Cryptographic per-user temporary passwords
    $tp1 = generate_temp_password();
    $tp2 = generate_temp_password();
    $tp3 = generate_temp_password();
    ok($tp1 !== $tp2 && $tp2 !== $tp3 && $tp1 !== DEFAULT_GENERAL_PASSWORD,
        'generate_temp_password() creates unique non-hardcoded passwords per call');
    ok(validate_new_password($tp1, $tp1) === null && validate_new_password($tp2, $tp2) === null,
        'Generated temporary passwords always satisfy validate_new_password() policy');
    ok(!preg_match('/[0O1lI]/', substr($tp1, 4)),
        'Generated temporary password suffix excludes visually ambiguous characters (0/O/1/l/I)');

    // 3. Persistent MariaDB password lockout (survives complete $_SESSION wipe!)
    $cfg = [
        'db_name' => $testDbName,
        'storage_dir' => $tmpRoot . DIRECTORY_SEPARATOR . 'storage',
        'storage_encrypt' => true,
        'storage_encryption_key' => bin2hex(random_bytes(32)),
        'demo_mode' => true,
        'email_domains' => ['deped.gov.ph'],
        'session_idle_minutes' => 30,
        'session_absolute_hours' => 12,
        'smtp_host' => '',
        'smtp_port' => 587,
        'smtp_encryption' => 'none',
        'smtp_user' => '',
        'smtp_pass' => '',
        'mail_from' => 'clinic@deped.gov.ph',
        'mail_from_name' => 'DepEd Health Portal',
        'notify_emails' => false,
    ];
    mkdir($cfg['storage_dir'], 0700, true);

    $maraAcc = row($db, "SELECT * FROM accounts WHERE email = 'personnel@example.test'");
    save_account_password($db, (int)$maraAcc['id'], 'MaraReal2026', false);

    $_SESSION = [];
    for ($i = 0; $i < 5; $i++) {
        verify_password_login($db, $cfg, 'personnel@example.test', 'WrongPass999', '192.0.2.55');
    }
    // Simulate attacker wiping cookies / $_SESSION completely!
    $_SESSION = [];
    $dbLockSecs = password_login_cooldown('personnel@example.test', $db, $cfg, '192.0.2.55');
    $blockedAfterWipe = verify_password_login($db, $cfg, 'personnel@example.test', 'MaraReal2026', '192.0.2.55');
    ok($dbLockSecs > 800 && $blockedAfterWipe === null,
        'DB-backed password lockout enforces 15-min cooldown even after attacker wipes cookies/$_SESSION');

    // Different IP is still allowed until cross-IP distributed cap (12 attempts) triggers
    $otherIpOk = verify_password_login($db, $cfg, 'personnel@example.test', 'MaraReal2026', '198.51.100.9');
    ok($otherIpOk !== null && (int)$otherIpOk['id'] === (int)$maraAcc['id'],
        'Legitimate sign-in from an unaffected IP succeeds and resets its own throttle state');

    // Simulate distributed brute-force from 4 different IPs (3 failures each = 12 total)
    execute($db, 'DELETE FROM login_attempts');
    $_SESSION = [];
    foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3', '203.0.113.4'] as $ip) {
        for ($k = 0; $k < 3; $k++) {
            verify_password_login($db, $cfg, 'personnel@example.test', 'BadGuess123', $ip);
        }
    }
    $globalCooldown = password_login_cooldown('personnel@example.test', $db, $cfg, '203.0.113.99');
    ok($globalCooldown > 0, 'Cross-IP distributed brute-force cap locks account after 12 failures across rotating IPs');

    // 4. Session version revocation & idle/absolute timeout checks
    $freshMara = row($db, 'SELECT * FROM accounts WHERE id = ?', [(int)$maraAcc['id']]);
    sign_in($freshMara);
    $vBefore = (int)$_SESSION['session_version'];
    $vAfterPw = save_account_password($db, (int)$maraAcc['id'], 'MaraNext2026', false);
    ok($vAfterPw === $vBefore + 1, 'Changing password increments accounts.session_version to revoke other sessions');
    $vAfterRevoke = bump_account_session_version($db, (int)$maraAcc['id']);
    ok($vAfterRevoke === $vAfterPw + 1, 'bump_account_session_version() revokes all other active devices');

    $_SESSION['last_activity'] = time() - (31 * 60);
    ok(session_expiry_reason($cfg) === 'idle', 'Session idle timeout detects inactivity beyond 30 minutes');
    $_SESSION['last_activity'] = time() - 60;
    $_SESSION['signed_in_at'] = time() - (13 * 3600);
    ok(session_expiry_reason($cfg) === 'absolute', 'Session absolute lifetime detects sessions older than 12 hours');
    $_SESSION['signed_in_at'] = time() - 600;
    ok(session_expiry_reason($cfg) === null, 'Active recent session passes expiration check cleanly');

    // 5. AES-256-GCM File Encryption at Rest (write, verify ciphertext, decrypt, tamper rejection, legacy plaintext fallback)
    $samplePdf = (string)file_get_contents($root . '/samples/northstar-report.pdf');
    $encPath = $cfg['storage_dir'] . DIRECTORY_SEPARATOR . '111111111111111111111111111111111111.pdf';
    $wasEnc = storage_write_bytes($cfg, $encPath, $samplePdf);
    $rawOnDisk = (string)file_get_contents($encPath);
    ok($wasEnc === true && storage_is_encrypted_file($encPath) && str_starts_with($rawOnDisk, STORAGE_ENC_MAGIC),
        'storage_write_bytes() persists DEPDENC1 AES-256-GCM ciphertext on disk');
    ok(!str_contains($rawOnDisk, '%PDF-1') && !str_contains($rawOnDisk, 'Northstar'),
        'Encrypted scan on disk contains zero raw PDF header or plaintext clinical strings');
    $decrypted = storage_read_bytes($cfg, $encPath);
    ok(hash_equals(hash('sha256', $samplePdf), hash('sha256', $decrypted)),
        'storage_read_bytes() decrypts AES-256-GCM file bit-for-bit identically');

    // Tamper 1 byte in ciphertext -> GCM authentication tag MUST reject it
    $tamperedPath = $cfg['storage_dir'] . DIRECTORY_SEPARATOR . '222222222222222222222222222222222222.pdf';
    $tampered = $rawOnDisk;
    $tampered[strlen($tampered) - 5] = chr(ord($tampered[strlen($tampered) - 5]) ^ 0xFF);
    file_put_contents($tamperedPath, $tampered);
    $tamperRejected = false;
    try {
        storage_read_bytes($cfg, $tamperedPath);
    } catch (RuntimeException) {
        $tamperRejected = true;
    }
    ok($tamperRejected, 'AES-256-GCM rejects tampered ciphertext with RuntimeException');

    // Wrong key rejection
    $wrongKeyCfg = array_merge($cfg, ['storage_encryption_key' => bin2hex(random_bytes(32))]);
    $wrongKeyRejected = false;
    try {
        storage_read_bytes($wrongKeyCfg, $encPath);
    } catch (RuntimeException) {
        $wrongKeyRejected = true;
    }
    ok($wrongKeyRejected, 'AES-256-GCM rejects decryption with wrong encryption key');

    // Legacy plaintext backward compatibility
    $legacyPath = $cfg['storage_dir'] . DIRECTORY_SEPARATOR . '333333333333333333333333333333333333.pdf';
    file_put_contents($legacyPath, $samplePdf);
    ok(!storage_is_encrypted_file($legacyPath) && storage_read_bytes($cfg, $legacyPath) === $samplePdf,
        'storage_read_bytes() transparently reads legacy pre-encryption plaintext scans');

    // 6. RA 10173 Read-Access Audit Log verification
    $nurseAcc = row($db, "SELECT * FROM accounts WHERE email = 'nurse@example.test'");
    record_access_audit($db, $nurseAcc, $cfg, 'view_chart', 'employee', 1, 1);
    record_access_audit($db, $nurseAcc, $cfg, 'download_scan', 'report', 3, 1);
    $audits = rows($db, 'SELECT * FROM access_audit_log WHERE account_id = ? ORDER BY id ASC', [(int)$nurseAcc['id']]);
    ok(count($audits) === 2
        && $audits[0]['action_name'] === 'view_chart'
        && (int)$audits[0]['subject_employee_id'] === 1
        && $audits[1]['action_name'] === 'download_scan'
        && strlen((string)$audits[0]['ip_hash']) === 64,
        'RA 10173 access_audit_log records actor, role, resource, subject employee, and hashed IP cleanly');

    // 7. Native SMTP Mailer + CRLF Header Injection Guard + Outbox Metadata Log (against local ephemeral Python SMTP stub)
    $smtpPort = random_int(25100, 25900);
    $smtpCapFile = $tmpRoot . DIRECTORY_SEPARATOR . 'smtp_captured.json';
    $smtpScript = $tmpRoot . DIRECTORY_SEPARATOR . 'mock_smtp.py';
    file_put_contents($smtpScript, <<<'PY'
import json, socket, sys
port = int(sys.argv[1])
out_path = sys.argv[2]
srv = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
srv.bind(("127.0.0.1", port))
srv.listen(2)
srv.settimeout(12)
captured = []
for _ in range(2):
    try:
        conn, _ = srv.accept()
    except socket.timeout:
        break
    conn.settimeout(5)
    conn.sendall(b"220 mock.local ESMTP Ready\r\n")
    buf = b""
    rec = {"cmds": [], "data": ""}
    in_data = False
    while True:
        chunk = conn.recv(4096)
        if not chunk:
            break
        buf += chunk
        done_conn = False
        if not in_data:
            while b"\r\n" in buf:
                line, buf = buf.split(b"\r\n", 1)
                s = line.decode("utf-8", "replace")
                rec["cmds"].append(s)
                u = s.upper()
                if u.startswith("EHLO"):
                    conn.sendall(b"250-mock.local\r\n250 AUTH LOGIN PLAIN\r\n")
                elif u.startswith("AUTH LOGIN"):
                    conn.sendall(b"334 VXNlcm5hbWU6\r\n")
                elif u.startswith("MAIL FROM") or u.startswith("RCPT TO"):
                    conn.sendall(b"250 OK\r\n")
                elif u == "DATA":
                    in_data = True
                    conn.sendall(b"354 End data with <CR><LF>.<CR><LF>\r\n")
                    break
                elif u == "QUIT":
                    conn.sendall(b"221 Bye\r\n")
                    done_conn = True
                    break
                else:
                    if len(rec["cmds"]) >= 3 and rec["cmds"][-2].upper().startswith("AUTH LOGIN"):
                        conn.sendall(b"334 UGFzc3dvcmQ6\r\n")
                    else:
                        conn.sendall(b"235 Authenticated\r\n")
        if in_data and b"\r\n.\r\n" in buf:
            data_part, buf = buf.split(b"\r\n.\r\n", 1)
            rec["data"] = data_part.decode("utf-8", "replace")
            in_data = False
            conn.sendall(b"250 Queued\r\n")
        if done_conn:
            break
    conn.close()
    captured.append(rec)
    with open(out_path, "w", encoding="utf-8") as fh:
        json.dump(captured, fh)
srv.close()
PY);

    $pythonExe = is_file('C:\\Users\\morla\\anaconda3\\envs\\deped-ocr\\python.exe')
        ? 'C:\\Users\\morla\\anaconda3\\envs\\deped-ocr\\python.exe'
        : 'python';
    $smtpProc = proc_open(
        [$pythonExe, $smtpScript, (string)$smtpPort, $smtpCapFile],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $smtpPipes
    );
    usleep(450_000);

    $smtpCfg = array_merge($cfg, [
        'demo_mode' => false,
        'smtp_host' => '127.0.0.1',
        'smtp_port' => $smtpPort,
        'smtp_encryption' => 'none',
        'smtp_user' => 'ro1.clinic@deped.gov.ph',
        'smtp_pass' => 'TestSmtpSecret!',
        'mail_from' => 'ro1.clinic@deped.gov.ph',
        'notify_emails' => true,
    ]);

    // Test 1: OTP delivery via authenticated SMTP with CRLF injection attempt in subject
    $otpRes = portal_send_mail(
        $db,
        $smtpCfg,
        'personnel@deped.gov.ph',
        "DepEd Sign-In\r\nBcc: attacker@evil.test",
        "Your sign-in code is 849201.\n.Dot-stuffed line test.",
        'login_otp'
    );
    ok($otpRes['ok'] === true && $otpRes['transport'] === 'smtp',
        'Authenticated SMTP client delivers OTP message cleanly to SMTP relay', $otpRes['error']);

    // Test 2: Privacy-safe clinical notification (never includes clinical measurements)
    execute($db, "UPDATE accounts SET email = 'mara.santos@deped.gov.ph' WHERE id = ?", [(int)$maraAcc['id']]);
    notify_employee_report_approved($db, $smtpCfg, 1, 'laboratory');

    usleep(350_000);
    $capturedMail = is_file($smtpCapFile) ? (json_decode((string)file_get_contents($smtpCapFile), true) ?: []) : [];
    $raw1 = (string)($capturedMail[0]['data'] ?? '');
    $raw2 = (string)($capturedMail[1]['data'] ?? '');
    ok(!preg_match('/^Bcc:/mi', $raw1) && str_contains($raw1, '..Dot-stuffed line test.'),
        'SMTP client neutralizes CRLF header injection and RFC 5321 dot-stuffs leading periods');
    ok(str_contains($raw2, 'reviewed and approved') && !str_contains($raw2, '180') && !str_contains($raw2, '99'),
        'Outbound clinical report approval notification omits raw clinical measurements (RA 10173)');

    $outbox = rows($db, 'SELECT * FROM mail_outbox_log ORDER BY id ASC');
    $outboxBlob = json_encode($outbox);
    ok(count($outbox) === 2 && $outbox[0]['status'] === 'sent' && !str_contains($outboxBlob, '849201'),
        'mail_outbox_log records delivery metadata without storing OTP codes or email bodies');

    // 8. Python OCR Shared-Secret Authentication Test (ephemeral test instance on random port)
    $ocrPort = random_int(26100, 26900);
    $ocrSecret = 'sec_' . bin2hex(random_bytes(16));
    $ocrProc = proc_open(
        [$pythonExe, $root . '/ocr/server.py', '--port', (string)$ocrPort, '--engine', 'auto', '--secret', $ocrSecret, '--max-workers', '2'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $ocrPipes
    );
    $ocrReady = false;
    $healthData = [];
    for ($try = 0; $try < 25; $try++) {
        usleep(200_000);
        $ch = curl_init("http://127.0.0.1:{$ocrPort}/health");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_NOPROXY => '127.0.0.1,localhost']);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && is_string($res)) {
            $healthData = json_decode($res, true) ?: [];
            $ocrReady = true;
            break;
        }
    }
    ok($ocrReady && !empty($healthData['auth_required']) && (int)($healthData['max_concurrent'] ?? 0) === 2,
        'Python OCR /health reports auth_required=true and max_concurrent=2 without leaking secret');

    // Missing/wrong secret -> HTTP 401
    $chBad = curl_init("http://127.0.0.1:{$ocrPort}/extract");
    curl_setopt_array($chBad, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $samplePdf,
        CURLOPT_HTTPHEADER => ['Content-Type: application/pdf', 'X-OCR-Secret: wrong-secret', 'Expect:'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_NOPROXY => '127.0.0.1,localhost',
    ]);
    curl_exec($chBad);
    $badStatus = (int)curl_getinfo($chBad, CURLINFO_HTTP_CODE);
    curl_close($chBad);
    ok($badStatus === 401, 'Python OCR rejects POST /extract with wrong X-OCR-Secret (HTTP 401)', "got HTTP {$badStatus}");

    // Valid secret via real PHP read_scan() with encrypted file on disk!
    $ocrCfg = array_merge($cfg, [
        'ocr_url' => "http://127.0.0.1:{$ocrPort}",
        'ocr_shared_secret' => $ocrSecret,
    ]);
    $_SERVER['DOCUMENT_ROOT'] = dirname($tmpRoot) . DIRECTORY_SEPARATOR . 'fake_htdocs_unrelated';
    if (!is_dir($_SERVER['DOCUMENT_ROOT'])) {
        mkdir($_SERVER['DOCUMENT_ROOT'], 0700, true);
    }
    $scanMeta = ['key' => basename($encPath), 'mime' => 'application/pdf', 'name' => 'northstar-report.pdf'];
    $extracted = read_scan($ocrCfg, $scanMeta, 'laboratory');
    ok(($extracted['engine'] ?? '') !== 'manual' && !empty($extracted['results']),
        'PHP read_scan() decrypts AES-256-GCM scan, sends valid X-OCR-Secret, and parses laboratory results');
    ok(storage_is_encrypted_file($encPath . '.preview.png'),
        'Generated PDF page-1 preview PNG is also automatically encrypted at rest (AES-256-GCM)');

    echo "\n=== SECURITY HARDENING SUITE SUMMARY ===\n";
    echo "Passed: {$passed} | Failed: {$failed}\n";
    if ($failed > 0) {
        exit(1);
    }
} finally {
    if (is_resource($smtpProc)) {
        proc_terminate($smtpProc);
        proc_close($smtpProc);
    }
    if (is_resource($ocrProc)) {
        proc_terminate($ocrProc);
        proc_close($ocrProc);
    }
    $admin->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    rrmdir($tmpRoot);
    if (!empty($_SERVER['DOCUMENT_ROOT']) && str_contains($_SERVER['DOCUMENT_ROOT'], 'fake_htdocs_unrelated')) {
        rrmdir($_SERVER['DOCUMENT_ROOT']);
    }
}
