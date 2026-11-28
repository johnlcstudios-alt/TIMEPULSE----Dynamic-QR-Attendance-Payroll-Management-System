<?php

declare(strict_types=1);

use App\Core\Router;

/**
 * Kiosk routes: device login, scanner UI and scan API.
 */
return static function (Router $router): void {
    $kiosk = \App\Modules\Kiosks\Controllers\KioskPortalController::class;

    $router->get('/kiosk/login', [$kiosk, 'showLogin'], []);
    $router->post('/kiosk/login', [$kiosk, 'login'], ['csrf']);
    $router->get('/kiosk/logout', [$kiosk, 'logout'], ['kiosk']);
    $router->get('/kiosk/scan', [$kiosk, 'scan'], ['kiosk']);
    $router->post('/kiosk/api/scan', [$kiosk, 'apiScan'], ['kiosk', 'csrf']);
    $router->post('/kiosk/api/heartbeat', [$kiosk, 'heartbeat'], ['kiosk', 'csrf']);
};
