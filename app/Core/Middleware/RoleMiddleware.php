<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Request;
use App\Core\Rbac;

/**
 * Restricts a route to specific roles, e.g. role:org_owner,hr_admin.
 */
final class RoleMiddleware
{
    public function __construct(private readonly array $roles)
    {
    }

    public function handle(Request $request, callable $next)
    {
        $rbac = Auth::rbac();
        foreach ($this->roles as $role) {
            if ($rbac->hasRole(trim($role))) {
                return $next();
            }
        }
        throw new ForbiddenException('This area requires one of the following roles: ' . implode(', ', $this->roles) . '.');
    }
}
