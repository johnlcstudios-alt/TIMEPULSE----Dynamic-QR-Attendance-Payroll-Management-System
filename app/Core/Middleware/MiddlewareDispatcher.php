<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;

/**
 * Resolves middleware names to concrete handlers.
 */
final class MiddlewareDispatcher
{
    private const MAP = [
        'auth' => Authenticate::class,
        'guest' => RedirectIfAuthenticated::class,
        'csrf' => VerifyCsrfToken::class,
        'verified_org' => EnsureActiveOrganization::class,
        'kiosk' => KioskAuthenticate::class,
        'api' => ApiHeaders::class,
        'throttle' => ThrottleRequests::class,
    ];

    public static function handle(string $name, Request $request, callable $next)
    {
        [$base, $param] = array_pad(explode(':', $name, 2), 2, null);

        if ($base === 'role') {
            return (new RoleMiddleware(explode(',', $param ?? '')))->handle($request, $next);
        }
        if ($base === 'permission') {
            return (new PermissionMiddleware(explode(',', $param ?? '')))->handle($request, $next);
        }
        $class = self::MAP[$base] ?? null;
        if ($class === null) {
            throw new \RuntimeException("Unknown middleware [{$name}].");
        }
        return (new $class())->handle($request, $next);
    }
}
