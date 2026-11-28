<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\AuthException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Request;

/**
 * Ensures the user has an active organization membership and that the
 * organization itself is active (not suspended/pending).
 */
final class EnsureActiveOrganization
{
    public function handle(Request $request, callable $next)
    {
        $membership = Auth::membership();
        if ($membership === null) {
            throw new AuthException('No active organization membership found for your account.');
        }
        $org = Auth::organization();
        if ($org === null) {
            throw new ForbiddenException('Your organization is not currently active. Please contact the platform administrator.');
        }
        return $next();
    }
}
