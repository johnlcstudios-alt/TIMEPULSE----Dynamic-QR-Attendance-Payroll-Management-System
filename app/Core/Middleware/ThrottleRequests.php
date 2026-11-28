<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

/**
 * Simple per-IP throttling middleware: throttle:60 (per minute).
 */
final class ThrottleRequests
{
    public function __construct(private readonly int $maxPerMinute = 60)
    {
    }

    public function handle(Request $request, callable $next)
    {
        $key = 'ip:' . $request->ip();
        if (!RateLimiter::hit($key, $this->maxPerMinute)) {
            return Response::api(false, 'Too many requests. Please slow down.', null, null, 429);
        }
        return $next();
    }
}
