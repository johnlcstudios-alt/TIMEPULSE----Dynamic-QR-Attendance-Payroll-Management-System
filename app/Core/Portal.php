<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Resolves which portal (platform / organization / employee / kiosk / auth)
 * the current session user belongs to. Used for layout selection and
 * navigation building.
 */
final class Portal
{
    public static function current(): string
    {
        $user = Auth::user();
        if ($user === null) {
            return 'auth';
        }
        if (self::isKioskSession()) {
            return 'kiosk';
        }
        if (!empty($user['is_platform_admin'])) {
            return 'platform';
        }
        if (Auth::isEmployeePortal()) {
            return 'employee';
        }
        return 'organization';
    }

    public static function isKioskSession(): bool
    {
        return Session::get('kiosk_id') !== null;
    }
}
