<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Database;
use App\Core\Exceptions\AuthException;
use App\Core\Request;
use App\Core\Session;

/**
 * Restricts a route to authenticated, non-revoked attendance kiosks.
 */
final class KioskAuthenticate
{
    public function handle(Request $request, callable $next)
    {
        $kioskId = Session::get('kiosk_id');
        if ($kioskId === null) {
            throw new AuthException('Kiosk authentication required.', url('/kiosk/login'));
        }
        $kiosk = Database::selectOne(
            'SELECT * FROM attendance_kiosks WHERE id = ? AND status = "active"',
            [$kioskId]
        );
        if ($kiosk === null) {
            Session::forget('kiosk_id');
            Session::forget('kiosk_organization_id');
            throw new AuthException('This kiosk is no longer authorized.', url('/kiosk/login'));
        }
        return $next();
    }
}
