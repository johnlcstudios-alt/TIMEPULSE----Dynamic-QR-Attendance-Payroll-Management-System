<?php

declare(strict_types=1);

/**
 * Portal navigation definitions.
 * Each item: [path, label, icon, permission_or_null, badge_key_or_null]
 * Visibility is filtered server-side by Rbac permissions; the backend
 * always enforces permissions independently on every route.
 */

return [
    'platform' => [
        'main' => [
            ['/platform', 'Overview', 'dash', null],
            ['/platform/organizations', 'Organizations', 'building', 'platform.organizations.view'],
            ['/platform/pending-registrations', 'Pending Registrations', 'hourglass', 'platform.organizations.view', 'pending_orgs'],
            ['/platform/users', 'Platform Users', 'users', 'platform.users.view'],
        ],
        'system' => [
            ['/platform/monitoring', 'System Monitoring', 'pulse', 'platform.dashboard'],
            ['/platform/security-events', 'Security Events', 'shield', 'platform.dashboard'],
            ['/platform/audit', 'Audit Logs', 'list', 'platform.audit.view'],
            ['/platform/settings', 'Platform Settings', 'gear', 'platform.settings.manage'],
        ],
    ],
    'organization' => [
        'main' => [
            ['/organization', 'Overview', 'dash', null],
            ['/organization/attendance/live', 'Live Attendance', 'pulse', 'attendance.view'],
            ['/organization/attendance', 'Attendance', 'calendar', 'attendance.view'],
            ['/organization/attendance/exceptions', 'Exceptions', 'alert', 'attendance.view'],
            ['/organization/kiosks', 'QR Kiosks', 'qr', 'kiosks.manage'],
        ],
        'workforce' => [
            ['/organization/employees', 'Employees', 'users', 'employees.view'],
            ['/organization/departments', 'Departments', 'building', 'employees.view'],
            ['/organization/positions', 'Positions', 'badge', 'employees.view'],
            ['/organization/schedules', 'Schedules', 'clock', 'schedules.view'],
            ['/organization/holidays', 'Holidays', 'star', 'schedules.view'],
        ],
        'time_and_leave' => [
            ['/organization/timesheets', 'Timesheets', 'sheet', 'timesheets.view'],
            ['/organization/leave', 'Leave Management', 'plane', 'leave.view'],
        ],
        'payroll' => [
            ['/organization/payroll/periods', 'Payroll Periods', 'wallet', 'payroll.view'],
            ['/organization/payroll/register', 'Payroll Register', 'rows', 'payroll.view'],
            ['/organization/payslips', 'Payslips', 'doc', 'payslips.publish'],
            ['/organization/payroll/rules', 'Payroll Rules', 'scale', 'payroll.view'],
        ],
        'admin' => [
            ['/organization/reports', 'Reports', 'chart', 'reports.view'],
            ['/organization/users', 'User Management', 'key', 'org.users.manage'],
            ['/organization/audit', 'Audit Logs', 'list', 'org.audit.view'],
            ['/organization/settings', 'Settings', 'gear', 'org.settings.manage'],
        ],
    ],
    'employee' => [
        'main' => [
            ['/employee', 'Dashboard', 'dash', null],
            ['/employee/qr', 'My Attendance QR', 'qr', 'self.qr'],
            ['/employee/attendance', 'My Attendance', 'calendar', 'attendance.view'],
            ['/employee/schedule', 'My Schedule', 'clock', 'self.profile'],
            ['/employee/timesheets', 'My Timesheets', 'sheet', 'timesheets.view'],
        ],
        'requests' => [
            ['/employee/leave', 'My Leave', 'plane', 'leave.view'],
            ['/employee/leave/request', 'Request Leave', 'plus', 'leave.request'],
            ['/employee/corrections', 'Attendance Corrections', 'edit', 'attendance.view'],
        ],
        'payroll' => [
            ['/employee/payroll', 'My Payroll', 'wallet', 'payslips.view_own'],
            ['/employee/payslips', 'My Payslips', 'doc', 'payslips.view_own'],
        ],
        'other' => [
            ['/employee/announcements', 'Announcements', 'megaphone', 'self.profile'],
        ],
    ],
];
