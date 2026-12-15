<?php
declare(strict_types=1);

/**
 * Production Configuration Template for DepEd RO I Employee Health Portal.
 *
 * Copy this file to app/config.local.php on the production server (never commit
 * app/config.local.php to Git) and replace all placeholder secrets before go-live.
 * Then run: php tools/security-check.php
 */
return [
    // Always false in production so practice OTP codes and @example.test accounts are disabled.
    'demo_mode' => false,
    'email_domains' => ['deped.gov.ph'],

    // Dedicated least-privilege MariaDB account (never root).
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'deped_medical_v2',
    'db_user' => 'deped_portal_app',
    'db_password' => 'CHANGE_ME_STRONG_DB_PASSWORD',

    // Private scan & avatar storage strictly outside the web document root.
    'storage_dir' => '/var/lib/deped-medical-v2-data',
    'storage_encrypt' => true,
    // Generate once via: php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
    'storage_encryption_key' => 'CHANGE_ME_64_HEX_CHARACTER_AES256_KEY',

    // Local Python OCR service protected with a shared secret header (X-OCR-Secret).
    // Start ocr/server.py with OCR_SHARED_SECRET set to the same value.
    'ocr_url' => 'http://127.0.0.1:8765',
    'ocr_shared_secret' => 'CHANGE_ME_RANDOM_OCR_SHARED_SECRET',

    // Shared clinic workstation session timeouts.
    'session_idle_minutes' => 30,
    'session_absolute_hours' => 12,

    // Authenticated TLS SMTP relay (e.g., Google Workspace / DepEd mail relay).
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 587,
    'smtp_encryption' => 'tls', // 'tls' (STARTTLS 587), 'ssl' (SMTPS 465), or 'none' (local relay only)
    'smtp_user' => 'ro1.clinic@deped.gov.ph',
    'smtp_pass' => 'CHANGE_ME_SMTP_APP_PASSWORD',
    'mail_from' => 'ro1.clinic@deped.gov.ph',
    'mail_from_name' => 'DepEd RO I Employee Health Portal',
    'notify_emails' => true,

    'timezone' => 'Asia/Manila',
];
