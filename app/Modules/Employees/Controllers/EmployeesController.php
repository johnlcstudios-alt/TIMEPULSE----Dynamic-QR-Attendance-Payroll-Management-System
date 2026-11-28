<?php

declare(strict_types=1);

namespace App\Modules\Employees\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Logger;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;
use App\Services\NotificationService;

/**
 * Employee management (HR module).
 */
final class EmployeesController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $search = trim((string)$request->input('q', ''));
        $deptFilter = $request->int('department', 0);
        $statusFilter = (string)$request->input('status', 'active');
        $page = max(1, $request->int('page', 1));
        $perPage = 25;

        $where = ['e.organization_id = ?'];
        $params = [$orgId];
        if ($statusFilter === 'archived') {
            $where[] = 'e.status = "archived"';
        } elseif ($statusFilter === 'all') {
            // no filter
        } else {
            $where[] = 'e.status = "active"';
        }
        if ($deptFilter > 0) {
            $where[] = 'er.department_id = ?';
            $params[] = $deptFilter;
        }
        if ($search !== '') {
            $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.employee_number LIKE ? OR e.email LIKE ?)';
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        $whereSql = implode(' AND ', $where);

        $total = (int)Database::scalar(
            "SELECT COUNT(*) FROM employees e
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             WHERE {$whereSql}",
            $params
        );
        $employees = Database::select(
            "SELECT e.*, er.employment_type, er.employment_status, er.start_date,
                    d.name AS department_name, p.name AS position_name,
                    cp.salary_type, cp.monthly_rate, cp.daily_rate, cp.hourly_rate,
                    u.email AS login_email
             FROM employees e
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             LEFT JOIN positions p ON p.id = er.position_id
             LEFT JOIN compensation_profiles cp ON cp.employee_id = e.id AND cp.is_current = 1
             LEFT JOIN users u ON u.id = e.user_id
             WHERE {$whereSql}
             ORDER BY e.employee_number ASC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $params
        );

        $departments = Database::select(
            'SELECT id, name FROM departments WHERE organization_id = ? AND deleted_at IS NULL AND status = "active" ORDER BY name',
            [$orgId]
        );

        return $this->view('organization.employees.index', [
            'title' => 'Employees',
            'employees' => $employees,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'search' => $search,
            'deptFilter' => $deptFilter,
            'statusFilter' => $statusFilter,
            'departments' => $departments,
            'canManage' => Auth::can('employees.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        $orgId = $this->orgId();
        return $this->view('organization.employees.form', [
            'title' => 'Add Employee',
            'employee' => null,
            'departments' => $this->departments($orgId),
            'positions' => $this->positions($orgId),
            'schedules' => $this->schedules($orgId),
            'locations' => $this->locations($orgId),
            'nextEmployeeNumber' => $this->suggestEmployeeNumber($orgId),
        ]);
    }

    public function store(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'employee_number' => 'required|max:50',
            'first_name' => 'required|max:100',
            'middle_name' => 'max:100',
            'last_name' => 'required|max:100',
            'suffix' => 'max:20',
            'email' => 'max:190',
            'contact_number' => 'max:50',
            'address' => 'max:255',
            'date_of_birth' => 'date',
            'emergency_contact_name' => 'max:150',
            'emergency_contact_number' => 'max:50',
            'department_id' => 'required|exists:departments,id,organization_id,' . $orgId,
            'position_id' => 'required|exists:positions,id,organization_id,' . $orgId,
            'location_id' => 'exists:organization_locations,id,organization_id,' . $orgId,
            'employment_type' => 'required|in:full_time,part_time,contract,probationary,casual,project_based,seasonal',
            'start_date' => 'required|date',
            'schedule_id' => 'required|exists:work_schedules,id,organization_id,' . $orgId,
            'salary_type' => 'required|in:monthly,daily,hourly',
            'monthly_rate' => 'numeric|gte:0',
            'daily_rate' => 'numeric|gte:0',
            'hourly_rate' => 'numeric|gte:0',
            'daily_hours' => 'numeric|gte:1',
        ], [
            'employee_number' => 'Employee number', 'first_name' => 'First name', 'last_name' => 'Last name',
            'department_id' => 'Department', 'position_id' => 'Position', 'employment_type' => 'Employment type',
            'start_date' => 'Start date', 'schedule_id' => 'Work schedule', 'salary_type' => 'Salary type',
        ]);

        // Duplicate employee number within organization.
        if (Database::selectOne('SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?', [$orgId, $data['employee_number']]) !== null) {
            throw new BusinessRuleException('Employee number ' . $data['employee_number'] . ' is already used in this organization.');
        }

        $employeeId = Database::transaction(function () use ($orgId, $data) {
            $employeeId = Database::insert('employees', [
                'organization_id' => $orgId,
                'employee_number' => $data['employee_number'],
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?: null,
                'last_name' => $data['last_name'],
                'suffix' => $data['suffix'] ?: null,
                'email' => $data['email'] ?: null,
                'contact_number' => $data['contact_number'] ?: null,
                'address' => $data['address'] ?: null,
                'date_of_birth' => $data['date_of_birth'] ?: null,
                'emergency_contact_name' => $data['emergency_contact_name'] ?: null,
                'emergency_contact_number' => $data['emergency_contact_number'] ?: null,
                'status' => 'active',
                'created_by' => Auth::id(),
                'created_at' => now_utc(),
            ]);

            Database::insert('employment_records', [
                'organization_id' => $orgId,
                'employee_id' => $employeeId,
                'department_id' => $data['department_id'],
                'position_id' => $data['position_id'],
                'location_id' => $data['location_id'] ?: null,
                'employment_type' => $data['employment_type'],
                'employment_status' => 'active',
                'start_date' => $data['start_date'],
                'is_current' => 1,
                'created_by' => Auth::id(),
            ]);

            $this->insertCompensation($orgId, $employeeId, $data);

            Database::insert('employee_schedule_assignments', [
                'organization_id' => $orgId,
                'employee_id' => $employeeId,
                'schedule_id' => $data['schedule_id'],
                'effective_from' => $data['start_date'],
                'is_current' => 1,
                'assigned_by' => Auth::id(),
            ]);

            return $employeeId;
        });

        Audit::crud('create', 'employees', 'employee', $employeeId, [
            'employee_number' => $data['employee_number'], 'name' => $data['first_name'] . ' ' . $data['last_name'],
        ]);
        return $this->withSuccess('Employee ' . $data['first_name'] . ' ' . $data['last_name'] . ' registered.', '/organization/employees/' . $employeeId);
    }

    public function show(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);

        $employment = Database::selectOne(
            'SELECT er.*, d.name AS department_name, p.name AS position_name, l.name AS location_name
             FROM employment_records er
             LEFT JOIN departments d ON d.id = er.department_id
             LEFT JOIN positions p ON p.id = er.position_id
             LEFT JOIN organization_locations l ON l.id = er.location_id
             WHERE er.employee_id = ? AND er.is_current = 1',
            [$id]
        );
        $employmentHistory = Database::select(
            'SELECT er.*, d.name AS department_name, p.name AS position_name
             FROM employment_records er
             LEFT JOIN departments d ON d.id = er.department_id
             LEFT JOIN positions p ON p.id = er.position_id
             WHERE er.employee_id = ? ORDER BY er.start_date DESC',
            [$id]
        );
        $compensation = Database::select(
            'SELECT * FROM compensation_profiles WHERE employee_id = ? ORDER BY effective_from DESC',
            [$id]
        );
        $components = Database::select(
            'SELECT * FROM compensation_components WHERE employee_id = ? AND is_active = 1 ORDER BY component_type, name',
            [$id]
        );
        $schedule = Database::selectOne(
            'SELECT ws.*, esa.effective_from FROM employee_schedule_assignments esa
             JOIN work_schedules ws ON ws.id = esa.schedule_id
             WHERE esa.employee_id = ? AND esa.is_current = 1',
            [$id]
        );
        $scheduleDays = $schedule === null ? [] : Database::select(
            'SELECT * FROM work_schedule_days WHERE schedule_id = ? ORDER BY day_of_week',
            [$schedule['id']]
        );
        $recentAttendance = Database::select(
            'SELECT * FROM daily_attendance WHERE employee_id = ? ORDER BY work_date DESC LIMIT 14',
            [$id]
        );
        $loans = Database::select(
            'SELECT * FROM employee_loans WHERE employee_id = ? ORDER BY created_at DESC LIMIT 10',
            [$id]
        );
        $leaveBalances = Database::select(
            'SELECT lb.*, lt.name AS type_name FROM leave_balances lb
             JOIN leave_types lt ON lt.id = lb.leave_type_id
             WHERE lb.employee_id = ? AND lb.year = ?',
            [$id, (int)gmdate('Y')]
        );
        $linkedUser = $employee['user_id'] !== null
            ? Database::selectOne('SELECT id, email, status FROM users WHERE id = ?', [$employee['user_id']])
            : null;

        return $this->view('organization.employees.show', [
            'title' => $employee['first_name'] . ' ' . $employee['last_name'],
            'employee' => $employee,
            'employment' => $employment,
            'employmentHistory' => $employmentHistory,
            'compensation' => $compensation,
            'components' => $components,
            'schedule' => $schedule,
            'scheduleDays' => $scheduleDays,
            'recentAttendance' => $recentAttendance,
            'loans' => $loans,
            'leaveBalances' => $leaveBalances,
            'linkedUser' => $linkedUser,
            'departments' => $this->departments($orgId),
            'positions' => $this->positions($orgId),
            'locations' => $this->locations($orgId),
            'canManage' => Auth::can('employees.manage'),
            'canInvite' => Auth::can('org.users.manage'),
        ]);
    }

    public function edit(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);
        $employment = Database::selectOne('SELECT * FROM employment_records WHERE employee_id = ? AND is_current = 1', [$id]);
        $assignment = Database::selectOne('SELECT * FROM employee_schedule_assignments WHERE employee_id = ? AND is_current = 1', [$id]);

        return $this->view('organization.employees.form', [
            'title' => 'Edit Employee',
            'employee' => $employee,
            'employment' => $employment,
            'assignment' => $assignment,
            'departments' => $this->departments($orgId),
            'positions' => $this->positions($orgId),
            'schedules' => $this->schedules($orgId),
            'locations' => $this->locations($orgId),
            'nextEmployeeNumber' => null,
        ]);
    }

    public function update(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);

        $data = $this->validate($request, [
            'employee_number' => 'required|max:50',
            'first_name' => 'required|max:100',
            'middle_name' => 'max:100',
            'last_name' => 'required|max:100',
            'suffix' => 'max:20',
            'email' => 'max:190',
            'contact_number' => 'max:50',
            'address' => 'max:255',
            'date_of_birth' => 'date',
            'emergency_contact_name' => 'max:150',
            'emergency_contact_number' => 'max:50',
        ], ['employee_number' => 'Employee number', 'first_name' => 'First name', 'last_name' => 'Last name']);

        $dupe = Database::selectOne(
            'SELECT id FROM employees WHERE organization_id = ? AND employee_number = ? AND id != ?',
            [$orgId, $data['employee_number'], $id]
        );
        if ($dupe !== null) {
            throw new BusinessRuleException('Employee number is already used by another employee in this organization.');
        }

        Database::update('employees', [
            'employee_number' => $data['employee_number'],
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?: null,
            'last_name' => $data['last_name'],
            'suffix' => $data['suffix'] ?: null,
            'email' => $data['email'] ?: null,
            'contact_number' => $data['contact_number'] ?: null,
            'address' => $data['address'] ?: null,
            'date_of_birth' => $data['date_of_birth'] ?: null,
            'emergency_contact_name' => $data['emergency_contact_name'] ?: null,
            'emergency_contact_number' => $data['emergency_contact_number'] ?: null,
        ], 'id = ?', [$id]);

        Audit::crud('update', 'employees', 'employee', $id, $data);
        return $this->withSuccess('Employee profile updated.', '/organization/employees/' . $id);
    }

    public function archive(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);
        if ($employee['status'] !== 'active') {
            throw new BusinessRuleException('Employee is already archived.');
        }
        Database::transaction(function () use ($id) {
            Database::update('employees', ['status' => 'archived'], 'id = ?', [$id]);
            Database::update('employment_records', ['employment_status' => 'ended', 'is_current' => 0, 'end_date' => gmdate('Y-m-d'), 'end_reason' => 'Archived'], 'employee_id = ? AND is_current = 1', [$id]);
            Database::update('employee_schedule_assignments', ['is_current' => 0, 'effective_to' => gmdate('Y-m-d')], 'employee_id = ? AND is_current = 1', [$id]);
            // Revoke portal access.
            Database::run(
                'UPDATE organization_memberships m JOIN users u ON u.id = m.user_id
                 SET m.status = "suspended" WHERE m.employee_id = ?',
                [$id]
            );
            Database::run(
                'UPDATE user_sessions us JOIN organization_memberships m ON m.user_id = us.user_id
                 SET us.revoked_at = ? WHERE m.employee_id = ? AND us.revoked_at IS NULL',
                [now_utc(), $id]
            );
        });
        Audit::record('employee_archived', 'employees', 'employee', $id, ['status' => 'active'], ['status' => 'archived']);
        return $this->withSuccess('Employee archived. Employment history and attendance are preserved.', '/organization/employees');
    }

    public function restore(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);
        Database::update('employees', ['status' => 'active'], 'id = ?', [$id]);
        Database::update('employment_records', ['employment_status' => 'active', 'is_current' => 1, 'end_date' => null, 'end_reason' => null], 'employee_id = ? AND is_current = 0 AND end_reason = "Archived"', [$id]);
        Audit::record('employee_restored', 'employees', 'employee', $id);
        return $this->withSuccess('Employee reactivated.', '/organization/employees/' . $id);
    }

    // ----------------------------------------------------------------------
    // Compensation
    // ----------------------------------------------------------------------

    public function storeCompensation(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchEmployee($orgId, $id);

        $data = $this->validate($request, [
            'salary_type' => 'required|in:monthly,daily,hourly',
            'monthly_rate' => 'numeric|gte:0',
            'daily_rate' => 'numeric|gte:0',
            'hourly_rate' => 'numeric|gte:0',
            'daily_hours' => 'required|numeric|gte:1',
            'effective_from' => 'required|date',
        ], ['salary_type' => 'Salary type', 'effective_from' => 'Effective date']);

        Database::transaction(function () use ($orgId, $id, $data) {
            // Close the current profile at the day before the new effective date.
            Database::run(
                'UPDATE compensation_profiles
                 SET is_current = 0, effective_to = ?
                 WHERE employee_id = ? AND is_current = 1 AND effective_from < ?',
                [gmdate('Y-m-d', strtotime($data['effective_from'] . ' -1 day')), $id, $data['effective_from']]
            );
            Database::run(
                'DELETE FROM compensation_profiles WHERE employee_id = ? AND is_current = 1 AND effective_from >= ?',
                [$id, $data['effective_from']]
            );
            $this->insertCompensation($orgId, $id, $data);
        });

        Audit::record('compensation_updated', 'payroll', 'employee', $id, null, $data);
        return $this->withSuccess('Compensation profile updated. Historical payroll is unaffected.', '/organization/employees/' . $id);
    }

    public function storeComponent(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchEmployee($orgId, $id);

        $data = $this->validate($request, [
            'component_type' => 'required|in:allowance,bonus,recurring_deduction,other_earning',
            'name' => 'required|max:150',
            'amount' => 'required|numeric|gte:0',
            'effective_from' => 'required|date',
            'is_taxable' => 'in:0,1',
        ], ['component_type' => 'Component type', 'name' => 'Name', 'amount' => 'Amount', 'effective_from' => 'Effective date']);

        $id2 = Database::insert('compensation_components', [
            'organization_id' => $orgId,
            'employee_id' => $id,
            'component_type' => $data['component_type'],
            'name' => $data['name'],
            'amount' => $data['amount'],
            'frequency' => 'per_payroll',
            'is_taxable' => (int)($data['is_taxable'] ?? 0) === 1 ? 1 : 0,
            'effective_from' => $data['effective_from'],
            'is_active' => 1,
            'created_by' => Auth::id(),
        ]);
        Audit::crud('create', 'payroll', 'compensation_component', $id2, $data);
        return $this->withSuccess('Compensation component added.', '/organization/employees/' . $id);
    }

    public function updateEmployment(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchEmployee($orgId, $id);

        $data = $this->validate($request, [
            'department_id' => 'required|exists:departments,id,organization_id,' . $orgId,
            'position_id' => 'required|exists:positions,id,organization_id,' . $orgId,
            'location_id' => 'exists:organization_locations,id,organization_id,' . $orgId,
            'employment_type' => 'required|in:full_time,part_time,contract,probationary,casual,project_based,seasonal',
            'start_date' => 'required|date',
        ], ['department_id' => 'Department', 'position_id' => 'Position', 'employment_type' => 'Employment type', 'start_date' => 'Start date']);

        Database::transaction(function () use ($orgId, $id, $data) {
            $current = Database::selectOne('SELECT * FROM employment_records WHERE employee_id = ? AND is_current = 1', [$id]);
            $changed = $current === null
                || (int)$current['department_id'] !== (int)$data['department_id']
                || (int)$current['position_id'] !== (int)$data['position_id'];

            if ($current !== null && !$changed) {
                Database::update('employment_records', [
                    'location_id' => $data['location_id'] ?: null,
                    'employment_type' => $data['employment_type'],
                ], 'id = ?', [$current['id']]);
                return;
            }

            if ($current !== null) {
                // Preserve history: close the old record and open a new one.
                Database::update('employment_records', [
                    'is_current' => 0,
                    'end_date' => gmdate('Y-m-d', strtotime($data['start_date'] . ' -1 day')),
                ], 'id = ?', [$current['id']]);
            }

            Database::insert('employment_records', [
                'organization_id' => $orgId,
                'employee_id' => $id,
                'department_id' => $data['department_id'],
                'position_id' => $data['position_id'],
                'location_id' => $data['location_id'] ?: null,
                'employment_type' => $data['employment_type'],
                'employment_status' => 'active',
                'start_date' => $data['start_date'],
                'is_current' => 1,
                'created_by' => Auth::id(),
            ]);
        });

        Audit::record('employment_updated', 'employees', 'employee', $id, null, $data);
        return $this->withSuccess('Employment record updated with history preserved.', '/organization/employees/' . $id);
    }

    // ----------------------------------------------------------------------
    // Portal account invitation
    // ----------------------------------------------------------------------

    public function invite(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);

        $data = $this->validate($request, [
            'email' => 'required|email|max:190',
            'password' => 'required|min:8|max:200',
            'portal' => 'required|in:employee',
        ], ['email' => 'Email', 'password' => 'Password']);

        $email = strtolower($data['email']);
        $existingUser = Database::selectOne('SELECT * FROM users WHERE email = ?', [$email]);

        Database::transaction(function () use ($orgId, $id, $employee, $email, $data, $existingUser) {
            if ($existingUser !== null) {
                // Link the existing account (only if it has no membership in this org).
                $already = Database::selectOne(
                    'SELECT id FROM organization_memberships WHERE organization_id = ? AND user_id = ?',
                    [$orgId, $existingUser['id']]
                );
                if ($already !== null) {
                    throw new BusinessRuleException('This user already has a membership in your organization.');
                }
                $userId = (int)$existingUser['id'];
            } else {
                $userId = Database::insert('users', [
                    'email' => $email,
                    'password_hash' => password_hash($data['password'], PASSWORD_ARGON2ID),
                    'name' => trim($employee['first_name'] . ' ' . $employee['last_name']),
                    'status' => 'active',
                    'must_change_password' => 1,
                    'created_at' => now_utc(),
                ]);
            }

            if ($employee['user_id'] !== null) {
                throw new BusinessRuleException('This employee already has a linked portal account.');
            }

            Database::update('employees', ['user_id' => $userId], 'id = ?', [$id]);
            $membershipId = Database::insert('organization_memberships', [
                'organization_id' => $orgId,
                'user_id' => $userId,
                'employee_id' => $id,
                'status' => 'active',
                'joined_at' => now_utc(),
            ]);
            Database::insert('membership_roles', [
                'membership_id' => $membershipId,
                'role_id' => (int)Database::scalar('SELECT id FROM roles WHERE slug = "employee"'),
            ]);

            if ($existingUser === null) {
                \App\Services\Mailer::queue($email, 'Your TIMEPULSE employee account', \App\Core\View::email('employee_invite', [
                    'name' => $employee['first_name'],
                    'orgName' => TenantContext::organization()['name'] ?? 'your organization',
                    'email' => $email,
                    'password' => $data['password'],
                    'loginUrl' => $this->loginUrl(),
                ]));
            }
            NotificationService::send($userId, 'account_activated', 'Employee portal access granted', 'Your employee account for ' . (TenantContext::organization()['name'] ?? 'the organization') . ' is ready.', '/employee', $orgId);
        });

        Audit::record('employee_account_invited', 'organization', 'employee', $id, null, ['email' => $email]);
        return $this->withSuccess('Employee portal account created for ' . $email . '. They will be asked to change the password at first sign-in.', '/organization/employees/' . $id);
    }

    // ----------------------------------------------------------------------

    private function fetchEmployee(int $orgId, int $id): array
    {
        $employee = Database::selectOne('SELECT * FROM employees WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($employee === null) {
            throw new NotFoundException('Employee not found.');
        }
        return $employee;
    }

    private function insertCompensation(int $orgId, int $employeeId, array $data): void
    {
        Database::insert('compensation_profiles', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'salary_type' => $data['salary_type'],
            'monthly_rate' => $data['monthly_rate'] ?? 0,
            'daily_rate' => $data['daily_rate'] ?? 0,
            'hourly_rate' => $data['hourly_rate'] ?? 0,
            'daily_hours' => $data['daily_hours'] ?? 8,
            'effective_from' => $data['effective_from'] ?? gmdate('Y-m-d'),
            'is_current' => 1,
            'created_by' => Auth::id(),
        ]);
    }

    private function departments(int $orgId): array
    {
        return Database::select('SELECT id, name FROM departments WHERE organization_id = ? AND deleted_at IS NULL AND status = "active" ORDER BY name', [$orgId]);
    }

    private function positions(int $orgId): array
    {
        return Database::select('SELECT id, name FROM positions WHERE organization_id = ? AND deleted_at IS NULL AND status = "active" ORDER BY name', [$orgId]);
    }

    private function schedules(int $orgId): array
    {
        return Database::select('SELECT id, name FROM work_schedules WHERE organization_id = ? AND status = "active" ORDER BY name', [$orgId]);
    }

    private function locations(int $orgId): array
    {
        return Database::select('SELECT id, name FROM organization_locations WHERE organization_id = ? AND is_active = 1 ORDER BY name', [$orgId]);
    }

    private function suggestEmployeeNumber(int $orgId): string
    {
        $count = (int)Database::scalar('SELECT COUNT(*) FROM employees WHERE organization_id = ?', [$orgId]);
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', TenantContext::organization()['name'] ?? 'ORG') ?? 'ORG', 0, 3));
        $n = $count + 1;
        do {
            $candidate = sprintf('%s-%04d', $prefix, $n);
            $exists = Database::selectOne('SELECT id FROM employees WHERE organization_id = ? AND employee_number = ?', [$orgId, $candidate]);
            $n++;
        } while ($exists !== null && $n < $count + 500);
        return $candidate;
    }

    private function loginUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . base_url() . '/login';
    }
}
