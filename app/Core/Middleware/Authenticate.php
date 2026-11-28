<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\AuthException;
use App\Core\Request;

/**
 * Requires an authenticated (non-kiosk) user.
 */
final class Authenticate
{
    public function handle(Request $request, callable $next)
    {
        Auth::verifySessionRecord();
        if (!Auth::check()) {
            throw new AuthException('Please sign in to continue.');
        }
        return $next();
    }
}
