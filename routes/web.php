<?php

declare(strict_types=1);

use App\Core\Router;

/**
 * Web (HTML) routes.
 */
return static function (Router $router): void {
    // Guest routes
    $router->get('/', fn() => redirectHome(), []);
    $router->get('/login', [\App\Modules\Authentication\Controllers\AuthController::class, 'showLogin'], ['guest']);
    $router->post('/login', [\App\Modules\Authentication\Controllers\AuthController::class, 'login'], ['csrf']);
    $router->get('/register-organization', [\App\Modules\Authentication\Controllers\AuthController::class, 'showRegister'], ['guest']);
    $router->post('/register-organization', [\App\Modules\Authentication\Controllers\AuthController::class, 'register'], ['csrf']);
    $router->get('/forgot-password', [\App\Modules\Authentication\Controllers\AuthController::class, 'showForgot'], ['guest']);
    $router->post('/forgot-password', [\App\Modules\Authentication\Controllers\AuthController::class, 'sendResetLink'], ['csrf']);
    $router->get('/reset-password', [\App\Modules\Authentication\Controllers\AuthController::class, 'showReset'], ['guest']);
    $router->post('/reset-password', [\App\Modules\Authentication\Controllers\AuthController::class, 'reset'], ['csrf']);

    // Authenticated common
    $router->post('/logout', [\App\Modules\Authentication\Controllers\AuthController::class, 'logout'], ['auth', 'csrf']);
    $router->get('/logout', [\App\Modules\Authentication\Controllers\AuthController::class, 'logout'], ['auth']);
    $router->get('/account', [\App\Modules\Authentication\Controllers\AccountController::class, 'profile'], ['auth']);
    $router->post('/account', [\App\Modules\Authentication\Controllers\AccountController::class, 'updateProfile'], ['auth', 'csrf']);
    $router->post('/account/password', [\App\Modules\Authentication\Controllers\AccountController::class, 'changePassword'], ['auth', 'csrf']);
    $router->post('/account/sessions/revoke', [\App\Modules\Authentication\Controllers\AccountController::class, 'revokeSession'], ['auth', 'csrf']);
    $router->get('/notifications', [\App\Modules\Authentication\Controllers\AccountController::class, 'notifications'], ['auth']);
    $router->post('/notifications/read-all', [\App\Modules\Authentication\Controllers\AccountController::class, 'markNotificationsRead'], ['auth', 'csrf']);

    $router->get('/no-organization', [\App\Modules\Authentication\Controllers\AuthController::class, 'noOrganization'], ['auth']);

    // Platform administration
    \App\Modules\Platform\PlatformRoutes::register($router);

    // Organization portal
    \App\Modules\Organization\OrganizationRoutes::register($router);

    // Employee self-service portal
    \App\Modules\EmployeePortal\EmployeeRoutes::register($router);
};

function redirectHome(): \App\Core\Response
{
    if (\App\Core\Portal::isKioskSession()) {
        return \App\Core\Response::redirect(\url('/kiosk/scan'));
    }
    if (\App\Core\Auth::check()) {
        return \App\Core\Response::redirect(\url(\App\Core\Url::homeForUser()));
    }
    return \App\Core\Response::redirect(\url('/login'));
}
