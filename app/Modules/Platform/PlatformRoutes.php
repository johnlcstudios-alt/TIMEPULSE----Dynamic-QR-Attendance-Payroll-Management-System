<?php

declare(strict_types=1);

namespace App\Modules\Platform;

use App\Core\Router;

/**
 * Platform administration routes (HTML).
 */
final class PlatformRoutes
{
    public static function register(Router $router): void
    {
        $c = \App\Modules\Platform\Controllers\PlatformController::class;
        $orgs = \App\Modules\Platform\Controllers\OrganizationsController::class;
        $users = \App\Modules\Platform\Controllers\PlatformUsersController::class;

        $router->get('/platform', [$c, 'dashboard'], ['auth', 'role:platform_admin']);
        $router->get('/platform/organizations', [$orgs, 'index'], ['auth', 'permission:platform.organizations.view']);
        $router->get('/platform/pending-registrations', [$orgs, 'pending'], ['auth', 'permission:platform.organizations.view']);
        $router->get('/platform/organizations/{id:int}', [$orgs, 'show'], ['auth', 'permission:platform.organizations.view']);
        $router->post('/platform/organizations/{id:int}/approve', [$orgs, 'approve'], ['auth', 'permission:platform.organizations.manage', 'csrf']);
        $router->post('/platform/organizations/{id:int}/reject', [$orgs, 'reject'], ['auth', 'permission:platform.organizations.manage', 'csrf']);
        $router->post('/platform/organizations/{id:int}/suspend', [$orgs, 'suspend'], ['auth', 'permission:platform.organizations.manage', 'csrf']);
        $router->post('/platform/organizations/{id:int}/reactivate', [$orgs, 'reactivate'], ['auth', 'permission:platform.organizations.manage', 'csrf']);
        $router->post('/platform/organizations/{id:int}/archive', [$orgs, 'archive'], ['auth', 'permission:platform.organizations.manage', 'csrf']);

        $router->get('/platform/users', [$users, 'index'], ['auth', 'permission:platform.users.view']);
        $router->post('/platform/users/{id:int}/disable', [$users, 'disable'], ['auth', 'permission:platform.users.manage', 'csrf']);
        $router->post('/platform/users/{id:int}/enable', [$users, 'enable'], ['auth', 'permission:platform.users.manage', 'csrf']);
        $router->post('/platform/users/{id:int}/unlock', [$users, 'unlock'], ['auth', 'permission:platform.users.manage', 'csrf']);
        $router->post('/platform/users', [$users, 'create'], ['auth', 'permission:platform.users.manage', 'csrf']);

        $router->get('/platform/monitoring', [$c, 'monitoring'], ['auth', 'permission:platform.dashboard']);
        $router->get('/platform/security-events', [$c, 'securityEvents'], ['auth', 'permission:platform.dashboard']);
        $router->get('/platform/audit', [$c, 'audit'], ['auth', 'permission:platform.audit.view']);
        $router->get('/platform/settings', [$c, 'settings'], ['auth', 'permission:platform.settings.manage']);
        $router->post('/platform/settings', [$c, 'saveSettings'], ['auth', 'permission:platform.settings.manage', 'csrf']);
    }
}
