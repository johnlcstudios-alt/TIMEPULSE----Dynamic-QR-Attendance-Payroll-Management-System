<?php

declare(strict_types=1);

namespace App\Modules\Leaves\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Services\Attendance\DailyAttendanceProcessor;
use App\Services\NotificationService;

/**
 * Leave management (organization portal): types, requests, approvals, balances.
 */
final class LeaveController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $status = (string)$request->input('status', 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'cancelled', 'withdrawn'], true)) {
            $status = 'pending';
        }

        // Department supervisors see only their departments' requests.
        $supervisedIds = $this->supervisedEmployeeIds();
        $where = ['lr.organization_id = ?', 'lr.status = ?'];
        $params = [$orgId, $status];
        if ($supervisedIds !== null) {
            if ($supervisedIds === []) {
                $where[] = '1=0';
            } else {
                $where[] = 'lr.employee_id IN (' . implode(',', array_map('intval', $supervisedIds)) . ')';
            }
        }

        $requests = Database::select(
            'SELECT lr.*, e.first_name, e.last_name, e.employee_number, lt.name AS type_name, lt.is_paid,
                    decider.name AS decided_by_name
             FROM leave_requests lr
             JOIN employees e ON e.id = lr.employee_id
             JOIN leave_types lt ON lt.id = lr.leave_type_id
             LEFT JOIN users decider ON decider.id = lr.decided_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY lr.created_at DESC LIMIT 200',
            $params
        );
        $counts = [];
        foreach (['pending', 'approved', 'rejected', 'cancelled'] as $s) {
            $counts[$s] = (int)Database::scalar('SELECT COUNT(*) FROM leave_requests WHERE organization_id = ? AND status = ?', [$orgId, $s]);
        }
        return $this->view('organization.leave.index', [
            'title' => 'Leave Management',
            'requests' => $requests,
            'status' => $status,
            'counts' => $counts,
            'canApprove' => Auth::can('leave.approve'),
            'canReview' => Auth::can('leave.review'),
        ]);
    }

    public function types(Request $request): Response
    {
        $orgId = $this->orgId();
        $types = Database::select(
            'SELECT * FROM leave_types WHERE organization_id = ? ORDER BY status = "active" DESC, name',
            [$orgId]
        );
        return $this->view('organization.leave.types', [
            'title' => 'Leave Types',
            'types' => $types,
            'canManage' => Auth::can('leave.manage'),
        ]);
    }

    public function storeType(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'code' => 'required|max:50|regex:/^[A-Z0-9_]+$/',
            'is_paid' => 'in:0,1',
            'annual_entitlement_days' => 'required|numeric|gte:0',
            'requires_attachment' => 'in:0,1',
        ], ['name' => 'Name', 'code' => 'Code', 'annual_entitlement_days' => 'Annual entitlement']);

        if (Database::selectOne('SELECT id FROM leave_types WHERE organization_id = ? AND code = ?', [$orgId, $data['code']]) !== null) {
            throw new BusinessRuleException('A leave type with this code already exists.');
        }
        $id = Database::insert('leave_types', [
            'organization_id' => $orgId,
            'name' => $data['name'],
            'code' => $data['code'],
            'is_paid' => (int)($data['is_paid'] ?? 0) === 1 ? 1 : 0,
            'annual_entitlement_days' => $data['annual_entitlement_days'],
            'accrual_method' => 'annual_grant',
            'requires_attachment' => (int)($data['requires_attachment'] ?? 0) === 1 ? 1 : 0,
        ]);
        Audit::crud('create', 'leave', 'leave_type', $id, $data);
        return $this->withSuccess('Leave type created.', '/organization/leave/types');
    }

    public function updateType(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $type = Database::selectOne('SELECT * FROM leave_types WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($type === null) {
            throw new NotFoundException('Leave type not found.');
        }
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'is_paid' => 'in:0,1',
            'annual_entitlement_days' => 'required|numeric|gte:0',
            'status' => 'in:active,archived',
        ], ['name' => 'Name', 'annual_entitlement_days' => 'Annual entitlement']);
        Database::update('leave_types', [
            'name' => $data['name'],
            'is_paid' => (int)($data['is_paid'] ?? 0) === 1 ? 1 : 0,
            'annual_entitlement_days' => $data['annual_entitlement_days'],
            'status' => $data['status'] ?? 'active',
        ], 'id = ?', [$id]);
        Audit::crud('update', 'leave', 'leave_type', $id, $data);
        return $this->withSuccess('Leave type updated.', '/organization/leave/types');
    }

    public function approve(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $leave = $this->fetchLeave($orgId, $id);
        if ($leave['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending leave requests can be approved.');
        }
        $notes = trim((string)$request->input('notes', ''));

        Database::transaction(function () use ($orgId, $leave, $id, $notes) {
            Database::update('leave_requests', [
                'status' => 'approved',
                'decided_by' => Auth::id(),
                'decided_at' => now_utc(),
                'decision_notes' => $notes ?: null,
                'deducted_balance' => 1,
            ], 'id = ?', [$id]);
            Database::insert('leave_approvals', [
                'leave_request_id' => $id,
                'actor_id' => Auth::id(),
                'action' => 'approved',
                'notes' => $notes ?: null,
            ]);
            // Balance: move pending → used.
            Database::run(
                'UPDATE leave_balances SET pending_days = GREATEST(0, pending_days - ?), used_days = used_days + ?
                 WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                [$leave['days'], $leave['days'], $leave['employee_id'], $leave['leave_type_id'], (int)gmdate('Y')]
            );
        });

        // Recompute attendance for the affected range.
        $this->recomputeRange($orgId, (int)$leave['employee_id'], $leave['start_date'], $leave['end_date']);

        NotificationService::send((int)(Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$leave['employee_id']]) ?? 0), 'leave_approved', 'Leave request approved', 'Your ' . \App\Helpers\fmt_date($leave['start_date']) . ' – ' . \App\Helpers\fmt_date($leave['end_date']) . ' leave was approved.', '/employee/leave', $orgId);
        Audit::record('leave_approved', 'leave', 'leave_request', $id, null, ['notes' => $notes]);
        return $this->withSuccess('Leave request approved.', '/organization/leave');
    }

    public function reject(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $leave = $this->fetchLeave($orgId, $id);
        if ($leave['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending leave requests can be rejected.');
        }
        $notes = trim((string)$request->input('notes', ''));
        Database::transaction(function () use ($leave, $id, $notes) {
            Database::update('leave_requests', [
                'status' => 'rejected',
                'decided_by' => Auth::id(),
                'decided_at' => now_utc(),
                'decision_notes' => $notes ?: null,
            ], 'id = ?', [$id]);
            Database::insert('leave_approvals', ['leave_request_id' => $id, 'actor_id' => Auth::id(), 'action' => 'rejected', 'notes' => $notes ?: null]);
            Database::run(
                'UPDATE leave_balances SET pending_days = GREATEST(0, pending_days - ?) WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                [$leave['days'], $leave['employee_id'], $leave['leave_type_id'], (int)gmdate('Y')]
            );
        });
        NotificationService::send((int)(Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$leave['employee_id']]) ?? 0), 'leave_rejected', 'Leave request rejected', 'Your leave request for ' . \App\Helpers\fmt_date($leave['start_date']) . ' was rejected.' . ($notes !== '' ? ' Note: ' . $notes : ''), '/employee/leave', $orgId);
        Audit::record('leave_rejected', 'leave', 'leave_request', $id, null, ['notes' => $notes]);
        return $this->withSuccess('Leave request rejected.', '/organization/leave');
    }

    public function cancel(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $leave = $this->fetchLeave($orgId, $id);
        if (!in_array($leave['status'], ['pending', 'approved'], true)) {
            throw new BusinessRuleException('Only pending or approved leave can be cancelled.');
        }
        Database::transaction(function () use ($leave, $id) {
            Database::update('leave_requests', ['status' => 'cancelled', 'decided_by' => Auth::id(), 'decided_at' => now_utc()], 'id = ?', [$id]);
            Database::insert('leave_approvals', ['leave_request_id' => $id, 'actor_id' => Auth::id(), 'action' => 'cancelled']);
            if ((int)$leave['deducted_balance'] === 1) {
                Database::run(
                    'UPDATE leave_balances SET used_days = GREATEST(0, used_days - ?) WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [$leave['days'], $leave['employee_id'], $leave['leave_type_id'], (int)gmdate('Y')]
                );
            } else {
                Database::run(
                    'UPDATE leave_balances SET pending_days = GREATEST(0, pending_days - ?) WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [$leave['days'], $leave['employee_id'], $leave['leave_type_id'], (int)gmdate('Y')]
                );
            }
        });
        $this->recomputeRange($orgId, (int)$leave['employee_id'], $leave['start_date'], $leave['end_date']);
        Audit::record('leave_cancelled', 'leave', 'leave_request', $id);
        return $this->withSuccess('Leave request cancelled.', '/organization/leave');
    }

    public function adjustBalance(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'employee_id' => 'required|exists:employees,id,organization_id,' . $orgId,
            'leave_type_id' => 'required|exists:leave_types,id,organization_id,' . $orgId,
            'year' => 'required|integer|gte:2000',
            'adjustment_days' => 'required|numeric',
            'reason' => 'required|max:255',
        ], ['employee_id' => 'Employee', 'leave_type_id' => 'Leave type', 'year' => 'Year', 'adjustment_days' => 'Adjustment', 'reason' => 'Reason']);

        Database::transaction(function () use ($orgId, $data) {
            $balance = Database::selectOne(
                'SELECT id FROM leave_balances WHERE organization_id = ? AND employee_id = ? AND leave_type_id = ? AND year = ?',
                [$orgId, $data['employee_id'], $data['leave_type_id'], $data['year']]
            );
            if ($balance === null) {
                Database::insert('leave_balances', [
                    'organization_id' => $orgId,
                    'employee_id' => $data['employee_id'],
                    'leave_type_id' => $data['leave_type_id'],
                    'year' => $data['year'],
                    'entitled_days' => 0,
                    'adjusted_days' => $data['adjustment_days'],
                ]);
            } else {
                Database::run('UPDATE leave_balances SET adjusted_days = adjusted_days + ? WHERE id = ?', [$data['adjustment_days'], $balance['id']]);
            }
        });
        Audit::record('leave_balance_adjusted', 'leave', 'leave_balance', null, null, $data);
        return $this->withSuccess('Leave balance adjusted.', '/organization/leave/types');
    }

    public function calendar(Request $request): Response
    {
        $orgId = $this->orgId();
        $month = (string)$request->input('month', gmdate('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = gmdate('Y-m');
        }
        $leaves = Database::select(
            "SELECT lr.*, e.first_name, e.last_name, e.employee_number, lt.name AS type_name, lt.is_paid
             FROM leave_requests lr
             JOIN employees e ON e.id = lr.employee_id
             JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE lr.organization_id = ? AND lr.status = 'approved'
               AND lr.start_date <= ? AND lr.end_date >= ?
             ORDER BY lr.start_date",
            [$orgId, $month . '-31', $month . '-01']
        );
        return $this->view('organization.leave.calendar', [
            'title' => 'Leave Calendar',
            'leaves' => $leaves,
            'month' => $month,
        ]);
    }

    // ------------------------------------------------------------------

    private function fetchLeave(int $orgId, int $id): array
    {
        $leave = Database::selectOne('SELECT * FROM leave_requests WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($leave === null) {
            throw new NotFoundException('Leave request not found.');
        }
        return $leave;
    }

    private function supervisedEmployeeIds(): ?array
    {
        if (Auth::can('leave.approve')) {
            return null;
        }
        $employee = Auth::employee();
        if ($employee === null) {
            return [];
        }
        return array_map('intval', array_column(Database::select(
            'SELECT employee_id FROM employment_records WHERE supervisor_employee_id = ? AND is_current = 1',
            [$employee['id']]
        ), 'employee_id'));
    }

    private function recomputeRange(int $orgId, int $employeeId, string $start, string $end): void
    {
        $processor = new DailyAttendanceProcessor();
        $cursor = strtotime($start);
        $endTs = strtotime($end);
        $guard = 0;
        while ($cursor <= $endTs && $guard++ < 400) {
            $processor->recompute($orgId, $employeeId, gmdate('Y-m-d', $cursor), 'leave_change');
            $cursor += 86400;
        }
    }
}
