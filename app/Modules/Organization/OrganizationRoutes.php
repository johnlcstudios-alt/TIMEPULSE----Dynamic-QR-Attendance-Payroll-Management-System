<?php

declare(strict_types=1);

namespace App\Modules\Organization;

use App\Core\Router;

/**
 * Organization portal routes (HTML).
 */
final class OrganizationRoutes
{
    public static function register(Router $router): void
    {
        $auth = ['auth', 'verified_org'];

        $dash = \App\Modules\Organization\Controllers\DashboardController::class;
        $emp = \App\Modules\Employees\Controllers\EmployeesController::class;
        $dept = \App\Modules\Employees\Controllers\DepartmentsController::class;
        $sched = \App\Modules\Schedules\Controllers\SchedulesController::class;
        $kiosk = \App\Modules\Kiosks\Controllers\KiosksController::class;
        $att = \App\Modules\Attendance\Controllers\AttendanceController::class;
        $corr = \App\Modules\Attendance\Controllers\CorrectionsController::class;
        $ts = \App\Modules\Timesheets\Controllers\TimesheetsController::class;
        $leave = \App\Modules\Leaves\Controllers\LeaveController::class;
        $payroll = \App\Modules\Payroll\Controllers\PayrollController::class;
        $payslips = \App\Modules\Payslips\Controllers\PayslipsController::class;
        $reports = \App\Modules\Reports\Controllers\ReportsController::class;
        $users = \App\Modules\Organization\Controllers\UsersController::class;
        $audit = \App\Modules\Audit\Controllers\AuditController::class;
        $settings = \App\Modules\Organization\Controllers\SettingsController::class;

        // Overview
        $router->get('/organization', [$dash, 'index'], $auth);

        // Employees & HR
        $router->get('/organization/employees', [$emp, 'index'], array_merge($auth, ['permission:employees.view']));
        $router->get('/organization/employees/create', [$emp, 'create'], array_merge($auth, ['permission:employees.manage']));
        $router->post('/organization/employees', [$emp, 'store'], array_merge($auth, ['permission:employees.manage', 'csrf']));
        $router->get('/organization/employees/{id:int}', [$emp, 'show'], array_merge($auth, ['permission:employees.view']));
        $router->get('/organization/employees/{id:int}/edit', [$emp, 'edit'], array_merge($auth, ['permission:employees.manage']));
        $router->post('/organization/employees/{id:int}', [$emp, 'update'], array_merge($auth, ['permission:employees.manage', 'csrf']));
        $router->post('/organization/employees/{id:int}/archive', [$emp, 'archive'], array_merge($auth, ['permission:employees.archive', 'csrf']));
        $router->post('/organization/employees/{id:int}/restore', [$emp, 'restore'], array_merge($auth, ['permission:employees.manage', 'csrf']));
        $router->post('/organization/employees/{id:int}/compensation', [$emp, 'storeCompensation'], array_merge($auth, ['permission:compensation.manage', 'csrf']));
        $router->post('/organization/employees/{id:int}/employment', [$emp, 'updateEmployment'], array_merge($auth, ['permission:employment.manage', 'csrf']));
        $router->post('/organization/employees/{id:int}/invite', [$emp, 'invite'], array_merge($auth, ['permission:org.users.manage', 'csrf']));
        $router->post('/organization/employees/{id:int}/components', [$emp, 'storeComponent'], array_merge($auth, ['permission:compensation.manage', 'csrf']));

        $router->get('/organization/departments', [$dept, 'index'], array_merge($auth, ['permission:employees.view']));
        $router->post('/organization/departments', [$dept, 'store'], array_merge($auth, ['permission:departments.manage', 'csrf']));
        $router->post('/organization/departments/{id:int}', [$dept, 'update'], array_merge($auth, ['permission:departments.manage', 'csrf']));
        $router->get('/organization/positions', [$dept, 'positions'], array_merge($auth, ['permission:employees.view']));
        $router->post('/organization/positions', [$dept, 'storePosition'], array_merge($auth, ['permission:departments.manage', 'csrf']));
        $router->post('/organization/positions/{id:int}', [$dept, 'updatePosition'], array_merge($auth, ['permission:departments.manage', 'csrf']));

        // Schedules
        $router->get('/organization/schedules', [$sched, 'index'], array_merge($auth, ['permission:schedules.view']));
        $router->get('/organization/schedules/create', [$sched, 'create'], array_merge($auth, ['permission:schedules.manage']));
        $router->post('/organization/schedules', [$sched, 'store'], array_merge($auth, ['permission:schedules.manage', 'csrf']));
        $router->get('/organization/schedules/{id:int}', [$sched, 'show'], array_merge($auth, ['permission:schedules.view']));
        $router->post('/organization/schedules/{id:int}/archive', [$sched, 'archive'], array_merge($auth, ['permission:schedules.manage', 'csrf']));
        $router->post('/organization/schedules/{id:int}/assign', [$sched, 'assign'], array_merge($auth, ['permission:schedules.manage', 'csrf']));
        $router->post('/organization/schedules/{id:int}/unassign', [$sched, 'unassign'], array_merge($auth, ['permission:schedules.manage', 'csrf']));
        $router->get('/organization/holidays', [$sched, 'holidays'], array_merge($auth, ['permission:schedules.view']));
        $router->post('/organization/holidays', [$sched, 'storeHoliday'], array_merge($auth, ['permission:schedules.manage', 'csrf']));
        $router->post('/organization/holidays/{id:int}/delete', [$sched, 'deleteHoliday'], array_merge($auth, ['permission:schedules.manage', 'csrf']));

        // Kiosks
        $router->get('/organization/kiosks', [$kiosk, 'index'], array_merge($auth, ['permission:kiosks.manage']));
        $router->post('/organization/kiosks', [$kiosk, 'store'], array_merge($auth, ['permission:kiosks.manage', 'csrf']));
        $router->post('/organization/kiosks/{id:int}/revoke', [$kiosk, 'revoke'], array_merge($auth, ['permission:kiosks.manage', 'csrf']));
        $router->post('/organization/kiosks/{id:int}/reactivate', [$kiosk, 'reactivate'], array_merge($auth, ['permission:kiosks.manage', 'csrf']));
        $router->post('/organization/kiosks/{id:int}/regenerate-secret', [$kiosk, 'regenerateSecret'], array_merge($auth, ['permission:kiosks.manage', 'csrf']));

        // Attendance
        $router->get('/organization/attendance', [$att, 'index'], array_merge($auth, ['permission:attendance.view']));
        $router->get('/organization/attendance/live', [$att, 'live'], array_merge($auth, ['permission:attendance.view']));
        $router->get('/organization/attendance/employee/{id:int}', [$att, 'employeeHistory'], array_merge($auth, ['permission:attendance.view']));
        $router->get('/organization/attendance/exceptions', [$att, 'exceptions'], array_merge($auth, ['permission:attendance.view']));
        $router->post('/organization/attendance/exceptions/{id:int}/resolve', [$att, 'resolveException'], array_merge($auth, ['permission:attendance.manage', 'csrf']));
        $router->post('/organization/attendance/manual-event', [$att, 'manualEvent'], array_merge($auth, ['permission:attendance.manage', 'csrf']));
        $router->get('/organization/attendance/corrections', [$corr, 'index'], array_merge($auth, ['permission:attendance.review']));
        $router->post('/organization/attendance/corrections/{id:int}/approve', [$corr, 'approve'], array_merge($auth, ['permission:attendance.review', 'csrf']));
        $router->post('/organization/attendance/corrections/{id:int}/reject', [$corr, 'reject'], array_merge($auth, ['permission:attendance.review', 'csrf']));

        // Timesheets
        $router->get('/organization/timesheets', [$ts, 'index'], array_merge($auth, ['permission:timesheets.view']));
        $router->post('/organization/timesheets/periods', [$ts, 'createPeriod'], array_merge($auth, ['permission:timesheets.review', 'csrf']));
        $router->get('/organization/timesheets/periods/{id:int}', [$ts, 'showPeriod'], array_merge($auth, ['permission:timesheets.view']));
        $router->post('/organization/timesheets/periods/{id:int}/generate', [$ts, 'generate'], array_merge($auth, ['permission:timesheets.review', 'csrf']));
        $router->post('/organization/timesheets/periods/{id:int}/submit', [$ts, 'submitForApproval'], array_merge($auth, ['permission:timesheets.review', 'csrf']));
        $router->post('/organization/timesheets/periods/{id:int}/approve', [$ts, 'approve'], array_merge($auth, ['permission:timesheets.approve', 'csrf']));
        $router->post('/organization/timesheets/periods/{id:int}/reject', [$ts, 'reject'], array_merge($auth, ['permission:timesheets.approve', 'csrf']));
        $router->post('/organization/timesheets/periods/{id:int}/lock', [$ts, 'lock'], array_merge($auth, ['permission:timesheets.approve', 'csrf']));
        $router->get('/organization/timesheets/periods/{id:int}/entries/{eid:int}', [$ts, 'showEntry'], array_merge($auth, ['permission:timesheets.view']));

        // Leave
        $router->get('/organization/leave', [$leave, 'index'], array_merge($auth, ['permission:leave.view']));
        $router->get('/organization/leave/types', [$leave, 'types'], array_merge($auth, ['permission:leave.view']));
        $router->post('/organization/leave/types', [$leave, 'storeType'], array_merge($auth, ['permission:leave.manage', 'csrf']));
        $router->post('/organization/leave/types/{id:int}', [$leave, 'updateType'], array_merge($auth, ['permission:leave.manage', 'csrf']));
        $router->post('/organization/leave/requests/{id:int}/approve', [$leave, 'approve'], array_merge($auth, ['permission:leave.approve', 'csrf']));
        $router->post('/organization/leave/requests/{id:int}/reject', [$leave, 'reject'], array_merge($auth, ['permission:leave.approve', 'csrf']));
        $router->post('/organization/leave/requests/{id:int}/cancel', [$leave, 'cancel'], array_merge($auth, ['permission:leave.review', 'csrf']));
        $router->post('/organization/leave/balances/adjust', [$leave, 'adjustBalance'], array_merge($auth, ['permission:leave.manage', 'csrf']));
        $router->get('/organization/leave/calendar', [$leave, 'calendar'], array_merge($auth, ['permission:leave.view']));

        // Payroll
        $router->get('/organization/payroll/periods', [$payroll, 'periods'], array_merge($auth, ['permission:payroll.view']));
        $router->post('/organization/payroll/periods', [$payroll, 'createPeriod'], array_merge($auth, ['permission:payroll.manage_periods', 'csrf']));
        $router->get('/organization/payroll/periods/{id:int}', [$payroll, 'showPeriod'], array_merge($auth, ['permission:payroll.view']));
        $router->post('/organization/payroll/periods/{id:int}/process', [$payroll, 'process'], array_merge($auth, ['permission:payroll.process', 'csrf']));
        $router->post('/organization/payroll/periods/{id:int}/submit', [$payroll, 'submitForApproval'], array_merge($auth, ['permission:payroll.process', 'csrf']));
        $router->post('/organization/payroll/periods/{id:int}/approve', [$payroll, 'approve'], array_merge($auth, ['permission:payroll.approve', 'csrf']));
        $router->post('/organization/payroll/periods/{id:int}/lock', [$payroll, 'lock'], array_merge($auth, ['permission:payroll.approve', 'csrf']));
        $router->post('/organization/payroll/periods/{id:int}/publish', [$payroll, 'publish'], array_merge($auth, ['permission:payslips.publish', 'csrf']));
        $router->post('/organization/payroll/periods/{id:int}/cancel', [$payroll, 'cancel'], array_merge($auth, ['permission:payroll.manage_periods', 'csrf']));
        $router->get('/organization/payroll/items/{id:int}', [$payroll, 'showItem'], array_merge($auth, ['permission:payroll.view']));
        $router->get('/organization/payroll/register', [$payroll, 'register'], array_merge($auth, ['permission:payroll.view']));
        $router->get('/organization/payroll/rules', [$payroll, 'rules'], array_merge($auth, ['permission:payroll.view']));
        $router->post('/organization/payroll/rules', [$payroll, 'createRuleSet'], array_merge($auth, ['permission:payroll.manage_periods', 'csrf']));
        $router->post('/organization/payroll/rules/{id:int}/approve', [$payroll, 'approveRuleSet'], array_merge($auth, ['permission:payroll.approve', 'csrf']));
        $router->get('/organization/payroll/loans', [$payroll, 'loans'], array_merge($auth, ['permission:payroll.view']));
        $router->post('/organization/payroll/loans', [$payroll, 'createLoan'], array_merge($auth, ['permission:payroll.process', 'csrf']));
        $router->post('/organization/payroll/loans/{id:int}/cancel', [$payroll, 'cancelLoan'], array_merge($auth, ['permission:payroll.process', 'csrf']));

        // Payslips
        $router->get('/organization/payslips', [$payslips, 'index'], array_merge($auth, ['permission:payslips.publish']));
        $router->get('/organization/payslips/{id:int}/download', [$payslips, 'download'], array_merge($auth, ['permission:payslips.publish']));

        // Reports
        $router->get('/organization/reports', [$reports, 'index'], array_merge($auth, ['permission:reports.view']));
        $router->get('/organization/reports/{report}', [$reports, 'show'], array_merge($auth, ['permission:reports.view']));
        $router->get('/organization/reports/{report}/export/{format}', [$reports, 'export'], array_merge($auth, ['permission:reports.view']));

        // Admin
        $router->get('/organization/users', [$users, 'index'], array_merge($auth, ['permission:org.users.manage']));
        $router->post('/organization/users/invite', [$users, 'invite'], array_merge($auth, ['permission:org.users.manage', 'csrf']));
        $router->post('/organization/users/{id:int}/roles', [$users, 'updateRoles'], array_merge($auth, ['permission:org.users.manage', 'csrf']));
        $router->post('/organization/users/{id:int}/suspend', [$users, 'suspendMembership'], array_merge($auth, ['permission:org.users.manage', 'csrf']));
        $router->post('/organization/users/{id:int}/activate', [$users, 'activateMembership'], array_merge($auth, ['permission:org.users.manage', 'csrf']));
        $router->get('/organization/audit', [$audit, 'index'], array_merge($auth, ['permission:org.audit.view']));
        $router->get('/organization/settings', [$settings, 'index'], array_merge($auth, ['permission:org.settings.manage']));
        $router->post('/organization/settings', [$settings, 'save'], array_merge($auth, ['permission:org.settings.manage', 'csrf']));
    }
}
