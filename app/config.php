<?php
declare(strict_types=1);

$env = static function (array $names, string $default = ''): string {
    foreach ($names as $name) {
        $val = getenv($name);
        if ($val !== false && trim($val) !== '') {
            return trim($val);
        }
    }
    return $default;
};

// Parse single-string MYSQL_URL / DATABASE_URL if provided by Railway, Render, or Docker.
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
    'storage_dir' => $env(['STORAGE_DIR'], dirname(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__) . DIRECTORY_SEPARATOR . 'deped-medical-v2-data'),
    'ocr_url' => $env(['OCR_URL'], 'http://127.0.0.1:8765'),
    'demo_mode' => $demoMode,
    'email_domains' => $emailDomains ?: ['deped.gov.ph'],
    'mail_from' => $env(['MAIL_FROM']),
    'timezone' => $env(['TIMEZONE'], 'Asia/Manila'),
];
