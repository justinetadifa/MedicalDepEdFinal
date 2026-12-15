<?php
declare(strict_types=1);

/**
 * Zero-dependency authenticated TLS SMTP mailer and privacy-safe clinical email notifications.
 *
 * Security & RA 10173 guarantees:
 * - Strictly sanitizes all email headers against CR/LF/NUL header injection.
 * - Supports STARTTLS (port 587), implicit SMTPS (port 465), and local plain relay ('none')
 *   using native PHP streams + TLS 1.2/1.3 without external Composer dependencies.
 * - Logs strictly metadata (recipient domain, purpose, transport, status, short error code)
 *   into `mail_outbox_log` — never persists OTP codes, passwords, or clinical details.
 * - Clinical notifications never include lab measurements, diagnoses, or private notes.
 */

/** Strip CR, LF, and NUL bytes to prevent RFC 5322 email header injection. */
function mail_sanitize_header(string $value): string
{
    return trim((string)preg_replace('/[\r\n\0]+/', ' ', $value));
}

/** Read a complete (potentially multi-line) SMTP status response: [code, text]. */
function smtp_read_response($stream): array
{
    $lines = [];
    $code = 0;
    while (!feof($stream)) {
        $line = fgets($stream, 4096);
        if ($line === false) {
            break;
        }
        $lines[] = rtrim($line, "\r\n");
        if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
            $code = (int)$m[1];
            if ($m[2] === ' ') {
                break;
            }
        } else {
            break;
        }
    }
    return [$code, implode("\n", $lines)];
}

/** Write one SMTP command line and read its response. */
function smtp_command($stream, string $cmd): array
{
    if (@fwrite($stream, $cmd . "\r\n") === false) {
        return [0, 'Write failed'];
    }
    return smtp_read_response($stream);
}

/**
 * Send a UTF-8 plain-text email directly through an SMTP relay with optional STARTTLS/SMTPS and AUTH.
 * Returns ['ok' => bool, 'transport' => 'smtp', 'error' => string].
 */
function smtp_send_mail(array $config, string $to, string $subject, string $body): array
{
    $host = mail_sanitize_header((string)($config['smtp_host'] ?? ''));
    $port = max(1, (int)($config['smtp_port'] ?? 587));
    $enc = strtolower(trim((string)($config['smtp_encryption'] ?? 'tls')));
    $user = (string)($config['smtp_user'] ?? '');
    $pass = (string)($config['smtp_pass'] ?? '');
    $timeout = max(3, (int)($config['smtp_timeout'] ?? 8));
    $fromEmail = mail_sanitize_header((string)($config['mail_from'] ?? ''));
    if ($fromEmail === '' && filter_var($user, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = $user;
    }
    $fromName = mail_sanitize_header((string)($config['mail_from_name'] ?? 'DepEd RO I Employee Health Portal'));
    $toClean = mail_sanitize_header($to);
    $subjectClean = mail_sanitize_header($subject);

    if ($host === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL) || !filter_var($toClean, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'transport' => 'smtp', 'error' => 'Invalid SMTP host or sender/recipient address'];
    }

    $verifyPeer = ($config['smtp_verify_peer'] ?? true) !== false;
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => $verifyPeer,
            'verify_peer_name' => $verifyPeer,
            'allow_self_signed' => !$verifyPeer,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ],
    ]);

    $scheme = $enc === 'ssl' ? 'ssl://' : 'tcp://';
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($scheme . $host . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$socket) {
        return ['ok' => false, 'transport' => 'smtp', 'error' => "Connect failed ({$errno}): {$errstr}"];
    }

    stream_set_timeout($socket, $timeout);
    try {
        [$code, $resp] = smtp_read_response($socket);
        if ($code !== 220) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "Unexpected banner ({$code})"];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        [$code, $ehloResp] = smtp_command($socket, "EHLO {$ehloHost}");
        if ($code !== 250) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "EHLO rejected ({$code})"];
        }

        if ($enc === 'tls') {
            [$code] = smtp_command($socket, 'STARTTLS');
            if ($code !== 220) {
                return ['ok' => false, 'transport' => 'smtp', 'error' => "STARTTLS rejected ({$code})"];
            }
            $cryptoOk = @stream_socket_enable_crypto(
                $socket,
                true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
            );
            if ($cryptoOk !== true) {
                return ['ok' => false, 'transport' => 'smtp', 'error' => 'TLS handshake failed'];
            }
            [$code, $ehloResp] = smtp_command($socket, "EHLO {$ehloHost}");
            if ($code !== 250) {
                return ['ok' => false, 'transport' => 'smtp', 'error' => "Post-TLS EHLO rejected ({$code})"];
            }
        }

        if ($user !== '') {
            $caps = strtoupper($ehloResp);
            if (str_contains($caps, 'PLAIN') && !str_contains($caps, 'LOGIN')) {
                $token = base64_encode("\0{$user}\0{$pass}");
                [$code] = smtp_command($socket, "AUTH PLAIN {$token}");
                if ($code !== 235) {
                    return ['ok' => false, 'transport' => 'smtp', 'error' => "AUTH PLAIN failed ({$code})"];
                }
            } else {
                [$code] = smtp_command($socket, 'AUTH LOGIN');
                if ($code !== 334) {
                    return ['ok' => false, 'transport' => 'smtp', 'error' => "AUTH LOGIN rejected ({$code})"];
                }
                [$code] = smtp_command($socket, base64_encode($user));
                if ($code !== 334) {
                    return ['ok' => false, 'transport' => 'smtp', 'error' => "SMTP username rejected ({$code})"];
                }
                [$code] = smtp_command($socket, base64_encode($pass));
                if ($code !== 235) {
                    return ['ok' => false, 'transport' => 'smtp', 'error' => "SMTP authentication failed ({$code})"];
                }
            }
        }

        [$code] = smtp_command($socket, "MAIL FROM:<{$fromEmail}>");
        if ($code !== 250) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "MAIL FROM rejected ({$code})"];
        }
        [$code] = smtp_command($socket, "RCPT TO:<{$toClean}>");
        if (!in_array($code, [250, 251], true)) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "RCPT TO rejected ({$code})"];
        }
        [$code] = smtp_command($socket, 'DATA');
        if ($code !== 354) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "DATA rejected ({$code})"];
        }

        $msgIdDomain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $msgId = '<' . bin2hex(random_bytes(12)) . '@' . $msgIdDomain . '>';
        $encodedSubj = '=?UTF-8?B?' . base64_encode($subjectClean) . '?=';
        $fromHeader = $fromName !== '' ? ('"' . str_replace('"', '', $fromName) . "\" <{$fromEmail}>") : $fromEmail;

        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
        $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);
        // RFC 5321 Section 4.5.2 dot-stuffing for lines beginning with a period.
        $stuffedBody = preg_replace('/^\./m', '..', $normalizedBody) ?? $normalizedBody;

        $payload = implode("\r\n", [
            "Date: " . date(DATE_RFC2822),
            "From: {$fromHeader}",
            "To: <{$toClean}>",
            "Subject: {$encodedSubj}",
            "Message-ID: {$msgId}",
            "MIME-Version: 1.0",
            "Content-Type: text/plain; charset=UTF-8",
            "Content-Transfer-Encoding: 8bit",
            "Auto-Submitted: auto-generated",
            "",
            $stuffedBody,
            ".",
            "",
        ]);
        if (@fwrite($socket, $payload) === false) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => 'Message write failed'];
        }
        [$code] = smtp_read_response($socket);
        if ($code !== 250) {
            return ['ok' => false, 'transport' => 'smtp', 'error' => "Message rejected ({$code})"];
        }
        return ['ok' => true, 'transport' => 'smtp', 'error' => ''];
    } finally {
        @fwrite($socket, "QUIT\r\n");
        @fclose($socket);
    }
}

/** Record metadata-only outbound mail status into mail_outbox_log (never stores message contents or OTPs). */
function log_mail_delivery(?PDO $db, string $to, string $purpose, string $transport, string $status, string $error = ''): void
{
    if ($db === null) {
        return;
    }
    $domain = '';
    if (str_contains($to, '@')) {
        $domain = substr(strtolower(substr(strrchr($to, '@') ?: '', 1)), 0, 120);
    }
    try {
        execute(
            $db,
            'INSERT INTO mail_outbox_log (recipient_domain, purpose, transport, status, error_summary) VALUES (?, ?, ?, ?, ?)',
            [$domain, substr($purpose, 0, 40), substr($transport, 0, 24), $status, substr(mail_sanitize_header($error), 0, 240)]
        );
    } catch (PDOException) {
    }
}

/**
 * Primary portal mail dispatcher: uses authenticated TLS SMTP when configured, falls back to PHP mail()
 * outside demo mode, and records a metadata-only delivery entry in mail_outbox_log.
 */
function portal_send_mail(?PDO $db, array $config, string $to, string $subject, string $body, string $purpose = 'general'): array
{
    $toClean = mail_sanitize_header($to);
    if (!filter_var($toClean, FILTER_VALIDATE_EMAIL)) {
        log_mail_delivery($db, $toClean, $purpose, 'none', 'failed', 'Invalid recipient email');
        return ['ok' => false, 'transport' => 'none', 'error' => 'Invalid recipient email'];
    }

    $smtpHost = trim((string)($config['smtp_host'] ?? ''));
    if ($smtpHost !== '') {
        $res = smtp_send_mail($config, $toClean, $subject, $body);
        log_mail_delivery($db, $toClean, $purpose, 'smtp', $res['ok'] ? 'sent' : 'failed', $res['error']);
        return $res;
    }

    if (!empty($config['demo_mode'])) {
        log_mail_delivery($db, $toClean, $purpose, 'demo', 'skipped_demo', 'SMTP not configured in demo mode');
        return ['ok' => false, 'transport' => 'demo', 'error' => 'SMTP not configured in demo mode'];
    }

    $sender = mail_sanitize_header((string)($config['mail_from'] ?? ''));
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        log_mail_delivery($db, $toClean, $purpose, 'php_mail', 'failed', 'MAIL_FROM not configured');
        return ['ok' => false, 'transport' => 'php_mail', 'error' => 'MAIL_FROM not configured'];
    }

    $ok = @mail(
        $toClean,
        mail_sanitize_header($subject),
        $body,
        ['From' => $sender, 'Content-Type' => 'text/plain; charset=UTF-8', 'Auto-Submitted' => 'auto-generated']
    );
    log_mail_delivery($db, $toClean, $purpose, 'php_mail', $ok ? 'sent' : 'failed', $ok ? '' : 'mail() returned false');
    return ['ok' => $ok, 'transport' => 'php_mail', 'error' => $ok ? '' : 'mail() returned false'];
}

/**
 * Notify an employee via email that a clinical report has been approved by clinic staff.
 * Contains zero clinical values or diagnoses (RA 10173 privacy-safe).
 */
function notify_employee_report_approved(PDO $db, array $config, int $employeeId, string $docType = 'laboratory'): void
{
    if (empty($config['notify_emails']) || $employeeId < 1) {
        return;
    }
    $acc = row($db, 'SELECT email, display_name FROM accounts WHERE employee_id = ? AND enabled = 1 LIMIT 1', [$employeeId]);
    if (!$acc || empty($acc['email'])) {
        return;
    }
    $typeLabel = match ($docType) {
        'ecg' => 'ECG report',
        'xray' => 'Chest X-Ray report',
        'other' => 'clinical report',
        default => 'laboratory report',
    };
    $body = "Hello {$acc['display_name']},\n\n"
        . "Your {$typeLabel} has been reviewed and approved by the DepEd Regional Office I Clinic.\n"
        . "Sign in to the Employee Health Portal to view your official record and longitudinal trends.\n\n"
        . "For your privacy, clinical details are not included in email notifications.\n"
        . "— DepEd RO I Medical & Dental Unit\n";
    portal_send_mail($db, $config, (string)$acc['email'], 'DepEd Health Portal: Clinical report approved', $body, 'report_approved');
}

/**
 * Notify an employee via email that the clinic posted a public reply or guidance to their consultation.
 * Contains zero clinical text or notes (RA 10173 privacy-safe).
 */
function notify_employee_clinic_reply(PDO $db, array $config, int $consultationId): void
{
    if (empty($config['notify_emails']) || $consultationId < 1) {
        return;
    }
    $row = row(
        $db,
        'SELECT a.email, a.display_name
         FROM consultations c
         JOIN accounts a ON a.employee_id = c.employee_id AND a.enabled = 1
         WHERE c.id = ? LIMIT 1',
        [$consultationId]
    );
    if (!$row || empty($row['email'])) {
        return;
    }
    $body = "Hello {$row['display_name']},\n\n"
        . "The DepEd Regional Office I Clinic has posted a new reply to your online consultation (#{$consultationId}).\n"
        . "Sign in to the Employee Health Portal to read the message and any follow-up instructions.\n\n"
        . "For your privacy, clinical guidance is not included in email notifications.\n"
        . "— DepEd RO I Medical & Dental Unit\n";
    portal_send_mail($db, $config, (string)$row['email'], 'DepEd Health Portal: New clinic consultation reply', $body, 'clinic_reply');
}
