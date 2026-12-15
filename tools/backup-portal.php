<?php
declare(strict_types=1);

/**
 * Automated Portal Backup & Integrity Manifest Utility (MariaDB + Private Scan Storage).
 *
 * Creates a timestamped backup folder containing:
 * - database.sql (or database.sql.enc when --encrypt is passed)
 * - storage-files.zip (all clinical scans & avatars; excludes .storage.key so keys stay separate!)
 * - manifest.json (SHA-256 checksums, sizes, timestamp)
 *
 * Usage:
 *   C:\xampp\php\php.exe tools\backup-portal.php
 *   C:\xampp\php\php.exe tools\backup-portal.php --dest=C:\backups\deped-portal --keep=14 --encrypt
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
date_default_timezone_set((string)($config['timezone'] ?? 'Asia/Manila'));

$destBase = dirname($root) . DIRECTORY_SEPARATOR . 'deped-medical-v2-backups';
$keepCount = 14;
$encryptSql = in_array('--encrypt', $argv, true);
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--dest=')) {
        $destBase = substr($arg, 7);
    } elseif (str_starts_with($arg, '--keep=')) {
        $keepCount = max(1, (int)substr($arg, 7));
    }
}

$stamp = date('Ymd_His');
$snapDir = rtrim($destBase, '\\/') . DIRECTORY_SEPARATOR . 'backup_' . $stamp;
if (!is_dir($snapDir) && !mkdir($snapDir, 0700, true) && !is_dir($snapDir)) {
    fwrite(STDERR, "Could not create backup directory: {$snapDir}\n");
    exit(1);
}

// 1. Locate mysqldump (XAMPP Windows default or PATH)
$mysqldump = 'mysqldump';
if (is_file('C:\\xampp\\mysql\\bin\\mysqldump.exe')) {
    $mysqldump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
}

$sqlPath = $snapDir . DIRECTORY_SEPARATOR . 'database.sql';
$cmd = sprintf(
    '"%s" --host=%s --port=%d --user=%s %s --single-transaction --routines --triggers %s > "%s" 2>&1',
    $mysqldump,
    escapeshellarg((string)$config['db_host']),
    (int)$config['db_port'],
    escapeshellarg((string)$config['db_user']),
    (string)$config['db_password'] !== '' ? ('--password=' . escapeshellarg((string)$config['db_password'])) : '',
    escapeshellarg((string)$config['db_name']),
    $sqlPath
);
exec($cmd, $dumpOut, $rc);
if ($rc !== 0 || !is_file($sqlPath) || filesize($sqlPath) < 64) {
    fwrite(STDERR, "mysqldump failed (exit {$rc}).\n");
    exit(1);
}

$manifestFiles = [];
if ($encryptSql) {
    $plainSql = (string)file_get_contents($sqlPath);
    $encSqlPath = $sqlPath . '.enc';
    $encCfg = array_merge($config, ['storage_encrypt' => true]);
    storage_write_bytes($encCfg, $encSqlPath, $plainSql);
    @unlink($sqlPath);
    $manifestFiles['database.sql.enc'] = [
        'bytes' => filesize($encSqlPath),
        'sha256' => hash_file('sha256', $encSqlPath),
        'encrypted' => true,
    ];
} else {
    $manifestFiles['database.sql'] = [
        'bytes' => filesize($sqlPath),
        'sha256' => hash_file('sha256', $sqlPath),
        'encrypted' => false,
    ];
}

// 2. Archive private storage directory (strictly excluding .storage.key so keys are stored separately!)
$storageDir = (string)$config['storage_dir'];
$zipFileCount = 0;
if (is_dir($storageDir) && class_exists('ZipArchive')) {
    $zipPath = $snapDir . DIRECTORY_SEPARATOR . 'storage-files.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $baseReal = realpath($storageDir);
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseReal, FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $name = $fileInfo->getFilename();
            if ($name === '.storage.key' || str_ends_with($name, '.wtmp')) {
                continue;
            }
            $full = $fileInfo->getRealPath();
            $rel = ltrim(str_replace('\\', '/', substr($full, strlen($baseReal))), '/');
            $zip->addFile($full, $rel);
            $zipFileCount++;
        }
        $zip->close();
        if (is_file($zipPath)) {
            $manifestFiles['storage-files.zip'] = [
                'bytes' => filesize($zipPath),
                'sha256' => hash_file('sha256', $zipPath),
                'files' => $zipFileCount,
            ];
        }
    }
}

$manifest = [
    'portal' => 'DepEd RO I Employee Health Portal',
    'created_at' => date('c'),
    'database' => (string)$config['db_name'],
    'files' => $manifestFiles,
    'key_notice' => 'Encryption keys (.storage.key / STORAGE_ENCRYPTION_KEY) are intentionally excluded from this archive; back up your key in a separate secure vault.',
];
file_put_contents($snapDir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

// 3. Retention pruning (keep most recent $keepCount backup_* folders)
$allSnaps = glob(rtrim($destBase, '\\/') . DIRECTORY_SEPARATOR . 'backup_*', GLOB_ONLYDIR) ?: [];
rsort($allSnaps, SORT_STRING);
$pruned = 0;
foreach (array_slice($allSnaps, $keepCount) as $oldDir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($oldDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
    }
    if (@rmdir($oldDir)) {
        $pruned++;
    }
}

echo "Backup complete: {$snapDir}\n";
foreach ($manifestFiles as $fname => $meta) {
    echo sprintf("  - %-20s %d bytes  sha256=%s\n", $fname, (int)$meta['bytes'], substr((string)$meta['sha256'], 0, 16) . '...');
}
if ($pruned > 0) {
    echo "Pruned {$pruned} older backup snapshot(s) (keep={$keepCount}).\n";
}
