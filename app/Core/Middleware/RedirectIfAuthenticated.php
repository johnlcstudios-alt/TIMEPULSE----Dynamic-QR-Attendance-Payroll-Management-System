<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Portal;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Url;

final class RedirectIfAuthenticated
{
    public function handle(Request $request, callable $next)
    {
        if (Auth::check() && !Portal::isKioskSession()) {
            return Response::redirect(url(Url::homeForUser()));
        }
        return $next();
    }
}
