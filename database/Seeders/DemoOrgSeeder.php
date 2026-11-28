<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * Seeds two fully independent demonstration organizations with complete
 * HR structures: users, memberships, departments, positions, employees,
 * employment records, compensation profiles, schedules, kiosks, holidays
 * and leave configuration.
 */
final class DemoOrgSeeder extends Seeder
{
    public function run(): void
    {
        $this->log('Seeding demonstration organizations...');

        $orgA = $this->seedNorthgate();
        $orgB = $this->seedBrewHaven();

        $this->log("  Organization A: Northgate Logistics Corp. (id={$orgA})");
        $this->log("  Organization B: Brew Haven Coffee Co. (id={$orgB})");
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createOrganization(array $data): int
    {
        $existing = Database::selectOne('SELECT id FROM organizations WHERE slug = ?', [$data['slug']]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        $orgId = Database::insert('organizations', $data + [
            'status' => 'active',
            'approved_at' => now_utc(),
            'created_at' => now_utc(),
        ]);
        Database::insert('organization_settings', ['organization_id' => $orgId]);
        return $orgId;
    }

    private function createUser(string $email, string $password, string $name, bool $mustChange = false): int
    {
        $existing = Database::selectOne('SELECT id FROM users WHERE email = ?', [$email]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        return Database::insert('users', [
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
            'name' => $name,
            'status' => 'active',
            'must_change_password' => $mustChange ? 1 : 0,
            'created_at' => now_utc(),
        ]);
    }

    private function createMembership(int $orgId, int $userId, array $roleSlugs, ?int $employeeId = null, string $status = 'active'): int
    {
        $existing = Database::selectOne(
            'SELECT id FROM organization_memberships WHERE organization_id = ? AND user_id = ?',
            [$orgId, $userId]
        );
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        $membershipId = Database::insert('organization_memberships', [
            'organization_id' => $orgId,
            'user_id' => $userId,
            'employee_id' => $employeeId,
            'status' => $status,
            'joined_at' => now_utc(),
        ]);
        foreach ($roleSlugs as $roleSlug) {
            Database::insert('membership_roles', [
                'membership_id' => $membershipId,
                'role_id' => self::roleId($roleSlug),
            ]);
        }
        return $membershipId;
    }

    private function createDepartment(int $orgId, string $name, ?string $code = null): int
    {
        $existing = Database::selectOne('SELECT id FROM departments WHERE organization_id = ? AND name = ?', [$orgId, $name]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        return Database::insert('departments', ['organization_id' => $orgId, 'name' => $name, 'code' => $code]);
    }

    private function createPosition(int $orgId, string $name, ?string $code = null, int $level = 3): int
    {
        $existing = Database::selectOne('SELECT id FROM positions WHERE organization_id = ? AND name = ?', [$orgId, $name]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        return Database::insert('positions', ['organization_id' => $orgId, 'name' => $name, 'code' => $code, 'level' => $level]);
    }

    private function createLocation(int $orgId, string $name, ?string $code = null): int
    {
        $existing = Database::selectOne('SELECT id FROM organization_locations WHERE organization_id = ? AND name = ?', [$orgId, $name]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        return Database::insert('organization_locations', ['organization_id' => $orgId, 'name' => $name, 'branch_code' => $code]);
    }

    private function createEmployee(int $orgId, array $e, int $createdBy): array
    {
        $existing = Database::selectOne(
            'SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?',
            [$orgId, $e['employee_number']]
        );
        if ($existing !== null) {
            return ['id' => (int)$existing['id'], 'existing' => true];
        }
        $employeeId = Database::insert('employees', [
            'organization_id' => $orgId,
            'employee_number' => $e['employee_number'],
            'first_name' => $e['first_name'],
            'middle_name' => $e['middle_name'] ?? null,
            'last_name' => $e['last_name'],
            'suffix' => $e['suffix'] ?? null,
            'email' => $e['email'] ?? null,
            'contact_number' => $e['contact_number'] ?? null,
            'address' => $e['address'] ?? null,
            'date_of_birth' => $e['date_of_birth'] ?? null,
            'emergency_contact_name' => $e['emergency_contact_name'] ?? null,
            'emergency_contact_number' => $e['emergency_contact_number'] ?? null,
            'user_id' => $e['user_id'] ?? null,
            'status' => 'active',
            'created_by' => $createdBy,
            'created_at' => now_utc(),
        ]);
        return ['id' => $employeeId, 'existing' => false];
    }

    private function createEmploymentRecord(int $orgId, int $employeeId, array $r): void
    {
        $existing = Database::selectOne(
            'SELECT id FROM employment_records WHERE employee_id = ? AND is_current = 1',
            [$employeeId]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert('employment_records', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'department_id' => $r['department_id'] ?? null,
            'position_id' => $r['position_id'] ?? null,
            'location_id' => $r['location_id'] ?? null,
            'employment_type' => $r['employment_type'] ?? 'full_time',
            'employment_status' => 'active',
            'start_date' => $r['start_date'],
            'supervisor_employee_id' => $r['supervisor_employee_id'] ?? null,
            'is_current' => 1,
            'created_by' => $r['created_by'] ?? null,
        ]);
    }

    private function createCompensationProfile(int $orgId, int $employeeId, array $c): void
    {
        $existing = Database::selectOne(
            'SELECT id FROM compensation_profiles WHERE employee_id = ? AND is_current = 1',
            [$employeeId]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert('compensation_profiles', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'salary_type' => $c['salary_type'],
            'monthly_rate' => $c['monthly_rate'] ?? 0,
            'daily_rate' => $c['daily_rate'] ?? 0,
            'hourly_rate' => $c['hourly_rate'] ?? 0,
            'daily_hours' => $c['daily_hours'] ?? 8,
            'effective_from' => $c['effective_from'] ?? '2026-01-01',
            'is_current' => 1,
        ]);
    }

    private function createSchedule(int $orgId, array $s): int
    {
        $existing = Database::selectOne('SELECT id FROM work_schedules WHERE organization_id = ? AND name = ?', [$orgId, $s['name']]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        $scheduleId = Database::insert('work_schedules', [
            'organization_id' => $orgId,
            'name' => $s['name'],
            'schedule_type' => $s['type'],
            'grace_minutes' => $s['grace'] ?? 5,
            'description' => $s['description'] ?? null,
        ]);
        foreach ($s['days'] as $dayOfWeek => $day) {
            Database::insert('work_schedule_days', [
                'schedule_id' => $scheduleId,
                'day_of_week' => $dayOfWeek,
                'is_working_day' => $day['working'] ? 1 : 0,
                'shift_start' => $day['working'] ? $day['start'] : null,
                'shift_end' => $day['working'] ? $day['end'] : null,
                'break_minutes' => $day['break_minutes'] ?? 0,
            ]);
        }
        return $scheduleId;
    }

    private function createAssignment(int $orgId, int $employeeId, int $scheduleId): void
    {
        $existing = Database::selectOne(
            'SELECT id FROM employee_schedule_assignments WHERE employee_id = ? AND is_current = 1',
            [$employeeId]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert('employee_schedule_assignments', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'schedule_id' => $scheduleId,
            'effective_from' => '2026-01-01',
            'is_current' => 1,
        ]);
    }

    private function createKiosk(int $orgId, int $locationId, string $name, string $deviceIdentifier, string $secret, int $registeredBy): void
    {
        $existing = Database::selectOne(
            'SELECT id FROM attendance_kiosks WHERE organization_id = ? AND device_identifier = ?',
            [$orgId, $deviceIdentifier]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert('attendance_kiosks', [
            'organization_id' => $orgId,
            'location_id' => $locationId,
            'name' => $name,
            'device_identifier' => $deviceIdentifier,
            'secret_hash' => password_hash($secret, PASSWORD_ARGON2ID),
            'status' => 'active',
            'registered_by' => $registeredBy,
        ]);
    }

    private function createLeaveType(int $orgId, string $name, string $code, bool $paid, float $days): void
    {
        $existing = Database::selectOne('SELECT id FROM leave_types WHERE organization_id = ? AND code = ?', [$orgId, $code]);
        if ($existing !== null) {
            return;
        }
        Database::insert('leave_types', [
            'organization_id' => $orgId,
            'name' => $name,
            'code' => $code,
            'is_paid' => $paid ? 1 : 0,
            'annual_entitlement_days' => $days,
            'accrual_method' => 'annual_grant',
        ]);
    }

    // ------------------------------------------------------------------
    // Organization A — Northgate Logistics Corp.
    // ------------------------------------------------------------------

    private function seedNorthgate(): int
    {
        $orgId = $this->createOrganization([
            'name' => 'Northgate Logistics Corp.',
            'slug' => 'northgate-logistics',
            'business_info' => 'Freight, warehousing and last-mile delivery services',
            'contact_email' => 'admin@northgate.test',
            'contact_phone' => '+63 2 8123 4567',
            'address' => '123 Northgate Ave., Quezon City',
            'city' => 'Quezon City',
            'timezone' => 'Asia/Manila',
            'currency' => 'PHP',
        ]);
        if ($this->orgHasEmployees($orgId)) {
            return $orgId;
        }

        // Users
        $ownerUserId = $this->createUser('owner@northgate.test', 'Owner@12345', 'Roberto Navarro');
        $hrUserId = $this->createUser('hr@northgate.test', 'Hr@12345', 'Patricia Cruz');
        $payrollUserId = $this->createUser('payroll@northgate.test', 'Payroll@12345', 'Nina Lopez');
        $supervisorUserId = $this->createUser('supervisor@northgate.test', 'Supervisor@12345', 'Maria Santos');
        $employeeUserId = $this->createUser('juan.delacruz@northgate.test', 'Employee@12345', 'Juan Dela Cruz');

        $this->createMembership($orgId, $ownerUserId, ['org_owner']);
        $this->createMembership($orgId, $hrUserId, ['hr_admin']);
        $this->createMembership($orgId, $payrollUserId, ['payroll_officer']);

        $ownerId = $ownerUserId;

        // Departments & positions
        $deptOperations = $this->createDepartment($orgId, 'Operations', 'OPS');
        $deptWarehouse = $this->createDepartment($orgId, 'Warehouse & Fulfillment', 'WH');
        $deptFleet = $this->createDepartment($orgId, 'Delivery Fleet', 'FLT');
        $deptFinance = $this->createDepartment($orgId, 'Finance', 'FIN');
        $deptHR = $this->createDepartment($orgId, 'Human Resources', 'HRD');

        $posOpsManager = $this->createPosition($orgId, 'Operations Manager', 'OPS-MGR', 2);
        $posWhSupervisor = $this->createPosition($orgId, 'Warehouse Supervisor', 'WH-SUP', 3);
        $posWhStaff = $this->createPosition($orgId, 'Warehouse Staff', 'WH-STF', 5);
        $posDriver = $this->createPosition($orgId, 'Delivery Driver', 'FLT-DRV', 5);
        $posDispatcher = $this->createPosition($orgId, 'Dispatcher', 'OPS-DSP', 4);
        $posAccountant = $this->createPosition($orgId, 'Accountant', 'FIN-ACC', 4);
        $posFinManager = $this->createPosition($orgId, 'Finance Manager', 'FIN-MGR', 2);
        $posHrOfficer = $this->createPosition($orgId, 'HR Officer', 'HR-OFC', 4);
        $posPayrollOfficer = $this->createPosition($orgId, 'Payroll Officer', 'HR-PAY', 4);

        // Locations
        $locMain = $this->createLocation($orgId, 'Main Office', 'HO');
        $locWarehouse = $this->createLocation($orgId, 'Warehouse Complex', 'WHC');

        // Kiosks
        $this->createKiosk($orgId, $locMain, 'Main Lobby Kiosk', 'northgate-main-lobby', 'Kiosk@North1', $ownerId);
        $this->createKiosk($orgId, $locWarehouse, 'Warehouse Gate Kiosk', 'northgate-wh-gate', 'Kiosk@North2', $ownerId);

        // Schedules
        $stdDay = $this->createSchedule($orgId, [
            'name' => 'Standard Day Shift (Mon-Sat)',
            'type' => 'regular',
            'grace' => 5,
            'description' => '08:00 - 17:00, Monday to Saturday',
            'days' => [
                0 => ['working' => false],
                1 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
                2 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
                3 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
                4 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
                5 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
                6 => ['working' => true, 'start' => '08:00:00', 'end' => '17:00:00', 'break_minutes' => 60],
            ],
        ]);
        $nightShift = $this->createSchedule($orgId, [
            'name' => 'Night Warehouse Shift (Mon-Fri)',
            'type' => 'night',
            'grace' => 10,
            'description' => '22:00 - 06:00 overnight, Monday to Friday',
            'days' => [
                0 => ['working' => false],
                1 => ['working' => true, 'start' => '22:00:00', 'end' => '06:00:00', 'break_minutes' => 45],
                2 => ['working' => true, 'start' => '22:00:00', 'end' => '06:00:00', 'break_minutes' => 45],
                3 => ['working' => true, 'start' => '22:00:00', 'end' => '06:00:00', 'break_minutes' => 45],
                4 => ['working' => true, 'start' => '22:00:00', 'end' => '06:00:00', 'break_minutes' => 45],
                5 => ['working' => true, 'start' => '22:00:00', 'end' => '06:00:00', 'break_minutes' => 45],
                6 => ['working' => false],
            ],
        ]);
        $officeDay = $this->createSchedule($orgId, [
            'name' => 'Office Day Shift (Mon-Fri)',
            'type' => 'regular',
            'grace' => 5,
            'description' => '08:30 - 17:30, Monday to Friday',
            'days' => [
                0 => ['working' => false],
                1 => ['working' => true, 'start' => '08:30:00', 'end' => '17:30:00', 'break_minutes' => 60],
                2 => ['working' => true, 'start' => '08:30:00', 'end' => '17:30:00', 'break_minutes' => 60],
                3 => ['working' => true, 'start' => '08:30:00', 'end' => '17:30:00', 'break_minutes' => 60],
                4 => ['working' => true, 'start' => '08:30:00', 'end' => '17:30:00', 'break_minutes' => 60],
                5 => ['working' => true, 'start' => '08:30:00', 'end' => '17:30:00', 'break_minutes' => 60],
                6 => ['working' => false],
            ],
        ]);

        // Employees (employee data: number, first, last, dept, pos, salary, schedule)
        $employees = [
            ['employee_number' => 'NGL-0001', 'first_name' => 'Maria', 'last_name' => 'Santos', 'dept' => $deptOperations, 'pos' => $posOpsManager, 'salary_type' => 'monthly', 'monthly_rate' => '65000.00', 'schedule' => $officeDay, 'user' => $supervisorUserId, 'email' => 'maria.santos@northgate.test'],
            ['employee_number' => 'NGL-0002', 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'dept' => $deptWarehouse, 'pos' => $posWhStaff, 'salary_type' => 'daily', 'daily_rate' => '645.00', 'schedule' => $stdDay, 'email' => 'juan.delacruz@northgate.test'],
            ['employee_number' => 'NGL-0003', 'first_name' => 'Pedro', 'last_name' => 'Ramirez', 'dept' => $deptFleet, 'pos' => $posDriver, 'salary_type' => 'daily', 'daily_rate' => '620.00', 'schedule' => $stdDay, 'email' => 'pedro.ramirez@northgate.test'],
            ['employee_number' => 'NGL-0004', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'dept' => $deptOperations, 'pos' => $posDispatcher, 'salary_type' => 'daily', 'daily_rate' => '600.00', 'schedule' => $stdDay, 'email' => 'ana.reyes@northgate.test'],
            ['employee_number' => 'NGL-0005', 'first_name' => 'Carlo', 'last_name' => 'Mendoza', 'dept' => $deptWarehouse, 'pos' => $posWhStaff, 'salary_type' => 'daily', 'daily_rate' => '645.00', 'schedule' => $nightShift, 'email' => 'carlo.mendoza@northgate.test'],
            ['employee_number' => 'NGL-0006', 'first_name' => 'Sofia', 'last_name' => 'Garcia', 'dept' => $deptWarehouse, 'pos' => $posWhSupervisor, 'salary_type' => 'monthly', 'monthly_rate' => '32000.00', 'schedule' => $stdDay, 'email' => 'sofia.garcia@northgate.test'],
            ['employee_number' => 'NGL-0007', 'first_name' => 'Luis', 'last_name' => 'Bautista', 'dept' => $deptFleet, 'pos' => $posDriver, 'salary_type' => 'daily', 'daily_rate' => '620.00', 'schedule' => $stdDay, 'email' => 'luis.bautista@northgate.test'],
            ['employee_number' => 'NGL-0008', 'first_name' => 'Grace', 'last_name' => 'Lim', 'dept' => $deptFinance, 'pos' => $posAccountant, 'salary_type' => 'monthly', 'monthly_rate' => '38000.00', 'schedule' => $officeDay, 'email' => 'grace.lim@northgate.test'],
            ['employee_number' => 'NGL-0009', 'first_name' => 'Ramon', 'last_name' => 'Villanueva', 'dept' => $deptFinance, 'pos' => $posFinManager, 'salary_type' => 'monthly', 'monthly_rate' => '72000.00', 'schedule' => $officeDay, 'email' => 'ramon.villanueva@northgate.test'],
            ['employee_number' => 'NGL-0010', 'first_name' => 'Ella', 'last_name' => 'Torres', 'dept' => $deptHR, 'pos' => $posHrOfficer, 'salary_type' => 'monthly', 'monthly_rate' => '35000.00', 'schedule' => $officeDay, 'email' => 'ella.torres@northgate.test'],
            ['employee_number' => 'NGL-0011', 'first_name' => 'Mark', 'last_name' => 'Aquino', 'dept' => $deptOperations, 'pos' => $posDispatcher, 'salary_type' => 'daily', 'daily_rate' => '600.00', 'schedule' => $stdDay, 'email' => 'mark.aquino@northgate.test'],
            ['employee_number' => 'NGL-0012', 'first_name' => 'Joy', 'last_name' => 'Fernandez', 'dept' => $deptWarehouse, 'pos' => $posWhStaff, 'salary_type' => 'daily', 'daily_rate' => '645.00', 'schedule' => $nightShift, 'email' => 'joy.fernandez@northgate.test'],
            ['employee_number' => 'NGL-0013', 'first_name' => 'Leo', 'last_name' => 'Castro', 'dept' => $deptFleet, 'pos' => $posDriver, 'salary_type' => 'daily', 'daily_rate' => '620.00', 'schedule' => $stdDay, 'email' => 'leo.castro@northgate.test'],
            ['employee_number' => 'NGL-0014', 'first_name' => 'Nina', 'middle_name' => 'Reyes', 'last_name' => 'Lopez', 'dept' => $deptHR, 'pos' => $posPayrollOfficer, 'salary_type' => 'monthly', 'monthly_rate' => '36000.00', 'schedule' => $officeDay, 'email' => 'nina.lopez@northgate.test'],
        ];

        // Link the department supervisor login to Maria Santos after she exists.
        $mariaId = null;
        foreach ($employees as $e) {
            $userId = null;
            if (isset($e['user'])) {
                $userId = $e['user'];
            }
            $created = $this->createEmployee($orgId, $e + ['user_id' => $userId], $ownerId);
            $employeeId = $created['id'];
            if ($e['employee_number'] === 'NGL-0001') {
                $mariaId = $employeeId;
            }
        }

        // Supervisor membership tied to Maria Santos' employee record.
        $this->createMembership($orgId, $supervisorUserId, ['department_supervisor', 'employee'], $mariaId);

        // Employee portal demo login linked to Juan Dela Cruz (NGL-0002).
        $juan = Database::selectOne("SELECT id FROM employees WHERE organization_id = ? AND employee_number = 'NGL-0002'", [$orgId]);
        if ($juan !== null) {
            Database::update('employees', ['user_id' => $employeeUserId], 'id = ?', [$juan['id']]);
            $this->createMembership($orgId, $employeeUserId, ['employee'], (int)$juan['id']);
        }

        // Second pass: employment records + compensation + schedule assignments.
        foreach ($employees as $e) {
            $row = Database::selectOne(
                'SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?',
                [$orgId, $e['employee_number']]
            );
            $employeeId = (int)$row['id'];
            $supervisorId = in_array($e['pos'], [$posWhStaff, $posDriver], true) ? ($e['dept'] === $deptWarehouse ? $mariaId : $mariaId) : null;
            $this->createEmploymentRecord($orgId, $employeeId, [
                'department_id' => $e['dept'],
                'position_id' => $e['pos'],
                'location_id' => $e['dept'] === $deptWarehouse ? $locWarehouse : $locMain,
                'start_date' => '2025-06-01',
                'supervisor_employee_id' => $supervisorId,
                'created_by' => $ownerId,
            ]);
            $this->createCompensationProfile($orgId, $employeeId, [
                'salary_type' => $e['salary_type'],
                'monthly_rate' => $e['monthly_rate'] ?? 0,
                'daily_rate' => $e['daily_rate'] ?? 0,
                'hourly_rate' => isset($e['daily_rate']) ? (string)round(((float)$e['daily_rate']) / 8, 4) : '0.0000',
                'effective_from' => '2026-01-01',
            ]);
            $this->createAssignment($orgId, $employeeId, $e['schedule']);
        }

        // Allowances.
        $this->seedAllowances($orgId, [
            ['codes' => ['NGL-0001', 'NGL-0009'], 'name' => 'Transportation Allowance', 'amount' => '1500.00'],
            ['codes' => ['NGL-0003', 'NGL-0007', 'NGL-0013'], 'name' => 'Fuel Allowance', 'amount' => '800.00'],
            ['codes' => ['NGL-0002', 'NGL-0005', 'NGL-0012'], 'name' => 'Meal Allowance', 'amount' => '500.00'],
        ]);

        // Holidays (Philippine regular holidays sample; verify officially each year).
        foreach ([
            ['2026-12-25', 'Christmas Day', 'regular'],
            ['2026-12-30', 'Rizal Day', 'regular'],
            ['2026-12-31', 'Last Day of the Year', 'special_non_working'],
            ['2027-01-01', "New Year's Day", 'regular'],
        ] as [$date, $name, $type]) {
            $existing = Database::selectOne('SELECT id FROM holidays WHERE organization_id = ? AND holiday_date = ? AND name = ?', [$orgId, $date, $name]);
            if ($existing === null) {
                Database::insert('holidays', ['organization_id' => $orgId, 'holiday_date' => $date, 'name' => $name, 'holiday_type' => $type, 'created_by' => $ownerId]);
            }
        }

        // Leave types + balances.
        foreach ([['Vacation Leave', 'VL', 1, 15.0], ['Sick Leave', 'SL', 1, 10.0], ['Emergency Leave', 'EL', 0, 5.0], ['Maternity Leave', 'ML', 1, 105.0]] as [$name, $code, $paid, $days]) {
            $this->createLeaveType($orgId, $name, $code, (bool)$paid, $days);
        }
        $this->seedLeaveBalances($orgId, 2026);

        // Loans.
        $this->seedLoan($orgId, 'NGL-0002', 'cash_advance', 'Cash advance - November', '3000.00', '500.00');
        $this->seedLoan($orgId, 'NGL-0005', 'loan', 'Emergency loan', '15000.00', '1250.00');

        return $orgId;
    }

    // ------------------------------------------------------------------
    // Organization B — Brew Haven Coffee Co.
    // ------------------------------------------------------------------

    private function seedBrewHaven(): int
    {
        $orgId = $this->createOrganization([
            'name' => 'Brew Haven Coffee Co.',
            'slug' => 'brew-haven',
            'business_info' => 'Specialty coffee shop chain',
            'contact_email' => 'admin@brewhaven.test',
            'contact_phone' => '+63 32 555 0184',
            'address' => '21 Mango Ave., Cebu City',
            'city' => 'Cebu City',
            'timezone' => 'Asia/Manila',
            'currency' => 'PHP',
        ]);
        if ($this->orgHasEmployees($orgId)) {
            return $orgId;
        }

        $ownerUserId = $this->createUser('owner@brewhaven.test', 'Owner@54321', 'Isabel Cruz');
        $hrUserId = $this->createUser('hr@brewhaven.test', 'BrewHr@12345', 'Katherine Yu');
        $payrollUserId = $this->createUser('payroll@brewhaven.test', 'BrewPay@12345', 'Samuel Go');
        $employeeUserId = $this->createUser('sofia.reyes@brewhaven.test', 'BrewEmp@12345', 'Sofia Reyes');

        $this->createMembership($orgId, $ownerUserId, ['org_owner']);
        $this->createMembership($orgId, $hrUserId, ['hr_admin']);
        $this->createMembership($orgId, $payrollUserId, ['payroll_officer']);

        $ownerId = $ownerUserId;

        $deptCafe = $this->createDepartment($orgId, 'Cafe Operations', 'CAFE');
        $deptKitchen = $this->createDepartment($orgId, 'Kitchen', 'KTHN');
        $deptMgmt = $this->createDepartment($orgId, 'Management', 'MGMT');

        $posBarista = $this->createPosition($orgId, 'Barista', 'BAR', 5);
        $posHeadBarista = $this->createPosition($orgId, 'Head Barista', 'HBAR', 4);
        $posKitchen = $this->createPosition($orgId, 'Kitchen Staff', 'KIT', 5);
        $posManager = $this->createPosition($orgId, 'Store Manager', 'SMGR', 3);

        $locStore = $this->createLocation($orgId, 'Mango Avenue Branch', 'MNG');
        $this->createKiosk($orgId, $locStore, 'Store Front Kiosk', 'brewhaven-front', 'Kiosk@Brew1', $ownerId);

        $morning = $this->createSchedule($orgId, [
            'name' => 'Cafe Morning Shift',
            'type' => 'regular',
            'grace' => 5,
            'description' => '06:00 - 14:00, Monday to Saturday',
            'days' => [
                0 => ['working' => false],
                1 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
                2 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
                3 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
                4 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
                5 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
                6 => ['working' => true, 'start' => '06:00:00', 'end' => '14:00:00', 'break_minutes' => 30],
            ],
        ]);
        $evening = $this->createSchedule($orgId, [
            'name' => 'Cafe Evening Shift',
            'type' => 'regular',
            'grace' => 5,
            'description' => '14:00 - 22:00, Monday to Saturday',
            'days' => [
                0 => ['working' => false],
                1 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
                2 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
                3 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
                4 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
                5 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
                6 => ['working' => true, 'start' => '14:00:00', 'end' => '22:00:00', 'break_minutes' => 30],
            ],
        ]);

        $employees = [
            ['employee_number' => 'BRH-0001', 'first_name' => 'Isabel', 'last_name' => 'Cruz', 'dept' => $deptMgmt, 'pos' => $posManager, 'salary_type' => 'monthly', 'monthly_rate' => '45000.00', 'schedule' => $morning, 'email' => 'isabel.cruz@brewhaven.test'],
            ['employee_number' => 'BRH-0002', 'first_name' => 'Sofia', 'last_name' => 'Reyes', 'dept' => $deptCafe, 'pos' => $posBarista, 'salary_type' => 'hourly', 'hourly_rate' => '78.0000', 'schedule' => $morning, 'user' => $employeeUserId, 'email' => 'sofia.reyes@brewhaven.test'],
            ['employee_number' => 'BRH-0003', 'first_name' => 'Miguel', 'last_name' => 'Tan', 'dept' => $deptCafe, 'pos' => $posBarista, 'salary_type' => 'hourly', 'hourly_rate' => '75.0000', 'schedule' => $evening, 'email' => 'miguel.tan@brewhaven.test'],
            ['employee_number' => 'BRH-0004', 'first_name' => 'Angela', 'last_name' => 'Dizon', 'dept' => $deptKitchen, 'pos' => $posKitchen, 'salary_type' => 'daily', 'daily_rate' => '580.00', 'schedule' => $morning, 'email' => 'angela.dizon@brewhaven.test'],
            ['employee_number' => 'BRH-0005', 'first_name' => 'Paolo', 'last_name' => 'Mendiola', 'dept' => $deptCafe, 'pos' => $posHeadBarista, 'salary_type' => 'monthly', 'monthly_rate' => '26000.00', 'schedule' => $evening, 'email' => 'paolo.mendiola@brewhaven.test'],
            ['employee_number' => 'BRH-0006', 'first_name' => 'Rachelle', 'last_name' => 'Ong', 'dept' => $deptKitchen, 'pos' => $posKitchen, 'salary_type' => 'daily', 'daily_rate' => '580.00', 'schedule' => $evening, 'email' => 'rachelle.ong@brewhaven.test'],
            ['employee_number' => 'BRH-0007', 'first_name' => 'Dennis', 'last_name' => 'Uy', 'dept' => $deptCafe, 'pos' => $posBarista, 'salary_type' => 'hourly', 'hourly_rate' => '75.0000', 'schedule' => $morning, 'email' => 'dennis.uy@brewhaven.test'],
            ['employee_number' => 'BRH-0008', 'first_name' => 'Tricia', 'last_name' => 'Lim', 'dept' => $deptMgmt, 'pos' => $posManager, 'salary_type' => 'monthly', 'monthly_rate' => '40000.00', 'schedule' => $morning, 'email' => 'tricia.lim@brewhaven.test'],
        ];

        foreach ($employees as $e) {
            $created = $this->createEmployee($orgId, $e + ['user_id' => $e['user'] ?? null], $ownerId);
            $employeeId = $created['id'];
            $this->createEmploymentRecord($orgId, $employeeId, [
                'department_id' => $e['dept'],
                'position_id' => $e['pos'],
                'location_id' => $locStore,
                'start_date' => '2025-09-15',
                'created_by' => $ownerId,
            ]);
            $this->createCompensationProfile($orgId, $employeeId, [
                'salary_type' => $e['salary_type'],
                'monthly_rate' => $e['monthly_rate'] ?? 0,
                'daily_rate' => $e['daily_rate'] ?? 0,
                'hourly_rate' => $e['hourly_rate'] ?? (isset($e['daily_rate']) ? (string)round(((float)$e['daily_rate']) / 8, 4) : '0.0000'),
                'effective_from' => '2026-01-01',
            ]);
            $this->createAssignment($orgId, $employeeId, $e['schedule']);
        }

        // Link the employee login to Sofia Reyes (BRH-0002).
        $sofia = Database::selectOne("SELECT id FROM employees WHERE organization_id = ? AND employee_number = 'BRH-0002'", [$orgId]);
        if ($sofia !== null) {
            Database::update('employees', ['user_id' => $employeeUserId], 'id = ?', [$sofia['id']]);
            $this->createMembership($orgId, $employeeUserId, ['employee'], (int)$sofia['id']);
        }

        $this->seedAllowances($orgId, [
            ['codes' => ['BRH-0002', 'BRH-0003', 'BRH-0007'], 'name' => 'Transportation Allowance', 'amount' => '400.00'],
        ]);

        foreach ([
            ['2026-12-25', 'Christmas Day', 'regular'],
            ['2027-01-01', "New Year's Day", 'regular'],
        ] as [$date, $name, $type]) {
            $existing = Database::selectOne('SELECT id FROM holidays WHERE organization_id = ? AND holiday_date = ? AND name = ?', [$orgId, $date, $name]);
            if ($existing === null) {
                Database::insert('holidays', ['organization_id' => $orgId, 'holiday_date' => $date, 'name' => $name, 'holiday_type' => $type, 'created_by' => $ownerId]);
            }
        }

        foreach ([['Vacation Leave', 'VL', 1, 12.0], ['Sick Leave', 'SL', 1, 8.0], ['Emergency Leave', 'EL', 0, 3.0]] as [$name, $code, $paid, $days]) {
            $this->createLeaveType($orgId, $name, $code, (bool)$paid, $days);
        }
        $this->seedLeaveBalances($orgId, 2026);

        $this->seedLoan($orgId, 'BRH-0003', 'cash_advance', 'Cash advance', '2000.00', '500.00');

        return $orgId;
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    private function orgHasEmployees(int $orgId): bool
    {
        return (int)Database::scalar('SELECT COUNT(*) FROM employees WHERE organization_id = ?', [$orgId]) > 0;
    }

    private function seedAllowances(int $orgId, array $groups): void
    {
        foreach ($groups as $group) {
            foreach ($group['codes'] as $code) {
                $emp = Database::selectOne('SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?', [$orgId, $code]);
                if ($emp === null) {
                    continue;
                }
                $existing = Database::selectOne(
                    'SELECT id FROM compensation_components WHERE organization_id = ? AND employee_id = ? AND name = ? AND is_active = 1',
                    [$orgId, $emp['id'], $group['name']]
                );
                if ($existing === null) {
                    Database::insert('compensation_components', [
                        'organization_id' => $orgId,
                        'employee_id' => $emp['id'],
                        'component_type' => 'allowance',
                        'name' => $group['name'],
                        'amount' => $group['amount'],
                        'frequency' => 'per_payroll',
                        'effective_from' => '2026-01-01',
                    ]);
                }
            }
        }
    }

    private function seedLeaveBalances(int $orgId, int $year): void
    {
        $types = Database::select('SELECT id, annual_entitlement_days FROM leave_types WHERE organization_id = ? AND status = "active"', [$orgId]);
        $employees = Database::select('SELECT id FROM employees WHERE organization_id = ? AND status = "active"', [$orgId]);
        foreach ($employees as $employee) {
            foreach ($types as $type) {
                $existing = Database::selectOne(
                    'SELECT id FROM leave_balances WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [$employee['id'], $type['id'], $year]
                );
                if ($existing === null) {
                    Database::insert('leave_balances', [
                        'organization_id' => $orgId,
                        'employee_id' => $employee['id'],
                        'leave_type_id' => $type['id'],
                        'year' => $year,
                        'entitled_days' => $type['annual_entitlement_days'],
                    ]);
                }
            }
        }
    }

    private function seedLoan(int $orgId, string $employeeNumber, string $type, string $description, string $principal, string $installment): void
    {
        $emp = Database::selectOne('SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?', [$orgId, $employeeNumber]);
        if ($emp === null) {
            return;
        }
        $existing = Database::selectOne(
            'SELECT id FROM employee_loans WHERE organization_id = ? AND employee_id = ? AND description = ?',
            [$orgId, $emp['id'], $description]
        );
        if ($existing !== null) {
            return;
        }
        $installments = (int)ceil((float)$principal / (float)$installment);
        Database::insert('employee_loans', [
            'organization_id' => $orgId,
            'employee_id' => $emp['id'],
            'loan_type' => $type,
            'description' => $description,
            'principal' => $principal,
            'balance' => $principal,
            'installment_amount' => $installment,
            'installments_total' => $installments,
            'status' => 'active',
            'start_date' => '2026-11-01',
        ]);
    }
}
