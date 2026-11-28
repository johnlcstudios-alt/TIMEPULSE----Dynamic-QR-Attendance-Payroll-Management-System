<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Role-Based Access Control.
 * Permissions are resolved from the current user's membership roles.
 * Platform admins get platform.* permissions only (never org payroll data
 * by default). Kiosk sessions have no RBAC permissions at all.
 */
final class Rbac
{
    private ?array $permissions = null;
    private ?array $roles = null;

    /** Role slugs attached to the current membership. */
    public function roleSlugs(): array
    {
        if (self::kioskSession()) {
            return [];
        }
        if (\App\Core\Auth::isPlatformAdmin()) {
            return ['platform_admin'];
        }
        $membership = \App\Core\Auth::membership();
        if ($membership === null) {
            return [];
        }
        if ($this->roles === null) {
            $this->roles = array_column(Database::select(
                'SELECT r.slug FROM roles r
                 JOIN membership_roles mr ON mr.role_id = r.id
                 WHERE mr.membership_id = ?',
                [$membership['id']]
            ), 'slug');
        }
        return $this->roles;
    }

    private static function kioskSession(): bool
    {
        return \App\Core\Session::get('kiosk_id') !== null;
    }

    /** All permission names granted to the current user. */
    public function permissions(): array
    {
        if ($this->permissions !== null) {
            return $this->permissions;
        }
        $roles = $this->roleSlugs();
        if ($roles === []) {
            return $this->permissions = [];
        }
        if (\App\Core\Auth::isPlatformAdmin()) {
            return $this->permissions = [
                'platform.dashboard', 'platform.organizations.view', 'platform.organizations.manage',
                'platform.users.view', 'platform.users.manage', 'platform.audit.view', 'platform.settings.manage',
            ];
        }
        $membership = \App\Core\Auth::membership();
        if ($membership === null) {
            return $this->permissions = [];
        }
        $this->permissions = array_column(Database::select(
            'SELECT DISTINCT p.name FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN roles r ON r.id = rp.role_id
             JOIN membership_roles mr ON mr.role_id = r.id
             WHERE mr.membership_id = ?',
            [$membership['id']]
        ), 'name');
        return $this->permissions;
    }

    public function can(string $permission): bool
    {
        if (self::kioskSession()) {
            return false;
        }
        return in_array($permission, $this->permissions(), true);
    }

    public function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }
        return false;
    }

    public function hasRole(string $slug): bool
    {
        return in_array($slug, $this->roleSlugs(), true);
    }
}
