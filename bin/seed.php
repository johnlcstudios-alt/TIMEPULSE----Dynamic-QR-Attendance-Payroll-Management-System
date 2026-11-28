<?php

declare(strict_types=1);

/**
 * TIMEPULSE seeder runner.
 * Usage: php bin/seed.php            (run all seeders)
 *        php bin/seed.php RbacSeeder (run one seeder class)
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;

Env::load(dirname(__DIR__));
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

$only = $argv[1] ?? null;

$seeders = [
    Database\Seeders\RbacSeeder::class,
    Database\Seeders\PlatformSeeder::class,
    Database\Seeders\DemoOrgSeeder::class,
    Database\Seeders\PayrollConfigSeeder::class,
    Database\Seeders\DemoActivitySeeder::class,
];

foreach ($seeders as $seederClass) {
    if ($only !== null && !str_contains($seederClass, $only)) {
        continue;
    }
    (new $seederClass())->run();
}

echo "Seeding complete.\n";
