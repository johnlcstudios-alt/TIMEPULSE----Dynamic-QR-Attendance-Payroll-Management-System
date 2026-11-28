<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Request;

/**
 * Restricts a route to specific permissions, e.g. permission:payroll.view.
 */
final class PermissionMiddleware
{
    public function __construct(private readonly array $permissions)
    {
    }

    public function handle(Request $request, callable $next)
    {
        $rbac = Auth::rbac();
        foreach ($this->permissions as $permission) {
            if ($rbac->can(trim($permission))) {
                return $next();
            }
        }
        throw new ForbiddenException('You do not have permission to access this area.');
    }
}
