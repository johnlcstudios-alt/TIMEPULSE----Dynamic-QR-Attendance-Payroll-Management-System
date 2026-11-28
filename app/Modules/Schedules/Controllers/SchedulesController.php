<?php

declare(strict_types=1);

namespace App\Modules\Schedules\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;

/**
 * Work schedule management: templates, days, assignments, holidays.
 */
final class SchedulesController extends Controller
{
    private const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $schedules = Database::select(
            "SELECT ws.*,
                (SELECT COUNT(*) FROM employee_schedule_assignments esa WHERE esa.schedule_id = ws.id AND esa.is_current = 1) AS assigned_count
             FROM work_schedules ws
             WHERE ws.organization_id = ?
             ORDER BY ws.status = 'active' DESC, ws.name",
            [$orgId]
        );
        return $this->view('organization.schedules.index', [
            'title' => 'Work Schedules',
            'schedules' => $schedules,
            'canManage' => \App\Core\Auth::can('schedules.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->view('organization.schedules.form', [
            'title' => 'Create Schedule',
            'schedule' => null,
            'days' => [],
            'dayNames' => self::DAY_NAMES,
        ]);
    }

    public function store(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'schedule_type' => 'required|in:regular,night,rotating,flexible,split',
            'grace_minutes' => 'required|integer|gte:0',
            'undertime_grace_minutes' => 'required|integer|gte:0',
        ], ['name' => 'Schedule name', 'schedule_type' => 'Schedule type']);

        if (Database::selectOne('SELECT id FROM work_schedules WHERE organization_id = ? AND name = ?', [$orgId, $data['name']]) !== null) {
            throw new BusinessRuleException('A schedule with this name already exists.');
        }

        $scheduleId = Database::transaction(function () use ($orgId, $data, $request) {
            $scheduleId = Database::insert('work_schedules', [
                'organization_id' => $orgId,
                'name' => $data['name'],
                'schedule_type' => $data['schedule_type'],
                'grace_minutes' => $data['grace_minutes'],
                'undertime_grace_minutes' => $data['undertime_grace_minutes'],
                'description' => (string)$request->input('description', '') ?: null,
            ]);
            for ($day = 0; $day <= 6; $day++) {
                $working = $request->bool("working_{$day}");
                $start = $working ? (string)$request->input("start_{$day}", '') : '';
                $end = $working ? (string)$request->input("end_{$day}", '') : '';
                if ($working && (!preg_match('/^\d{2}:\d{2}/', $start) || !preg_match('/^\d{2}:\d{2}/', $end))) {
                    throw new BusinessRuleException('Please provide a valid start and end time for every working day.');
                }
                Database::insert('work_schedule_days', [
                    'schedule_id' => $scheduleId,
                    'day_of_week' => $day,
                    'is_working_day' => $working ? 1 : 0,
                    'shift_start' => $working ? substr($start, 0, 8) : null,
                    'shift_end' => $working ? substr($end, 0, 8) : null,
                    'break_minutes' => $working ? max(0, $request->int("break_{$day}", 0)) : 0,
                ]);
            }
            return $scheduleId;
        });

        Audit::crud('create', 'schedules', 'work_schedule', $scheduleId, $data);
        return $this->withSuccess('Schedule created.', '/organization/schedules/' . $scheduleId);
    }

    public function show(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $schedule = $this->fetchSchedule($orgId, $id);
        $days = Database::select('SELECT * FROM work_schedule_days WHERE schedule_id = ? ORDER BY day_of_week', [$id]);
        $assignments = Database::select(
            'SELECT esa.*, e.first_name, e.last_name, e.employee_number, d.name AS department_name
             FROM employee_schedule_assignments esa
             JOIN employees e ON e.id = esa.employee_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             WHERE esa.schedule_id = ? AND esa.is_current = 1
             ORDER BY e.last_name, e.first_name',
            [$id]
        );
        $eligibleEmployees = Database::select(
            "SELECT e.id, e.first_name, e.last_name, e.employee_number
             FROM employees e
             WHERE e.organization_id = ? AND e.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM employee_schedule_assignments esa WHERE esa.employee_id = e.id AND esa.is_current = 1)
             ORDER BY e.last_name",
            [$orgId]
        );

        return $this->view('organization.schedules.show', [
            'title' => $schedule['name'],
            'schedule' => $schedule,
            'days' => $days,
            'assignments' => $assignments,
            'eligibleEmployees' => $eligibleEmployees,
            'dayNames' => self::DAY_NAMES,
            'canManage' => \App\Core\Auth::can('schedules.manage'),
        ]);
    }

    public function archive(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $schedule = $this->fetchSchedule($orgId, $id);
        $newStatus = $schedule['status'] === 'active' ? 'archived' : 'active';
        Database::update('work_schedules', ['status' => $newStatus], 'id = ?', [$id]);
        if ($newStatus === 'archived') {
            Database::update('employee_schedule_assignments', ['is_current' => 0], 'schedule_id = ? AND is_current = 1', [$id]);
        }
        Audit::record('schedule_status_changed', 'schedules', 'work_schedule', $id, ['status' => $schedule['status']], ['status' => $newStatus]);
        return $this->withSuccess('Schedule ' . ($newStatus === 'archived' ? 'archived' : 're-activated') . '.', '/organization/schedules');
    }

    public function assign(Request $request): Response
    {
        $orgId = $this->orgId();
        $scheduleId = (int)$request->route['id'];
        $this->fetchSchedule($orgId, $scheduleId);
        $data = $this->validate($request, [
            'employee_id' => 'required|exists:employees,id,organization_id,' . $orgId,
            'effective_from' => 'required|date',
        ], ['employee_id' => 'Employee', 'effective_from' => 'Effective date']);

        Database::transaction(function () use ($orgId, $scheduleId, $data) {
            // End the employee's current assignment the day before.
            Database::run(
                'UPDATE employee_schedule_assignments
                 SET is_current = 0, effective_to = ?
                 WHERE employee_id = ? AND is_current = 1 AND effective_from < ?',
                [gmdate('Y-m-d', strtotime($data['effective_from'] . ' -1 day')), $data['employee_id'], $data['effective_from']]
            );
            Database::run(
                'DELETE FROM employee_schedule_assignments WHERE employee_id = ? AND is_current = 1 AND effective_from >= ?',
                [$data['employee_id'], $data['effective_from']]
            );
            Database::insert('employee_schedule_assignments', [
                'organization_id' => $orgId,
                'employee_id' => $data['employee_id'],
                'schedule_id' => $scheduleId,
                'effective_from' => $data['effective_from'],
                'is_current' => 1,
                'assigned_by' => \App\Core\Auth::id(),
            ]);
        });

        // Notify the employee's linked account.
        $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$data['employee_id']]);
        if ($userId !== null) {
            \App\Services\NotificationService::send((int)$userId, 'schedule_changed', 'Your work schedule was updated', 'A new work schedule has been assigned to you effective ' . \App\Helpers\fmt_date($data['effective_from']) . '.', '/employee/schedule', $orgId);
        }

        Audit::record('schedule_assigned', 'schedules', 'schedule_assignment', null, null, $data);
        return $this->withSuccess('Schedule assigned to employee.', '/organization/schedules/' . $scheduleId);
    }

    public function unassign(Request $request): Response
    {
        $orgId = $this->orgId();
        $scheduleId = (int)$request->route['id'];
        $this->fetchSchedule($orgId, $scheduleId);
        $assignmentId = (int)$request->input('assignment_id', 0);
        $assignment = Database::selectOne(
            'SELECT * FROM employee_schedule_assignments WHERE id = ? AND schedule_id = ? AND organization_id = ?',
            [$assignmentId, $scheduleId, $orgId]
        );
        if ($assignment === null) {
            throw new NotFoundException('Assignment not found.');
        }
        Database::update('employee_schedule_assignments', ['is_current' => 0, 'effective_to' => gmdate('Y-m-d')], 'id = ?', [$assignmentId]);
        Audit::record('schedule_unassigned', 'schedules', 'schedule_assignment', $assignmentId);
        return $this->withSuccess('Assignment removed.', '/organization/schedules/' . $scheduleId);
    }

    // ------------------------------------------------------------------
    // Holidays
    // ------------------------------------------------------------------

    public function holidays(Request $request): Response
    {
        $orgId = $this->orgId();
        $year = $request->int('year', (int)gmdate('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int)gmdate('Y');
        }
        $holidays = Database::select(
            'SELECT h.*, l.name AS location_name FROM holidays h
             LEFT JOIN organization_locations l ON l.id = h.location_id
             WHERE h.organization_id = ? AND h.holiday_date BETWEEN ? AND ?
             ORDER BY h.holiday_date',
            [$orgId, "{$year}-01-01", "{$year}-12-31"]
        );
        return $this->view('organization.holidays', [
            'title' => 'Holidays',
            'holidays' => $holidays,
            'year' => $year,
            'canManage' => \App\Core\Auth::can('schedules.manage'),
        ]);
    }

    public function storeHoliday(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'holiday_date' => 'required|date',
            'name' => 'required|max:190',
            'holiday_type' => 'required|in:regular,special_non_working,special_working',
        ], ['holiday_date' => 'Date', 'name' => 'Holiday name', 'holiday_type' => 'Holiday type']);

        $dupe = Database::selectOne(
            'SELECT id FROM holidays WHERE organization_id = ? AND holiday_date = ? AND name = ?',
            [$orgId, $data['holiday_date'], $data['name']]
        );
        if ($dupe !== null) {
            throw new BusinessRuleException('This holiday is already registered for that date.');
        }
        $id = Database::insert('holidays', [
            'organization_id' => $orgId,
            'holiday_date' => $data['holiday_date'],
            'name' => $data['name'],
            'holiday_type' => $data['holiday_type'],
            'created_by' => \App\Core\Auth::id(),
        ]);
        Audit::crud('create', 'schedules', 'holiday', $id, $data);
        return $this->withSuccess('Holiday added.', '/organization/holidays');
    }

    public function deleteHoliday(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $holiday = Database::selectOne('SELECT * FROM holidays WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($holiday === null) {
            throw new NotFoundException('Holiday not found.');
        }
        Database::run('DELETE FROM holidays WHERE id = ?', [$id]);
        Audit::record('holiday_deleted', 'schedules', 'holiday', $id, $holiday);
        return $this->withSuccess('Holiday removed.', '/organization/holidays');
    }

    private function fetchSchedule(int $orgId, int $id): array
    {
        $schedule = Database::selectOne('SELECT * FROM work_schedules WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($schedule === null) {
            throw new NotFoundException('Schedule not found.');
        }
        return $schedule;
    }
}
