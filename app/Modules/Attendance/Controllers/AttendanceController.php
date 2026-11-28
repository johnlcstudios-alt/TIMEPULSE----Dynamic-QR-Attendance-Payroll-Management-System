<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;
use App\Services\Attendance\DailyAttendanceProcessor;
use App\Services\Attendance\ScheduleResolver;

/**
 * Attendance monitoring for the organization portal.
 */
final class AttendanceController extends Controller
{
    public function __construct(
        private readonly DailyAttendanceProcessor $processor = new DailyAttendanceProcessor(),
        private readonly ScheduleResolver $resolver = new ScheduleResolver(),
    ) {
    }

    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $tz = TenantContext::timezone();
        $date = $this->dateParam($request, 'date', \App\Helpers\org_today($tz));
        $deptId = $request->int('department', 0);
        $status = (string)$request->input('status', '');

        $where = ['da.organization_id = ?', 'da.work_date = ?'];
        $params = [$orgId, $date];
        if ($deptId > 0) {
            $where[] = 'er.department_id = ?';
            $params[] = $deptId;
        }
        if (in_array($status, ['PRESENT', 'LATE', 'ABSENT', 'ON_LEAVE', 'REST_DAY', 'HOLIDAY', 'INCOMPLETE', 'FOR_REVIEW'], true)) {
            $where[] = 'da.status = ?';
            $params[] = $status;
        }

        // Department supervisors only see their supervised departments.
        $supervisedIds = $this->supervisedDepartmentIds();
        if ($supervisedIds !== null) {
            if ($supervisedIds === []) {
                $where[] = '1=0';
            } else {
                $where[] = 'er.department_id IN (' . implode(',', array_map('intval', $supervisedIds)) . ')';
            }
        }

        $whereSql = implode(' AND ', $where);
        $rows = Database::select(
            "SELECT da.*, e.first_name, e.last_name, e.employee_number,
                    d.name AS department_name, p.name AS position_name
             FROM daily_attendance da
             JOIN employees e ON e.id = da.employee_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             LEFT JOIN positions p ON p.id = er.position_id
             WHERE {$whereSql}
             ORDER BY e.last_name, e.first_name LIMIT 500",
            $params
        );

        $counts = ['PRESENT' => 0, 'LATE' => 0, 'ABSENT' => 0, 'ON_LEAVE' => 0, 'INCOMPLETE' => 0, 'FOR_REVIEW' => 0, 'HOLIDAY' => 0, 'REST_DAY' => 0];
        foreach ($rows as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']]++;
            }
        }

        $departments = Database::select(
            'SELECT id, name FROM departments WHERE organization_id = ? AND deleted_at IS NULL AND status = "active" ORDER BY name',
            [$orgId]
        );

        return $this->view('organization.attendance.daily', [
            'title' => 'Attendance',
            'rows' => $rows,
            'counts' => $counts,
            'date' => $date,
            'deptId' => $deptId,
            'status' => $status,
            'departments' => $departments,
            'canManage' => Auth::can('attendance.manage'),
        ]);
    }

    public function live(Request $request): Response
    {
        $orgId = $this->orgId();
        $tz = TenantContext::timezone();
        $today = \App\Helpers\org_today($tz);

        $clockedIn = Database::select(
            "SELECT da.*, e.first_name, e.last_name, e.employee_number, d.name AS department_name
             FROM daily_attendance da
             JOIN employees e ON e.id = da.employee_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             WHERE da.organization_id = ? AND da.work_date = ? AND da.actual_time_in IS NOT NULL AND da.actual_time_out IS NULL
             ORDER BY da.actual_time_in",
            [$orgId, $today]
        );
        $recentEvents = Database::select(
            'SELECT ae.*, e.first_name, e.last_name, e.employee_number, k.name AS kiosk_name
             FROM attendance_events ae
             JOIN employees e ON e.id = ae.employee_id
             LEFT JOIN attendance_kiosks k ON k.id = ae.kiosk_id
             WHERE ae.organization_id = ? AND ae.work_date = ?
             ORDER BY ae.event_at_utc DESC LIMIT 30',
            [$orgId, $today]
        );
        $counts = (new \App\Services\Attendance\AttendanceStatsService())->todayCounts($orgId, $today);

        return $this->view('organization.attendance.live', [
            'title' => 'Live Attendance',
            'clockedIn' => $clockedIn,
            'recentEvents' => $recentEvents,
            'counts' => $counts,
            'today' => $today,
        ]);
    }

    public function employeeHistory(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $employee = $this->fetchEmployee($orgId, $id);
        $tz = TenantContext::timezone();
        $month = (string)$request->input('month', substr(\App\Helpers\org_today($tz), 0, 7));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = substr(\App\Helpers\org_today($tz), 0, 7);
        }
        $rows = Database::select(
            'SELECT * FROM daily_attendance WHERE employee_id = ? AND work_date LIKE ? ORDER BY work_date',
            [$id, $month . '-%']
        );
        $events = Database::select(
            'SELECT ae.*, k.name AS kiosk_name FROM attendance_events ae
             LEFT JOIN attendance_kiosks k ON k.id = ae.kiosk_id
             WHERE ae.employee_id = ? AND ae.work_date LIKE ? ORDER BY ae.work_date DESC, ae.event_at_utc DESC LIMIT 200',
            [$id, $month . '-%']
        );
        return $this->view('organization.attendance.history', [
            'title' => 'Attendance · ' . $employee['first_name'] . ' ' . $employee['last_name'],
            'employee' => $employee,
            'rows' => $rows,
            'events' => $events,
            'month' => $month,
        ]);
    }

    public function exceptions(Request $request): Response
    {
        $orgId = $this->orgId();
        $status = (string)$request->input('status', 'open');
        if (!in_array($status, ['open', 'resolved', 'dismissed'], true)) {
            $status = 'open';
        }
        $exceptions = Database::select(
            "SELECT ax.*, e.first_name, e.last_name, e.employee_number
             FROM attendance_exceptions ax
             JOIN employees e ON e.id = ax.employee_id
             WHERE ax.organization_id = ? AND ax.status = ?
             ORDER BY ax.work_date DESC, ax.id DESC LIMIT 200",
            [$orgId, $status]
        );
        return $this->view('organization.attendance.exceptions', [
            'title' => 'Attendance Exceptions',
            'exceptions' => $exceptions,
            'status' => $status,
            'canManage' => Auth::can('attendance.manage'),
        ]);
    }

    public function resolveException(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $action = (string)$request->input('action', 'resolve');
        $exception = $this->fetchException($orgId, $id);
        $newStatus = $action === 'dismiss' ? 'dismissed' : 'resolved';

        Database::update('attendance_exceptions', [
            'status' => $newStatus,
            'resolved_by' => Auth::id(),
            'resolved_at' => now_utc(),
        ], 'id = ?', [$id]);

        // Resolving a missing_time_out by recompute does not fabricate events;
        // it only refreshes the summary.
        $this->processor->recompute($orgId, (int)$exception['employee_id'], $exception['work_date'], 'exception_resolved');

        Audit::record('attendance_exception_' . $newStatus, 'attendance', 'attendance_exception', $id, null, ['action' => $action]);
        return $this->withSuccess('Exception ' . $newStatus . '.', '/organization/attendance/exceptions');
    }

    /**
     * Manual attendance event entry by HR (authorized corrections).
     */
    public function manualEvent(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'employee_id' => 'required|exists:employees,id,organization_id,' . $orgId,
            'work_date' => 'required|date',
            'event_type' => 'required|in:TIME_IN,BREAK_OUT,BREAK_IN,TIME_OUT',
            'event_time' => 'required|max:20',
            'reason' => 'required|max:300',
        ], ['employee_id' => 'Employee', 'work_date' => 'Work date', 'event_type' => 'Event type', 'event_time' => 'Time', 'reason' => 'Reason']);

        $localTime = \App\Helpers\parse_datetime($data['work_date'] . ' ' . $data['event_time']);
        if ($localTime === null) {
            throw new BusinessRuleException('Invalid event time.');
        }

        // Validate against the state machine.
        $lastEvent = Database::selectOne(
            "SELECT * FROM attendance_events WHERE employee_id = ? AND work_date = ? AND status = 'valid' ORDER BY event_at_utc DESC, id DESC LIMIT 1",
            [$data['employee_id'], $data['work_date']]
        );
        $hasOpenBreak = $lastEvent !== null && $lastEvent['event_type'] === 'BREAK_OUT';
        if (!\App\Services\Attendance\AttendanceStateMachine::isTransitionValid($lastEvent, $data['event_type'], $hasOpenBreak)) {
            throw new BusinessRuleException('Invalid transition: ' . str_replace('_', ' ', $data['event_type']) . ' is not accepted in the employee\'s current attendance state.');
        }

        $eventId = Database::transaction(function () use ($orgId, $data, $localTime) {
            $eventId = Database::insert('attendance_events', [
                'organization_id' => $orgId,
                'employee_id' => $data['employee_id'],
                'kiosk_id' => null,
                'event_type' => $data['event_type'],
                'event_at_utc' => \App\Helpers\org_to_utc($localTime, TenantContext::timezone()),
                'event_at_local' => $localTime,
                'work_date' => $data['work_date'],
                'source' => 'manual',
                'status' => 'valid',
                'device_info' => 'manual:' . Auth::id(),
                'created_at' => now_utc(),
            ]);
            return $eventId;
        });

        $this->processor->recompute($orgId, (int)$data['employee_id'], $data['work_date'], 'manual_event');

        Audit::record('attendance_manual_event', 'attendance', 'attendance_event', $eventId, null, $data);
        $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$data['employee_id']]);
        if ($userId !== null) {
            \App\Services\NotificationService::send(
                (int)$userId, 'attendance_recorded',
                'Attendance updated by HR',
                str_replace('_', ' ', $data['event_type']) . ' recorded for ' . \App\Helpers\fmt_date($data['work_date']) . ' (' . $data['reason'] . ').',
                '/employee/attendance', $orgId
            );
        }
        return $this->withSuccess('Manual event recorded and attendance recomputed.', '/organization/attendance');
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    private function dateParam(Request $request, string $key, string $default): string
    {
        $date = \App\Helpers\parse_date((string)$request->input($key, ''));
        return $date ?? $default;
    }

    /**
     * Department ids a department_supervisor may view; null = unrestricted.
     */
    private function supervisedDepartmentIds(): ?array
    {
        if (Auth::can('attendance.view_all')) {
            return null;
        }
        $employee = Auth::employee();
        if ($employee === null) {
            return [];
        }
        return array_map('intval', array_column(Database::select(
            'SELECT DISTINCT department_id FROM employment_records WHERE supervisor_employee_id = ? AND department_id IS NOT NULL',
            [$employee['id']]
        ), 'department_id'));
    }

    private function fetchEmployee(int $orgId, int $id): array
    {
        $employee = Database::selectOne('SELECT * FROM employees WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($employee === null) {
            throw new NotFoundException('Employee not found.');
        }
        return $employee;
    }

    private function fetchException(int $orgId, int $id): array
    {
        $row = Database::selectOne('SELECT * FROM attendance_exceptions WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($row === null) {
            throw new NotFoundException('Exception not found.');
        }
        return $row;
    }
}
