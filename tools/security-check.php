<?php
declare(strict_types=1);

/**
 * Pre-Deployment Security & Readiness Self-Check for DepEd RO I Employee Health Portal.
 *
 * Audits environment configuration, schema migrations, AES-256-GCM storage encryption,
 * TLS SMTP configuration, OCR shared-secret alignment, session limits, and PHP extensions.
 *
 * Usage:
 *   C:\xampp\php\php.exe tools\security-check.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
require_once $root . '/app/Database.php';
require_once $root . '/app/crypto.php';
require_once $root . '/tools/migrate.php';

$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}

$pass = 0;
$warn = 0;
$fail = 0;

$report = static function (string $level, string $title, string $detail) use (&$pass, &$warn, &$fail): void {
    if ($level === 'PASS') {
        $pass++;
    } elseif ($level === 'WARN') {
        $warn++;
    } else {
        $fail++;
    }
    echo sprintf("[%-4s] %-34s %s\n", $level, $title, $detail);
};

echo "=== DepEd RO I Employee Health Portal — Security & Readiness Check ===\n\n";

// 1. Required PHP extensions
$reqExt = ['pdo_mysql', 'openssl', 'curl', 'gd', 'fileinfo', 'mbstring'];
$missingExt = array_values(array_filter($reqExt, static fn(string $e): bool => !extension_loaded($e)));
if (!$missingExt) {
    $report('PASS', 'PHP extensions', implode(', ', $reqExt) . ' loaded');
} else {
    $report('FAIL', 'PHP extensions', 'Missing: ' . implode(', ', $missingExt));
}

// 2. Demo mode & DB credentials
if (empty($config['demo_mode'])) {
    $report('PASS', 'Demo mode', 'Disabled (production mode active)');
} else {
    $report('WARN', 'Demo mode', 'Enabled (practice OTP codes & @example.test allowed — set demo_mode=false before go-live)');
}

if (strtolower((string)$config['db_user']) === 'root' || (string)$config['db_password'] === '') {
    $report('WARN', 'Database credentials', 'Using root or empty DB password — create a dedicated least-privilege DB user for production');
} else {
    $report('PASS', 'Database credentials', 'Non-root user with password configured');
}

// 3. Database connectivity & migrations
try {
    $db = Database::getInstance($config);
    $mig = run_portal_migrations($db, $root . '/database/migrations', true);
    if (!$mig['pending']) {
        $report('PASS', 'Schema migrations', count($mig['skipped']) . ' applied, 0 pending');
    } else {
        $report('FAIL', 'Schema migrations', count($mig['pending']) . ' pending (' . implode(', ', $mig['pending']) . ') — run php tools/migrate.php');
    }
    $tempCount = (int)$db->query('SELECT COUNT(*) FROM accounts WHERE enabled = 1 AND must_change_password = 1')->fetchColumn();
    $ictCount = (int)$db->query("SELECT COUNT(*) FROM accounts WHERE enabled = 1 AND role = 'ict'")->fetchColumn();
    $report($ictCount > 0 ? 'PASS' : 'FAIL', 'Active ICT administrators', "{$ictCount} active ICT admin(s); {$tempCount} active account(s) still on temporary password");
} catch (Throwable $e) {
    $report('FAIL', 'Database connectivity', $e->getMessage());
}

// 4. Storage directory & AES-256-GCM encryption
$storageDir = (string)$config['storage_dir'];
$appReal = realpath($root);
$storReal = is_dir($storageDir) ? realpath($storageDir) : false;
if ($storReal !== false && $appReal !== false) {
    $normA = strtolower(str_replace('\\', '/', $appReal)) . '/';
    $normS = strtolower(str_replace('\\', '/', $storReal)) . '/';
    if (str_starts_with($normS, $normA)) {
        $report('FAIL', 'Private storage location', "Storage directory sits inside project/webroot ({$storReal})");
    } else {
        $report('PASS', 'Private storage location', "Outside project directory ({$storReal})");
    }
} else {
    $report('WARN', 'Private storage location', "Directory not created yet ({$storageDir})");
}

if (!empty($config['storage_encrypt'])) {
    try {
        $key = storage_crypto_key($config);
        $explicit = trim((string)($config['storage_encryption_key'] ?? '')) !== '';
        $plainScans = 0;
        $encScans = 0;
        if ($storReal !== false) {
            foreach (scandir($storReal) ?: [] as $entry) {
                if (preg_match('/\A[a-f0-9]{36}\.(pdf|jpg|png)(?:\.preview\.png)?\z/', $entry)) {
                    $full = $storReal . DIRECTORY_SEPARATOR . $entry;
                    if (storage_is_encrypted_file($full)) {
                        $encScans++;
                    } else {
                        $plainScans++;
                    }
                }
            }
        }
        $keySrc = $explicit ? 'explicit config/env key' : 'auto-managed .storage.key';
        if ($key !== null && $plainScans === 0) {
            $report('PASS', 'Scan encryption (AES-256-GCM)', "Active ({$keySrc}); {$encScans} encrypted, 0 legacy plaintext");
        } elseif ($key !== null) {
            $report('WARN', 'Scan encryption (AES-256-GCM)', "Active ({$keySrc}), but {$plainScans} legacy plaintext scan(s) remain — run php tools/encrypt-existing-scans.php");
        } else {
            $report('FAIL', 'Scan encryption (AES-256-GCM)', 'OpenSSL AES-256-GCM unavailable');
        }
    } catch (Throwable $e) {
        $report('FAIL', 'Scan encryption (AES-256-GCM)', $e->getMessage());
    }
} else {
    $report('WARN', 'Scan encryption (AES-256-GCM)', 'Disabled via storage_encrypt=false');
}

// 5. Session timeout policy
$idleMins = (int)($config['session_idle_minutes'] ?? 30);
$absHours = (int)($config['session_absolute_hours'] ?? 12);
$report($idleMins <= 60 ? 'PASS' : 'WARN', 'Session expiration policy', "Idle timeout {$idleMins} min · absolute max {$absHours} h");

// 6. SMTP transport configuration
$smtpHost = trim((string)($config['smtp_host'] ?? ''));
$smtpEnc = strtolower((string)($config['smtp_encryption'] ?? 'tls'));
if ($smtpHost !== '' && in_array($smtpEnc, ['tls', 'ssl'], true)) {
    $report('PASS', 'Outbound SMTP transport', "{$smtpHost}:{$config['smtp_port']} ({$smtpEnc})");
} elseif ($smtpHost !== '') {
    $report('WARN', 'Outbound SMTP transport', "{$smtpHost}:{$config['smtp_port']} without TLS/SSL encryption");
} else {
    $report('WARN', 'Outbound SMTP transport', 'No SMTP_HOST configured — OTP & clinic notification emails require TLS SMTP in production');
}

// 7. Python OCR service health & shared secret alignment
$ocrUrl = rtrim((string)$config['ocr_url'], '/') . '/health';
$phpHasSecret = trim((string)($config['ocr_shared_secret'] ?? '')) !== '';
$ch = curl_init($ocrUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 2,
    CURLOPT_TIMEOUT => 4,
    CURLOPT_NOPROXY => '127.0.0.1,localhost,::1',
]);
$ocrRaw = curl_exec($ch);
$ocrCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if (is_string($ocrRaw) && $ocrCode === 200) {
    $ocrJson = json_decode($ocrRaw, true) ?: [];
    $eng = (string)($ocrJson['active_image_engine'] ?? 'unknown');
    $srvAuth = !empty($ocrJson['auth_required']);
    if ($phpHasSecret && $srvAuth) {
        $report('PASS', 'Python OCR service', "Online (engine={$eng}, shared-secret auth enabled)");
    } elseif ($phpHasSecret !== $srvAuth) {
        $report('FAIL', 'Python OCR service', 'Shared-secret mismatch between PHP config and running ocr/server.py!');
    } else {
        $report('WARN', 'Python OCR service', "Online (engine={$eng}), but OCR_SHARED_SECRET is unset (recommended for production)");
    }
} else {
    $report('WARN', 'Python OCR service', "Offline or unreachable at {$ocrUrl}");
}

echo "\nSummary: {$pass} PASS | {$warn} WARN | {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
