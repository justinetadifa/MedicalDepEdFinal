<?php
declare(strict_types=1);

/**
 * Versioned, idempotent MariaDB/MySQL migration runner for DepEd RO I Employee Health Portal.
 *
 * Usage:
 *   C:\xampp\php\php.exe tools\migrate.php            Apply all pending migrations
 *   C:\xampp\php\php.exe tools\migrate.php --status   Show applied vs. pending migrations
 *   C:\xampp\php\php.exe tools\migrate.php --db=NAME  Override target database name
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = dirname(__DIR__);
require_once $root . '/app/Database.php';
$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}

$statusOnly = in_array('--status', $argv, true);
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--db=')) {
        $config['db_name'] = substr($arg, 5);
    }
}

/**
 * Split a SQL migration file into executable top-level statements while respecting quotes & comments.
 */
function split_sql_statements(string $sql): array
{
    $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $clean[] = $line;
    }
    $body = implode("\n", $clean);
    $stmts = [];
    $buf = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($body);
    for ($i = 0; $i < $len; $i++) {
        $ch = $body[$i];
        $prev = $i > 0 ? $body[$i - 1] : '';
        if ($ch === "'" && !$inDouble && $prev !== '\\') {
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
            $inDouble = !$inDouble;
        } elseif ($ch === ';' && !$inSingle && !$inDouble) {
            $trimmed = trim($buf);
            if ($trimmed !== '') {
                $stmts[] = $trimmed;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    $tail = trim($buf);
    if ($tail !== '') {
        $stmts[] = $tail;
    }
    return $stmts;
}

/**
 * Execute all pending SQL files in database/migrations/ against the given PDO connection.
 * Returns ['applied' => [...], 'skipped' => [...], 'pending' => [...]].
 */
function run_portal_migrations(PDO $db, string $migrationsDir, bool $statusOnly = false): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(64) NOT NULL PRIMARY KEY,
        filename VARCHAR(160) NOT NULL,
        checksum CHAR(64) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $appliedMap = [];
    foreach ($db->query('SELECT version, filename, checksum, applied_at FROM schema_migrations ORDER BY version ASC')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $appliedMap[$r['version']] = $r;
    }

    $files = glob(rtrim($migrationsDir, '/\\') . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    sort($files, SORT_STRING);

    $report = ['applied' => [], 'skipped' => [], 'pending' => []];
    foreach ($files as $filePath) {
        $filename = basename($filePath);
        $version = pathinfo($filename, PATHINFO_FILENAME);
        $sql = file_get_contents($filePath);
        if (!is_string($sql)) {
            throw new RuntimeException("Could not read migration file: {$filename}");
        }
        $checksum = hash('sha256', str_replace("\r\n", "\n", $sql));

        if (isset($appliedMap[$version])) {
            $report['skipped'][] = $filename;
            continue;
        }
        if ($statusOnly) {
            $report['pending'][] = $filename;
            continue;
        }

        $statements = split_sql_statements($sql);
        foreach ($statements as $stmt) {
            $resStmt = $db->query($stmt);
            if ($resStmt instanceof PDOStatement) {
                do {
                    if ($resStmt->columnCount() > 0) {
                        $resStmt->fetchAll();
                    }
                } while ($resStmt->nextRowset());
                $resStmt->closeCursor();
            }
        }
        $ins = $db->prepare('INSERT INTO schema_migrations (version, filename, checksum) VALUES (?, ?, ?)');
        $ins->execute([$version, $filename, $checksum]);
        $report['applied'][] = $filename;
    }
    return $report;
}

// Allow this file to be required by automated tests without running the CLI entrypoint.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['db_host'], (int)$config['db_port'], $config['db_name']);
        $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $res = run_portal_migrations($pdo, $root . '/database/migrations', $statusOnly);
        echo "Database: {$config['db_name']}\n";
        foreach ($res['skipped'] as $f) {
            echo "  [APPLIED] {$f}\n";
        }
        foreach ($res['applied'] as $f) {
            echo "  [NEW -> APPLIED] {$f}\n";
        }
        foreach ($res['pending'] as $f) {
            echo "  [PENDING] {$f}\n";
        }
        if (!$res['applied'] && !$res['pending']) {
            echo "Schema is up to date.\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
