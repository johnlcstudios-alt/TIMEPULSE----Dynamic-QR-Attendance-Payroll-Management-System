<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Database-backed rate limiter used for login throttling, QR issuance,
 * kiosk scans and password resets.
 */
final class RateLimiter
{
    /**
     * Check whether an action is allowed and record an attempt.
     * @return bool true when allowed.
     */
    public static function hit(string $key, int $maxPerMinute, ?int $cost = 1): bool
    {
        $minuteWindow = date('Y-m-d H:i:00');
        $count = (int)Database::scalar(
            'SELECT COALESCE(SUM(weight),0) FROM rate_limit_hits WHERE rate_key = ? AND window_started_at = ?',
            [$key, $minuteWindow]
        );
        if ($count + $cost > $maxPerMinute) {
            return false;
        }
        Database::run(
            'INSERT INTO rate_limit_hits (rate_key, window_started_at, weight, created_at) VALUES (?, ?, ?, ?)',
            [$key, $minuteWindow, $cost, now_utc()]
        );
        self::prune();
        return true;
    }

    public static function clear(string $key): void
    {
        Database::run('DELETE FROM rate_limit_hits WHERE rate_key = ?', [$key]);
    }

    private static function prune(): void
    {
        // Occasional cleanup of stale windows (5% of calls).
        if (random_int(1, 20) === 1) {
            Database::run('DELETE FROM rate_limit_hits WHERE window_started_at < ?', [gmdate('Y-m-d H:i:00', time() - 3600)]);
        }
    }
}
