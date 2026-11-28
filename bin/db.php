<?php

declare(strict_types=1);

/**
 * TIMEPULSE database console.
 * Usage:
 *   php bin/db.php create   - create the database if missing
 *   php bin/db.php drop     - drop the database (careful!)
 *   php bin/db.php reset    - drop + create
 *   php bin/db.php export [file.sql]  - dump schema + data
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;

Env::load(dirname(__DIR__));

$command = $argv[1] ?? 'create';
$dbName = Env::get('DB_DATABASE', 'timepulse_db');
$host = Env::get('DB_HOST', '127.0.0.1');
$port = Env::get('DB_PORT', '3306');
$user = Env::get('DB_USERNAME', 'root');
$pass = Env::get('DB_PASSWORD', '');

$rootPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

switch ($command) {
    case 'create':
        $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "Database {$dbName} ready.\n";
        break;

    case 'drop':
        echo "Dropping {$dbName}? Type YES to confirm: ";
        if (trim((string)fgets(STDIN)) !== 'YES') {
            echo "Aborted.\n";
            exit(1);
        }
        $rootPdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        echo "Database dropped.\n";
        break;

    case 'reset':
        $rootPdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        $rootPdo->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "Database {$dbName} reset.\n";
        break;

    case 'export':
        $out = $argv[2] ?? (dirname(__DIR__) . '/database/timepulse_schema.sql');
        $dump = "mysqldump --host={$host} --port={$port} --user={$user}" . ($pass !== '' ? " --password=" . escapeshellarg($pass) : '') . " {$dbName} > " . escapeshellarg($out);
        passthru($dump, $code);
        echo $code === 0 ? "Exported to {$out}\n" : "Export failed (mysqldump not available?).\n";
        break;

    default:
        echo "Unknown command: {$command}\nUsage: php bin/db.php [create|drop|reset|export]\n";
        exit(1);
}
