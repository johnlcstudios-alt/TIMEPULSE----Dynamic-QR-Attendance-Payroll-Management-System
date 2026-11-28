<?php

declare(strict_types=1);

namespace App\Modules\EmployeePortal\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;
use App\Services\DynamicQR\QrCredentialService;

/**
 * Employee self-service portal.
 * Strictly scoped to the signed-in employee's own records.
 */
final class EmployeePortalController extends Controller
{
    public function __construct(private readonly QrCredentialService $qr = new QrCredentialService())
    {
    }

    // ------------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------------

    public function dashboard(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $orgId = $this->orgId();
        $tz = TenantContext::timezone();
        $today = \App\Helpers\org_today($tz);

        $todayRow = Database::selectOne(
            'SELECT * FROM daily_attendance WHERE employee_id = ? AND work_date = ?',
            [$employee['id'], $today]
        );
        $todayEvents = Database::select(
            'SELECT * FROM attendance_events WHERE employee_id = ? AND work_date = ? ORDER BY event_at_utc',
            [$employee['id'], $today]
        );

        $todaySchedule = (new \App\Services\Attendance\ScheduleResolver())->resolve($orgId, (int)$employee['id'], $today);

        $monthMinutes = (int)Database::scalar(
            "SELECT COALESCE(SUM(worked_minutes),0) FROM daily_attendance
             WHERE employee_id = ? AND work_date LIKE ?",
            [$employee['id'], substr($today, 0, 7) . '-%']
        );
        $recent = Database::select(
            'SELECT * FROM daily_attendance WHERE employee_id = ? ORDER BY work_date DESC LIMIT 10',
            [$employee['id']]
        );
        $balances = Database::select(
            'SELECT lb.*, lt.name AS type_name FROM leave_balances lb
             JOIN leave_types lt ON lt.id = lb.leave_type_id
             WHERE lb.employee_id = ? AND lb.year = ?',
            [$employee['id'], (int)gmdate('Y')]
        );
        $latestPayslip = Database::selectOne(
            'SELECT ps.*, pp.name AS period_name, pi.gross_pay, pi.net_pay, pp.pay_date
             FROM payslips ps
             JOIN payroll_items pi ON pi.id = ps.payroll_item_id
             JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.employee_id = ? AND ps.published_at IS NOT NULL
             ORDER BY ps.published_at DESC LIMIT 1',
            [$employee['id']]
        );
        $pendingRequests = [
            'leave' => (int)Database::scalar("SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND status = 'pending'", [$employee['id']]),
            'corrections' => (int)Database::scalar("SELECT COUNT(*) FROM attendance_adjustments WHERE employee_id = ? AND status = 'pending'", [$employee['id']]),
        ];

        return $this->view('employee.dashboard', [
            'title' => 'My Dashboard',
            'employee' => $employee,
            'today' => $today,
            'todayRow' => $todayRow,
            'todayEvents' => $todayEvents,
            'todaySchedule' => $todaySchedule,
            'monthMinutes' => $monthMinutes,
            'recent' => $recent,
            'balances' => $balances,
            'latestPayslip' => $latestPayslip,
            'pendingRequests' => $pendingRequests,
        ]);
    }

    // ------------------------------------------------------------------
    // Dynamic QR
    // ------------------------------------------------------------------

    public function qrPage(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $settings = $this->qr->settingsFor($this->orgId());
        $today = \App\Helpers\org_today(TenantContext::timezone());
        $todayRow = Database::selectOne(
            'SELECT * FROM daily_attendance WHERE employee_id = ? AND work_date = ?',
            [$employee['id'], $today]
        );
        $todayEvents = Database::select(
            'SELECT * FROM attendance_events WHERE employee_id = ? AND work_date = ? ORDER BY event_at_utc',
            [$employee['id'], $today]
        );
        $schedule = (new \App\Services\Attendance\ScheduleResolver())->resolve($this->orgId(), (int)$employee['id'], $today);
        $org = TenantContext::organization();

        return $this->view('employee.qr', [
            'title' => 'My Attendance QR',
            'employee' => $employee,
            'ttl' => $settings['ttl'],
            'refresh' => $settings['refresh'],
            'todayRow' => $todayRow,
            'todayEvents' => $todayEvents,
            'schedule' => $schedule,
            'org' => $org,
        ]);
    }

    /**
     * Issues a fresh QR credential (JSON API for the auto-refresh loop).
     */
    public function issueQrToken(Request $request): Response
    {
        $employee = $this->requireEmployee();
        try {
            $result = $this->qr->issue($this->orgId(), (int)$employee['id'], $request->ip());
        } catch (BusinessRuleException $e) {
            return $this->apiError($e->getMessage(), null, 429);
        }
        return $this->apiSuccess('QR credential issued.', [
            'token' => $result['token'],
            'svg' => $result['svg'],
            'expires_at_utc' => $result['expires_at_utc'],
            'expires_in' => $result['expires_in'],
            'refresh_after' => $result['refresh_after'],
            'server_time_utc' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    // ------------------------------------------------------------------
    // Attendance / schedule
    // ------------------------------------------------------------------

    public function attendance(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $tz = TenantContext::timezone();
        $month = (string)$request->input('month', substr(\App\Helpers\org_today($tz), 0, 7));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = substr(\App\Helpers\org_today($tz), 0, 7);
        }
        $rows = Database::select(
            'SELECT * FROM daily_attendance WHERE employee_id = ? AND work_date LIKE ? ORDER BY work_date',
            [$employee['id'], $month . '-%']
        );
        $events = Database::select(
            'SELECT * FROM attendance_events WHERE employee_id = ? AND work_date LIKE ? ORDER BY work_date DESC, event_at_utc DESC LIMIT 120',
            [$employee['id'], $month . '-%']
        );
        return $this->view('employee.attendance', [
            'title' => 'My Attendance',
            'rows' => $rows,
            'events' => $events,
            'month' => $month,
        ]);
    }

    public function schedule(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $orgId = $this->orgId();
        $tz = TenantContext::timezone();
        $assignment = Database::selectOne(
            'SELECT ws.*, esa.effective_from AS assigned_from
             FROM employee_schedule_assignments esa
             JOIN work_schedules ws ON ws.id = esa.schedule_id
             WHERE esa.employee_id = ? AND esa.is_current = 1',
            [$employee['id']]
        );
        $days = $assignment === null ? [] : Database::select(
            'SELECT * FROM work_schedule_days WHERE schedule_id = ? ORDER BY day_of_week',
            [$assignment['id']]
        );

        // Two-week forward view.
        $today = \App\Helpers\org_today($tz);
        $upcoming = [];
        $resolver = new \App\Services\Attendance\ScheduleResolver();
        for ($i = 0; $i < 14; $i++) {
            $date = gmdate('Y-m-d', strtotime($today . ' +' . $i . ' day'));
            $ctx = $resolver->resolve($orgId, (int)$employee['id'], $date);
            $upcoming[] = ['date' => $date, 'ctx' => $ctx];
        }

        $holidays = Database::select(
            'SELECT * FROM holidays WHERE organization_id = ? AND holiday_date >= ? ORDER BY holiday_date LIMIT 10',
            [$orgId, $today]
        );

        return $this->view('employee.schedule', [
            'title' => 'My Schedule',
            'assignment' => $assignment,
            'days' => $days,
            'upcoming' => $upcoming,
            'holidays' => $holidays,
        ]);
    }

    public function timesheets(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $entries = Database::select(
            'SELECT te.*, tp.name AS period_name, tp.start_date, tp.end_date, tp.status AS period_status
             FROM timesheet_entries te
             JOIN timesheet_periods tp ON tp.id = te.period_id
             WHERE te.employee_id = ?
             ORDER BY tp.start_date DESC LIMIT 24',
            [$employee['id']]
        );
        return $this->view('employee.timesheets', ['title' => 'My Timesheets', 'entries' => $entries]);
    }

    // ------------------------------------------------------------------
    // Leave
    // ------------------------------------------------------------------

    public function leave(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $balances = Database::select(
            'SELECT lb.*, lt.name AS type_name, lt.is_paid FROM leave_balances lb
             JOIN leave_types lt ON lt.id = lb.leave_type_id
             WHERE lb.employee_id = ? AND lb.year = ?',
            [$employee['id'], (int)gmdate('Y')]
        );
        $requests = Database::select(
            'SELECT lr.*, lt.name AS type_name FROM leave_requests lr
             JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE lr.employee_id = ? ORDER BY lr.created_at DESC LIMIT 30',
            [$employee['id']]
        );
        $leaveTypes = Database::select(
            'SELECT * FROM leave_types WHERE organization_id = ? AND status = "active"',
            [$this->orgId()]
        );
        return $this->view('employee.leave', [
            'title' => 'My Leave',
            'balances' => $balances,
            'requests' => $requests,
            'leaveTypes' => $leaveTypes,
        ]);
    }

    public function submitLeave(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'leave_type_id' => 'required|exists:leave_types,id,organization_id,' . $orgId,
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'reason' => 'max:500',
        ], ['leave_type_id' => 'Leave type', 'start_date' => 'Start date', 'end_date' => 'End date']);

        if ($data['end_date'] < $data['start_date']) {
            throw new BusinessRuleException('End date cannot be before the start date.');
        }
        if ($data['start_date'] < gmdate('Y-m-d')) {
            throw new BusinessRuleException('Leave requests cannot be filed for past dates.');
        }

        $type = Database::selectOne('SELECT * FROM leave_types WHERE id = ?', [$data['leave_type_id']]);
        $days = $this->countWorkingDays($orgId, (int)$employee['id'], $data['start_date'], $data['end_date']);
        if ($days <= 0) {
            throw new BusinessRuleException('The selected range contains no working days.');
        }
        if ($type['max_consecutive_days'] !== null && $days > (int)$type['max_consecutive_days']) {
            throw new BusinessRuleException('This leave type allows at most ' . $type['max_consecutive_days'] . ' consecutive days.');
        }

        // Balance check for paid types.
        if ((int)$type['is_paid'] === 1) {
            $balance = Database::selectOne(
                'SELECT * FROM leave_balances WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                [$employee['id'], $data['leave_type_id'], (int)gmdate('Y')]
            );
            $available = $balance === null ? 0
                : (float)$balance['entitled_days'] + (float)$balance['carried_over'] + (float)$balance['granted_days'] + (float)$balance['adjusted_days']
                - (float)$balance['used_days'] - (float)$balance['pending_days'];
            if ($days > $available) {
                throw new BusinessRuleException('Insufficient balance: you have ' . number_format($available, 1) . ' day(s) of ' . $type['name'] . ' available but requested ' . number_format($days, 1) . '.');
            }
        }

        $requestId = Database::transaction(function () use ($orgId, $employee, $type, $data, $days) {
            $requestId = Database::insert('leave_requests', [
                'organization_id' => $orgId,
                'employee_id' => $employee['id'],
                'leave_type_id' => $data['leave_type_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'days' => $days,
                'reason' => $data['reason'] ?: null,
                'is_paid' => (int)$type['is_paid'] === 1 ? 1 : 0,
                'status' => 'pending',
                'submitted_by' => Auth::id(),
                'created_at' => now_utc(),
            ]);
            Database::insert('leave_approvals', [
                'leave_request_id' => $requestId,
                'actor_id' => Auth::id(),
                'action' => 'submitted',
                'notes' => 'Submitted by employee',
            ]);
            Database::run(
                'UPDATE leave_balances SET pending_days = pending_days + ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                [$days, $employee['id'], $data['leave_type_id'], (int)gmdate('Y')]
            );
            return $requestId;
        });

        // Notify approvers (org owner / HR).
        $approverIds = array_map('intval', array_column(Database::select(
            'SELECT DISTINCT m.user_id FROM organization_memberships m
             JOIN membership_roles mr ON mr.membership_id = m.id
             JOIN roles r ON r.id = mr.role_id
             WHERE m.organization_id = ? AND m.status = "active" AND r.slug IN ("org_owner","hr_admin")',
            [$orgId]
        ), 'user_id'));
        \App\Services\NotificationService::sendToUsers(
            $approverIds,
            'leave_submitted',
            'New leave request',
            $employee['first_name'] . ' ' . $employee['last_name'] . ' requested ' . $type['name'] . ' (' . number_format($days, 1) . ' days).',
            '/organization/leave',
            $orgId
        );

        Audit::record('leave_submitted', 'leave', 'leave_request', $requestId, null, $data);
        return $this->withSuccess('Leave request submitted for approval.', '/employee/leave');
    }

    public function cancelLeave(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $id = (int)$request->route['id'];
        $leave = Database::selectOne(
            'SELECT * FROM leave_requests WHERE id = ? AND employee_id = ? AND organization_id = ?',
            [$id, $employee['id'], $this->orgId()]
        );
        if ($leave === null) {
            throw new NotFoundException('Leave request not found.');
        }
        if (!in_array($leave['status'], ['pending', 'approved'], true)) {
            throw new BusinessRuleException('Only pending or approved leave can be cancelled.');
        }
        if ($leave['status'] === 'approved' && $leave['start_date'] < gmdate('Y-m-d')) {
            throw new BusinessRuleException('Approved leave that has already started cannot be cancelled. Please contact HR.');
        }

        Database::transaction(function () use ($leave, $id) {
            Database::update('leave_requests', ['status' => 'cancelled', 'decided_by' => Auth::id(), 'decided_at' => now_utc(), 'decision_notes' => 'Cancelled by employee'], 'id = ?', [$id]);
            Database::insert('leave_approvals', ['leave_request_id' => $id, 'actor_id' => Auth::id(), 'action' => 'cancelled', 'notes' => 'Cancelled by employee']);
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

        // Recompute affected attendance days.
        $this->recomputeRange((int)$leave['employee_id'], $leave['start_date'], $leave['end_date']);

        Audit::record('leave_cancelled', 'leave', 'leave_request', $id);
        return $this->withSuccess('Leave request cancelled.', '/employee/leave');
    }

    // ------------------------------------------------------------------
    // Attendance corrections
    // ------------------------------------------------------------------

    public function corrections(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $requests = Database::select(
            'SELECT aa.*, ae.event_type AS orig_event_type, ae.event_at_local AS orig_time
             FROM attendance_adjustments aa
             LEFT JOIN attendance_events ae ON ae.id = aa.attendance_event_id
             WHERE aa.employee_id = ?
             ORDER BY aa.created_at DESC LIMIT 30',
            [$employee['id']]
        );
        $recentDays = Database::select(
            'SELECT work_date FROM daily_attendance WHERE employee_id = ? ORDER BY work_date DESC LIMIT 14',
            [$employee['id']]
        );
        return $this->view('employee.corrections', [
            'title' => 'Attendance Corrections',
            'requests' => $requests,
            'recentDays' => $recentDays,
        ]);
    }

    public function submitCorrection(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'work_date' => 'required|date',
            'request_type' => 'required|in:missing_time_out,wrong_time,add_event,void_event,overtime,other',
            'reason' => 'required|max:500',
            'proposed_time' => 'max:30',
            'proposed_event_type' => 'in:TIME_IN,BREAK_OUT,BREAK_IN,TIME_OUT',
        ], ['work_date' => 'Work date', 'request_type' => 'Correction type', 'reason' => 'Reason']);

        if ($data['work_date'] > \App\Helpers\org_today(TenantContext::timezone())) {
            throw new BusinessRuleException('Corrections cannot target future dates.');
        }

        $proposedTime = null;
        if (!empty($data['proposed_time'])) {
            $proposedTime = \App\Helpers\parse_datetime($data['work_date'] . ' ' . $data['proposed_time']);
            if ($proposedTime === null) {
                throw new BusinessRuleException('Proposed time is invalid.');
            }
        }

        $id = Database::insert('attendance_adjustments', [
            'organization_id' => $orgId,
            'employee_id' => $employee['id'],
            'work_date' => $data['work_date'],
            'request_type' => $data['request_type'],
            'reason' => $data['reason'],
            'proposed_time' => $proposedTime,
            'proposed_event_type' => $data['proposed_event_type'] ?: null,
            'status' => 'pending',
            'requested_by' => Auth::id(),
            'requested_by_role' => 'employee',
            'created_at' => now_utc(),
        ]);

        $approverIds = array_map('intval', array_column(Database::select(
            'SELECT DISTINCT m.user_id FROM organization_memberships m
             JOIN membership_roles mr ON mr.membership_id = m.id
             JOIN roles r ON r.id = mr.role_id
             WHERE m.organization_id = ? AND m.status = "active" AND r.slug IN ("org_owner","hr_admin")',
            [$orgId]
        ), 'user_id'));
        \App\Services\NotificationService::sendToUsers(
            $approverIds,
            'correction_submitted',
            'Attendance correction request',
            $employee['first_name'] . ' ' . $employee['last_name'] . ' requested a correction for ' . \App\Helpers\fmt_date($data['work_date']) . '.',
            '/organization/attendance/corrections',
            $orgId
        );

        Audit::record('correction_submitted', 'attendance', 'attendance_adjustment', $id, null, $data);
        return $this->withSuccess('Correction request submitted for review.', '/employee/corrections');
    }

    // ------------------------------------------------------------------
    // Payroll / payslips
    // ------------------------------------------------------------------

    public function payroll(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $items = Database::select(
            'SELECT pi.*, pp.name AS period_name, pp.start_date, pp.end_date, pp.pay_date, pp.status AS period_status,
                    pb.status AS batch_status
             FROM payroll_items pi
             JOIN payroll_periods pp ON pp.id = pi.period_id
             JOIN payroll_batches pb ON pb.id = pi.batch_id
             WHERE pi.employee_id = ?
             ORDER BY pp.start_date DESC LIMIT 24',
            [$employee['id']]
        );
        return $this->view('employee.payroll', ['title' => 'My Payroll', 'items' => $items]);
    }

    public function payslips(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $payslips = Database::select(
            'SELECT ps.*, pp.name AS period_name, pp.pay_date, pi.gross_pay, pi.net_pay, pi.total_deductions
             FROM payslips ps
             JOIN payroll_items pi ON pi.id = ps.payroll_item_id
             JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.employee_id = ? AND ps.published_at IS NOT NULL
             ORDER BY ps.published_at DESC',
            [$employee['id']]
        );
        return $this->view('employee.payslips', ['title' => 'My Payslips', 'payslips' => $payslips]);
    }

    public function downloadPayslip(Request $request): Response
    {
        $employee = $this->requireEmployee();
        $id = (int)$request->route['id'];
        $row = Database::selectOne(
            'SELECT ps.*, pi.employee_id FROM payslips ps
             JOIN payroll_items pi ON pi.id = ps.payroll_item_id
             WHERE ps.id = ? AND ps.published_at IS NOT NULL',
            [$id]
        );
        if ($row === null || (int)$row['employee_id'] !== (int)$employee['id']) {
            throw new NotFoundException('Payslip not found.');
        }
        $path = BASE_PATH . '/' . ltrim((string)$row['file_path'], '/');
        if ($row['file_path'] === null || !is_file($path)) {
            throw new NotFoundException('The payslip file is not available. Please contact HR.');
        }
        Database::run('UPDATE payslips SET downloaded_count = downloaded_count + 1 WHERE id = ?', [$id]);
        Audit::record('payslip_downloaded', 'payroll', 'payslip', $id, null, null, $this->orgId());
        $content = file_get_contents($path);
        return Response::download($content, basename($row['file_path']), 'application/pdf');
    }

    public function announcements(Request $request): Response
    {
        $orgId = $this->orgId();
        $announcements = Database::select(
            'SELECT a.*, u.name AS author_name FROM announcements a
             LEFT JOIN users u ON u.id = a.published_by
             WHERE a.organization_id = ? AND a.is_active = 1 AND (a.expires_at IS NULL OR a.expires_at > ?)
             ORDER BY a.published_at DESC LIMIT 30',
            [$orgId, now_utc()]
        );
        return $this->view('employee.announcements', ['title' => 'Announcements', 'announcements' => $announcements]);
    }

    // ------------------------------------------------------------------

    private function requireEmployee(): array
    {
        $employee = Auth::employee();
        if ($employee === null) {
            throw new ForbiddenException('No employee profile is linked to your account. Please contact HR.');
        }
        return $employee;
    }

    private function countWorkingDays(int $orgId, int $employeeId, string $start, string $end): float
    {
        $resolver = new \App\Services\Attendance\ScheduleResolver();
        $days = 0.0;
        $cursor = strtotime($start);
        $endTs = strtotime($end);
        while ($cursor <= $endTs && $days < 400) {
            $date = gmdate('Y-m-d', $cursor);
            $ctx = $resolver->resolve($orgId, $employeeId, $date);
            if ($ctx['is_scheduled']) {
                $days += 1;
            }
            $cursor += 86400;
        }
        return $days;
    }

    private function recomputeRange(int $employeeId, string $start, string $end): void
    {
        $processor = new \App\Services\Attendance\DailyAttendanceProcessor();
        $cursor = strtotime($start);
        $endTs = strtotime($end);
        while ($cursor <= $endTs) {
            $processor->recompute($this->orgId(), $employeeId, gmdate('Y-m-d', $cursor), 'leave_change');
            $cursor += 86400;
        }
    }
}
