<?php
declare(strict_types=1);

// Copy this file to app/config.local.php (git-ignored) and set only the keys
// that differ from app/config.php. Never commit real database credentials.
return [
    'db_port' => 3306,
    'db_user' => 'root',
    'db_password' => '',
    // Keep storage_dir outside Apache DOCUMENT_ROOT so scans cannot be fetched directly.
    // 'storage_dir' => 'C:/xampp/deped-medical-v2-data',
    // 'ocr_url' => 'http://127.0.0.1:8765',
    // 'demo_mode' => false,
    // 'email_domains' => ['deped.gov.ph'],
    // 'mail_from' => 'approved-sender@deped.gov.ph',
];
