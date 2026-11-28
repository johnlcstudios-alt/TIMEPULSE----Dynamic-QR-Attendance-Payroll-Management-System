<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Determines the post-login home path for the current user.
 */
final class Url
{
    public static function homeForUser(): string
    {
        if (Portal::isKioskSession()) {
            return '/kiosk/scan';
        }
        $user = Auth::user();
        if ($user === null) {
            return '/login';
        }
        if ((int)($user['is_platform_admin'] ?? 0) === 1) {
            return '/platform';
        }
        if (Auth::membership() === null) {
            return '/no-organization';
        }
        if (Auth::isEmployeePortal()) {
            return '/employee';
        }
        return '/organization';
    }
}
