<?php

declare(strict_types=1);

/**
 * TIMEPULSE migration runner.
 * Usage: php bin/migrate.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;
use App\Core\Env;

Env::load(dirname(__DIR__));
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

$pdo = Database::pdo();
$dir = BASE_PATH . '/database/migrations';
$files = glob($dir . '/*.sql');
sort($files);

// Ensure bookkeeping table exists.
$pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    filename VARCHAR(190) NOT NULL,
    executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_migrations_filename (filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$executed = array_column(
    $pdo->query('SELECT filename FROM migrations')->fetchAll(PDO::FETCH_ASSOC),
    'filename'
);

$ran = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $executed, true)) {
        echo "  skip  {$name}\n";
        continue;
    }
    echo "  run   {$name} ... ";
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "cannot read {$file}\n");
        exit(1);
    }
    // Strip comment-only lines and split on semicolons at line ends.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $statements = array_filter(array_map('trim', explode(";\n", $sql . "\n")), fn($s) => $s !== '');
    try {
        // Note: DDL causes implicit commits in MySQL/MariaDB, so statements run
        // individually; all migrations use IF NOT EXISTS and are re-runnable.
        foreach ($statements as $statement) {
            $statement = trim($statement, "; \r\n\t");
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }
        $pdo->prepare('INSERT INTO migrations (filename) VALUES (?)')->execute([$name]);
        echo "OK\n";
        $ran++;
    } catch (Throwable $e) {
        fwrite(STDERR, "\nFAILED in {$name}: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo $ran === 0 ? "Nothing to migrate.\n" : "Migrated {$ran} file(s).\n";
