<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * Base seeder with shared helpers.
 */
abstract class Seeder
{
    abstract public function run(): void;

    protected function log(string $message): void
    {
        echo "  " . $message . "\n";
    }

    protected static function roleId(string $slug): int
    {
        return (int)Database::scalar('SELECT id FROM roles WHERE slug = ?', [$slug]);
    }

    protected static function orgIdBySlug(string $slug): int
    {
        return (int)Database::scalar('SELECT id FROM organizations WHERE slug = ?', [$slug]);
    }
}
