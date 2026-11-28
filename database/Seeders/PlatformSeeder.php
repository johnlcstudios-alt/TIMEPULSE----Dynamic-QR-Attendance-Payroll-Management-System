<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * Seeds the platform administrator account.
 */
final class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $this->log('Seeding platform administrator...');

        $email = 'admin@timepulse.local';
        $existing = Database::selectOne('SELECT id FROM users WHERE email = ?', [$email]);
        if ($existing !== null) {
            $this->log('  platform admin already exists.');
            return;
        }

        Database::insert('users', [
            'email' => $email,
            'password_hash' => password_hash('Admin@12345', PASSWORD_ARGON2ID),
            'name' => 'Platform Administrator',
            'is_platform_admin' => 1,
            'status' => 'active',
            'created_at' => now_utc(),
        ]);
        $this->log("  created admin@timepulse.local (password: Admin@12345) — CHANGE BEFORE PRODUCTION.");
    }
}
