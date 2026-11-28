<?php

declare(strict_types=1);

namespace App\Modules\EmployeePortal;

use App\Core\Router;

/**
 * Employee self-service portal routes.
 */
final class EmployeeRoutes
{
    public static function register(Router $router): void
    {
        $auth = ['auth', 'verified_org'];
        $c = \App\Modules\EmployeePortal\Controllers\EmployeePortalController::class;

        $router->get('/employee', [$c, 'dashboard'], $auth);
        $router->get('/employee/qr', [$c, 'qrPage'], array_merge($auth, ['permission:self.qr']));
        $router->post('/api/employee/qr-token', [$c, 'issueQrToken'], array_merge($auth, ['permission:self.qr', 'csrf']));

        $router->get('/employee/attendance', [$c, 'attendance'], $auth);
        $router->get('/employee/schedule', [$c, 'schedule'], $auth);
        $router->get('/employee/timesheets', [$c, 'timesheets'], $auth);
        $router->get('/employee/leave', [$c, 'leave'], $auth);
        $router->post('/employee/leave/request', [$c, 'submitLeave'], array_merge($auth, ['permission:leave.request', 'csrf']));
        $router->post('/employee/leave/{id:int}/cancel', [$c, 'cancelLeave'], $auth);
        $router->get('/employee/corrections', [$c, 'corrections'], $auth);
        $router->post('/employee/corrections', [$c, 'submitCorrection'], $auth);
        $router->get('/employee/payroll', [$c, 'payroll'], $auth);
        $router->get('/employee/payslips', [$c, 'payslips'], $auth);
        $router->get('/employee/payslips/{id:int}/download', [$c, 'downloadPayslip'], $auth);
        $router->get('/employee/announcements', [$c, 'announcements'], $auth);
    }
}
