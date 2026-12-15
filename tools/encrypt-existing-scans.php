<?php
declare(strict_types=1);

/**
 * One-time idempotent CLI utility to encrypt pre-existing legacy plaintext clinical scans
 * and PDF previews in storage_dir using AES-256-GCM (DEPDENC1 envelope).
 *
 * Usage:
 *   C:\xampp\php\php.exe tools\encrypt-existing-scans.php --dry-run
 *   C:\xampp\php\php.exe tools\encrypt-existing-scans.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
require $root . '/app/crypto.php';
$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}

$dryRun = in_array('--dry-run', $argv, true);
$config['storage_encrypt'] = true;
$dir = (string)$config['storage_dir'];
if (!is_dir($dir)) {
    echo "Storage directory does not exist yet ({$dir}). Nothing to encrypt.\n";
    exit(0);
}

$key = storage_crypto_key($config);
if ($key === null) {
    fwrite(STDERR, "OpenSSL AES-256-GCM is unavailable.\n");
    exit(1);
}

$entries = scandir($dir) ?: [];
$encrypted = 0;
$already = 0;
$skipped = 0;

foreach ($entries as $name) {
    if ($name === '.' || $name === '..' || $name === '.storage.key' || $name === 'avatars') {
        continue;
    }
    $path = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $name;
    if (!is_file($path)) {
        continue;
    }
    if (!preg_match('/\A[a-f0-9]{36}\.(pdf|jpg|png)(?:\.preview\.png)?\z/', $name)) {
        $skipped++;
        continue;
    }
    if (storage_is_encrypted_file($path)) {
        $already++;
        continue;
    }
    if ($dryRun) {
        echo "  [WOULD ENCRYPT] {$name}\n";
        $encrypted++;
        continue;
    }
    $plain = file_get_contents($path);
    if (!is_string($plain)) {
        fwrite(STDERR, "  [ERROR] Could not read {$name}\n");
        continue;
    }
    storage_write_bytes($config, $path, $plain);
    // Verify round-trip decryption immediately after writing.
    $check = storage_read_bytes($config, $path);
    if (!hash_equals(hash('sha256', $plain), hash('sha256', $check))) {
        fwrite(STDERR, "  [ERROR] Post-encryption verification mismatch on {$name}\n");
        exit(1);
    }
    echo "  [ENCRYPTED] {$name}\n";
    $encrypted++;
}

echo sprintf(
    "\nSummary (%s): %d %s, %d already encrypted, %d non-scan files skipped.\n",
    $dryRun ? 'dry-run' : 'applied',
    $encrypted,
    $dryRun ? 'pending encryption' : 'newly encrypted',
    $already,
    $skipped
);
