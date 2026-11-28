<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Exceptions\AuthException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * CSRF verification for state-changing requests.
 * JSON API requests must send X-CSRF-Token; forms send _token.
 */
final class VerifyCsrfToken
{
    public function handle(Request $request, callable $next)
    {
        $method = $request->method();
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next();
        }
        $token = $request->csrfToken();
        if (!Session::verifyCsrf($token)) {
            if ($request->wantsJson()) {
                return Response::api(false, 'Your session has expired. Please reload the page and try again.', null, null, 419);
            }
            Session::flash('error', 'Your session has expired. Please try again.');
            throw new AuthException('Security token mismatch. Please reload the page and try again.');
        }
        return $next();
    }
}
