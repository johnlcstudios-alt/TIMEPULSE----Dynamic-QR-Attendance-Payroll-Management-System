<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * Seeds roles, permissions and role-permission mappings.
 */
final class RbacSeeder extends Seeder
{
    public const PERMISSIONS = [
        // Platform administration
        ['platform.dashboard', 'platform', 'Access the platform admin dashboard'],
        ['platform.organizations.view', 'platform', 'View organizations'],
        ['platform.organizations.manage', 'platform', 'Approve / suspend organizations'],
        ['platform.users.view', 'platform', 'View platform users'],
        ['platform.users.manage', 'platform', 'Manage platform users'],
        ['platform.audit.view', 'platform', 'View platform audit logs'],
        ['platform.settings.manage', 'platform', 'Manage platform settings'],

        // Organization administration
        ['org.settings.manage', 'organization', 'Manage organization settings'],
        ['org.users.manage', 'organization', 'Manage organization users and roles'],
        ['org.audit.view', 'organization', 'View organization audit logs'],

        // Employees & HR
        ['employees.view', 'employees', 'View employees'],
        ['employees.manage', 'employees', 'Create and edit employees'],
        ['employees.archive', 'employees', 'Archive employees'],
        ['departments.manage', 'employees', 'Manage departments and positions'],
        ['compensation.manage', 'employees', 'Manage compensation profiles'],
        ['employment.manage', 'employees', 'Manage employment records'],

        // Schedules
        ['schedules.view', 'schedules', 'View work schedules'],
        ['schedules.manage', 'schedules', 'Manage work schedules and assignments'],

        // Attendance
        ['attendance.view', 'attendance', 'View attendance'],
        ['attendance.view_all', 'attendance', 'View all attendance across the organization'],
        ['attendance.manage', 'attendance', 'Manually adjust / void attendance events'],
        ['attendance.review', 'attendance', 'Review attendance correction requests'],
        ['kiosks.manage', 'attendance', 'Register and revoke attendance kiosks'],

        // Timesheets
        ['timesheets.view', 'timesheets', 'View timesheets'],
        ['timesheets.review', 'timesheets', 'Review timesheets'],
        ['timesheets.approve', 'timesheets', 'Approve timesheets'],

        // Leave
        ['leave.view', 'leave', 'View leave requests and balances'],
        ['leave.request', 'leave', 'Submit leave requests'],
        ['leave.review', 'leave', 'Review leave requests'],
        ['leave.approve', 'leave', 'Approve or reject leave requests'],
        ['leave.manage', 'leave', 'Manage leave types and balances'],

        // Payroll
        ['payroll.view', 'payroll', 'View payroll data'],
        ['payroll.manage_periods', 'payroll', 'Create payroll periods'],
        ['payroll.process', 'payroll', 'Process payroll batches'],
        ['payroll.review', 'payroll', 'Review payroll computations'],
        ['payroll.approve', 'payroll', 'Approve payroll batches'],
        ['payslips.publish', 'payroll', 'Lock payroll and publish payslips'],
        ['payslips.view_own', 'payroll', 'View own payslips'],

        // Reports
        ['reports.view', 'reports', 'View and export reports'],

        // Self-service
        ['self.qr', 'self', 'Generate own attendance QR credentials'],
        ['self.profile', 'self', 'View and edit own profile'],
    ];

    public const ROLES = [
        'platform_admin' => ['Platform Administrator', 'Manages the TIMEPULSE platform'],
        'org_owner' => ['Organization Owner', 'Full control of the organization workspace'],
        'hr_admin' => ['HR Administrator', 'Employee records, schedules, attendance and leave'],
        'payroll_officer' => ['Payroll Officer', 'Payroll processing and payslips'],
        'department_supervisor' => ['Department Supervisor', 'Departmental attendance, timesheet and leave review'],
        'employee' => ['Employee', 'Employee self-service portal'],
    ];

    public const ROLE_PERMISSIONS = [
        'platform_admin' => ['platform.dashboard', 'platform.organizations.view', 'platform.organizations.manage', 'platform.users.view', 'platform.users.manage', 'platform.audit.view', 'platform.settings.manage'],
        'org_owner' => ['org.settings.manage', 'org.users.manage', 'org.audit.view', 'employees.view', 'employees.manage', 'employees.archive', 'departments.manage', 'compensation.manage', 'employment.manage', 'schedules.view', 'schedules.manage', 'attendance.view', 'attendance.view_all', 'attendance.manage', 'attendance.review', 'kiosks.manage', 'timesheets.view', 'timesheets.review', 'timesheets.approve', 'leave.view', 'leave.review', 'leave.approve', 'leave.manage', 'payroll.view', 'payroll.manage_periods', 'payroll.process', 'payroll.review', 'payroll.approve', 'payslips.publish', 'reports.view'],
        'hr_admin' => ['employees.view', 'employees.manage', 'employees.archive', 'departments.manage', 'compensation.manage', 'employment.manage', 'schedules.view', 'schedules.manage', 'attendance.view', 'attendance.view_all', 'attendance.manage', 'attendance.review', 'kiosks.manage', 'timesheets.view', 'timesheets.review', 'timesheets.approve', 'leave.view', 'leave.review', 'leave.approve', 'leave.manage', 'reports.view'],
        'payroll_officer' => ['employees.view', 'compensation.manage', 'attendance.view', 'attendance.view_all', 'timesheets.view', 'timesheets.review', 'payroll.view', 'payroll.manage_periods', 'payroll.process', 'payroll.review', 'payroll.approve', 'payslips.publish', 'reports.view'],
        'department_supervisor' => ['employees.view', 'attendance.view', 'timesheets.view', 'timesheets.review', 'leave.view', 'leave.review', 'reports.view'],
        'employee' => ['employees.view', 'attendance.view', 'timesheets.view', 'leave.view', 'leave.request', 'payslips.view_own', 'self.qr', 'self.profile'],
    ];

    public function run(): void
    {
        $this->log('Seeding roles & permissions...');

        foreach (self::PERMISSIONS as [$name, $module, $description]) {
            $existing = Database::selectOne('SELECT id FROM permissions WHERE name = ?', [$name]);
            if ($existing === null) {
                Database::insert('permissions', ['name' => $name, 'module' => $module, 'description' => $description]);
            }
        }

        foreach (self::ROLES as $slug => [$name, $description]) {
            $existing = Database::selectOne('SELECT id FROM roles WHERE slug = ?', [$slug]);
            if ($existing === null) {
                Database::insert('roles', ['slug' => $slug, 'name' => $name, 'description' => $description, 'is_system' => 1]);
            }
        }

        foreach (self::ROLE_PERMISSIONS as $roleSlug => $permissionNames) {
            $roleId = self::roleId($roleSlug);
            foreach ($permissionNames as $permissionName) {
                $permissionId = (int)Database::scalar('SELECT id FROM permissions WHERE name = ?', [$permissionName]);
                if ($permissionId > 0) {
                    Database::run(
                        'INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                        [$roleId, $permissionId]
                    );
                }
            }
        }

        $this->log('  ' . count(self::PERMISSIONS) . ' permissions, ' . count(self::ROLES) . ' roles, mappings applied.');
    }
}
