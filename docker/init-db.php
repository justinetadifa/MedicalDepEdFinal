<?php
declare(strict_types=1);

/**
 * Idempotent container startup database bootstrapper.
 *
 * Connects to the configured MySQL/MariaDB server, imports database/install.sql if core
 * tables do not yet exist, and optionally seeds practice accounts from database/demo.sql
 * when DEMO_MODE is enabled and the accounts table is empty.
 */

$root = dirname(__DIR__);
require $root . '/app/Database.php';
$config = require $root . '/app/config.php';
if (is_file($root . '/app/config.local.php')) {
    $config = array_replace($config, require $root . '/app/config.local.php');
}

$pdo = null;
for ($attempt = 1; $attempt <= 6; $attempt++) {
    try {
        $pdo = Database::getInstance($config);
        break;
    } catch (Throwable $e) {
        fwrite(STDOUT, "[init-db] Waiting for database ({$config['db_host']}:{$config['db_port']}/{$config['db_name']}) attempt {$attempt}/6...\n");
        sleep(2);
    }
}

if (!$pdo) {
    fwrite(STDERR, "[init-db] Database unreachable at startup; portal will display setup screen until DB is configured.\n");
    exit(0);
}

$stripUse = static function (string $sql): string {
    $sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*/im', '', $sql) ?? $sql;
    $sql = preg_replace('/^\s*USE\s+[^;]+;\s*/im', '', $sql) ?? $sql;
    return $sql;
};

$execSqlFile = static function (PDO $db, string $path) use ($stripUse): void {
    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new RuntimeException('Unable to read SQL file: ' . $path);
    }
    $clean = $stripUse($raw);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $stmt = $db->query($clean);
    if ($stmt instanceof PDOStatement) {
        do {
            $stmt->fetchAll();
        } while ($stmt->nextRowset());
        $stmt->closeCursor();
    }
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
};

$tableCheck = $pdo->query("SHOW TABLES LIKE 'accounts'")->fetchColumn();
if (!$tableCheck) {
    fwrite(STDOUT, "[init-db] Fresh database detected. Importing database/install.sql...\n");
    $execSqlFile($pdo, $root . '/database/install.sql');
    fwrite(STDOUT, "[init-db] Schema imported.\n");
}

// Apply any pending versioned SQL migrations (works seamlessly on existing Railway/Docker databases).
if (is_file($root . '/tools/migrate.php') && is_dir($root . '/database/migrations')) {
    require_once $root . '/tools/migrate.php';
    $migRes = run_portal_migrations($pdo, $root . '/database/migrations', false);
    if (!empty($migRes['applied'])) {
        fwrite(STDOUT, '[init-db] Applied migrations: ' . implode(', ', $migRes['applied']) . "\n");
    }
}

if (!empty($config['demo_mode'])) {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn();
    if ($count === 0 && is_file($root . '/database/demo.sql')) {
        fwrite(STDOUT, "[init-db] Seeding fictional practice dataset (database/demo.sql)...\n");
        $execSqlFile($pdo, $root . '/database/demo.sql');
        $defaultPw = getenv('DEFAULT_GENERAL_PASSWORD') ?: 'DepEdRO1@2026';
        $hash = password_hash($defaultPw, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE accounts SET password_hash = ?, must_change_password = 1 WHERE password_hash IS NULL');
        $stmt->execute([$hash]);
        fwrite(STDOUT, "[init-db] Demo accounts seeded with general password ({$stmt->rowCount()} accounts).\n");
    }
}

fwrite(STDOUT, "[init-db] Database ready.\n");
