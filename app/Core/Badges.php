<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Sidebar badge counters (e.g. pending registrations).
 */
final class Badges
{
    public static function get(string $key): int
    {
        try {
            return match ($key) {
                'pending_orgs' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "pending" AND deleted_at IS NULL'),
                default => 0,
            };
        } catch (\Throwable) {
            return 0;
        }
    }
}
