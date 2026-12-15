<?php
declare(strict_types=1);

/**
 * Default runtime configuration for the DepEd RO I Employee Health Portal.
 *
 * Values are resolved from environment variables first, falling back to local
 * XAMPP defaults. Machine-specific overrides belong in app/config.local.php
 * (excluded from Git) and are merged in public/index.php via array_replace().
 * See app/config.production.example.php for a hardened production template.
 */

// Resolve the first non-empty environment variable from a list of candidate names.
$env = static function (array $names, string $default = ''): string {
    foreach ($names as $name) {
        $val = getenv($name);
        if ($val !== false && trim($val) !== '') {
            return trim($val);
        }
    }
    return $default;
};

// Support both discrete DB_* / MYSQL* variables and single-string connection URLs (Docker, Railway, Render).
$dbHost = $env(['DB_HOST', 'MYSQLHOST'], '127.0.0.1');
$dbPort = (int)$env(['DB_PORT', 'MYSQLPORT'], '3306');
$dbName = $env(['DB_NAME', 'MYSQLDATABASE'], 'deped_medical_v2');
$dbUser = $env(['DB_USER', 'MYSQLUSER'], 'root');
$dbPass = $env(['DB_PASSWORD', 'MYSQLPASSWORD'], '');
$dbUrl = $env(['DATABASE_URL', 'MYSQL_URL', 'MYSQL_PRIVATE_URL']);
if ($dbUrl !== '' && ($parts = parse_url($dbUrl)) !== false) {
    if (!empty($parts['host'])) {
        $dbHost = (string)$parts['host'];
    }
    if (!empty($parts['port'])) {
        $dbPort = (int)$parts['port'];
    }
    if (!empty($parts['path']) && trim($parts['path'], '/') !== '') {
        $dbName = ltrim((string)$parts['path'], '/');
    }
    if (isset($parts['user']) && $parts['user'] !== '') {
        $dbUser = rawurldecode((string)$parts['user']);
    }
    if (isset($parts['pass'])) {
        $dbPass = rawurldecode((string)$parts['pass']);
    }
}

// Keep demo_mode enabled only for local training/testing; set DEMO_MODE=false in production.
$demoEnv = strtolower($env(['DEMO_MODE'], 'true'));
$demoMode = !in_array($demoEnv, ['0', 'false', 'no', 'off'], true);
$domainsEnv = $env(['EMAIL_DOMAINS'], 'deped.gov.ph');
$emailDomains = array_values(array_filter(array_map('trim', explode(',', $domainsEnv))));

$smtpHost = $env(['SMTP_HOST']);
$notifyDefault = ($smtpHost !== '' || !$demoMode) ? 'true' : 'false';
$notifyEnv = strtolower($env(['NOTIFY_EMAILS'], $notifyDefault));
$notifyEmails = !in_array($notifyEnv, ['0', 'false', 'no', 'off'], true);

$encryptEnv = strtolower($env(['STORAGE_ENCRYPT'], 'true'));
$storageEncrypt = !in_array($encryptEnv, ['0', 'false', 'no', 'off'], true);

$docRoot = trim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
if ($docRoot !== '') {
    $defaultStorageParent = dirname($docRoot);
} else {
    $projectParent = dirname(__DIR__, 2);
    $parentBase = strtolower(basename($projectParent));
    $defaultStorageParent = in_array($parentBase, ['htdocs', 'public_html', 'www'], true)
        ? dirname($projectParent)
        : $projectParent;
}

return [
    'db_host' => $dbHost,
    'db_port' => $dbPort,
    'db_name' => $dbName,
    'db_user' => $dbUser,
    'db_password' => $dbPass,
    // Private storage directory for uploaded scans and avatars; scan_root() enforces that it sits outside htdocs.
    'storage_dir' => $env(['STORAGE_DIR'], $defaultStorageParent . DIRECTORY_SEPARATOR . 'deped-medical-v2-data'),
    // Transparent AES-256-GCM encryption at rest for uploaded clinical scans and previews.
    'storage_encrypt' => $storageEncrypt,
    // Optional explicit 32-byte key (64 hex chars or "base64:..."). When empty and storage_encrypt=true,
    // app/crypto.php manages an installation-local 0600 keyfile inside storage_dir outside htdocs.
    'storage_encryption_key' => $env(['STORAGE_ENCRYPTION_KEY']),
    // Base URL and optional shared secret for the local Python OCR HTTP service (ocr/server.py).
    'ocr_url' => $env(['OCR_URL'], 'http://127.0.0.1:8765'),
    'ocr_shared_secret' => $env(['OCR_SHARED_SECRET']),
    // Session inactivity and absolute lifetime limits (protects shared clinic workstations).
    'session_idle_minutes' => max(5, (int)$env(['SESSION_IDLE_MINUTES'], '30')),
    'session_absolute_hours' => max(1, (int)$env(['SESSION_ABSOLUTE_HOURS'], '12')),
    // Authenticated SMTP transport settings (STARTTLS port 587 or SMTPS port 465).
    'smtp_host' => $smtpHost,
    'smtp_port' => (int)$env(['SMTP_PORT'], '587'),
    'smtp_user' => $env(['SMTP_USER']),
    'smtp_pass' => $env(['SMTP_PASS']),
    'smtp_encryption' => strtolower($env(['SMTP_ENCRYPTION'], 'tls')),
    'smtp_timeout' => max(3, (int)$env(['SMTP_TIMEOUT'], '8')),
    'mail_from' => $env(['MAIL_FROM']),
    'mail_from_name' => $env(['MAIL_FROM_NAME'], 'DepEd RO I Employee Health Portal'),
    'notify_emails' => $notifyEmails,
    'demo_mode' => $demoMode,
    'email_domains' => $emailDomains ?: ['deped.gov.ph'],
    'timezone' => $env(['TIMEZONE'], 'Asia/Manila'),
];
