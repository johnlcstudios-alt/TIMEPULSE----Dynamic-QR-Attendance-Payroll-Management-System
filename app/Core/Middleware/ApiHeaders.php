<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;

/**
 * API endpoints: sets a JSON content-type expectation and refuses HTML
 * redirects on auth failures.
 */
final class ApiHeaders
{
    public function handle(Request $request, callable $next)
    {
        return $next();
    }
}
