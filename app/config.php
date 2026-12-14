<?php
declare(strict_types=1);

/**
 * Default runtime configuration for the DepEd RO I Employee Health Portal.
 *
 * Values are resolved from environment variables first, falling back to local
 * XAMPP defaults. Machine-specific overrides belong in app/config.local.php
 * (excluded from Git) and are merged in public/index.php via array_replace().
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

// Keep demo_mode enabled only for local training/testing; disable before handling real employee records.
$demoEnv = strtolower($env(['DEMO_MODE'], 'true'));
$demoMode = !in_array($demoEnv, ['0', 'false', 'no', 'off'], true);
$domainsEnv = $env(['EMAIL_DOMAINS'], 'deped.gov.ph');
$emailDomains = array_values(array_filter(array_map('trim', explode(',', $domainsEnv))));

return [
    'db_host' => $dbHost,
    'db_port' => $dbPort,
    'db_name' => $dbName,
    'db_user' => $dbUser,
    'db_password' => $dbPass,
    // Private storage directory for uploaded scans and avatars; scan_root() enforces that it sits outside htdocs.
    'storage_dir' => $env(['STORAGE_DIR'], dirname(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__) . DIRECTORY_SEPARATOR . 'deped-medical-v2-data'),
    // Base URL of the local Python OCR HTTP service (ocr/server.py).
    'ocr_url' => $env(['OCR_URL'], 'http://127.0.0.1:8765'),
    'demo_mode' => $demoMode,
    'email_domains' => $emailDomains ?: ['deped.gov.ph'],
    'mail_from' => $env(['MAIL_FROM']),
    'timezone' => $env(['TIMEZONE'], 'Asia/Manila'),
];
