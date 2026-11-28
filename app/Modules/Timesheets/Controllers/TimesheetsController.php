<?php

declare(strict_types=1);

namespace App\Modules\Timesheets\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Services\Timesheets\TimesheetService;

/**
 * Timesheet periods, generation and approval (organization portal).
 */
final class TimesheetsController extends Controller
{
    public function __construct(private readonly TimesheetService $timesheets = new TimesheetService())
    {
    }

    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $periods = Database::select(
            "SELECT tp.*,
                (SELECT COUNT(*) FROM timesheet_entries te WHERE te.period_id = tp.id AND te.version = (SELECT COALESCE(MAX(version),0) FROM timesheet_entries te2 WHERE te2.period_id = tp.id)) AS entry_count,
                (SELECT COUNT(*) FROM timesheet_entries te WHERE te.period_id = tp.id AND te.version = (SELECT COALESCE(MAX(version),0) FROM timesheet_entries te2 WHERE te2.period_id = tp.id) AND te.exception_count > 0) AS exception_count
             FROM timesheet_periods tp
             WHERE tp.organization_id = ?
             ORDER BY tp.start_date DESC LIMIT 60",
            [$orgId]
        );
        return $this->view('organization.timesheets.index', [
            'title' => 'Timesheets',
            'periods' => $periods,
            'canReview' => Auth::can('timesheets.review'),
            'canApprove' => Auth::can('timesheets.approve'),
        ]);
    }

    public function createPeriod(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'cutoff_type' => 'required|in:semi_monthly,monthly,weekly,bi_weekly,custom',
        ], ['name' => 'Period name', 'start_date' => 'Start date', 'end_date' => 'End date']);

        if ($data['end_date'] < $data['start_date']) {
            throw new BusinessRuleException('End date cannot be before the start date.');
        }
        // Overlap check.
        $overlap = Database::selectOne(
            'SELECT id, name FROM timesheet_periods WHERE organization_id = ? AND start_date <= ? AND end_date >= ?',
            [$orgId, $data['end_date'], $data['start_date']]
        );
        if ($overlap !== null) {
            throw new BusinessRuleException('This range overlaps with existing period “' . $overlap['name'] . '”.');
        }

        $id = Database::insert('timesheet_periods', [
            'organization_id' => $orgId,
            'name' => $data['name'],
            'cutoff_type' => $data['cutoff_type'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'created_by' => Auth::id(),
        ]);
        Audit::crud('create', 'timesheets', 'timesheet_period', $id, $data);
        return $this->withSuccess('Timesheet period created.', '/organization/timesheets/periods/' . $id);
    }

    public function showPeriod(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $period = $this->fetchPeriod($orgId, $id);
        $latestVersion = (int)Database::scalar('SELECT COALESCE(MAX(version),0) FROM timesheet_entries WHERE period_id = ?', [$id]);
        $entries = Database::select(
            'SELECT te.*, e.first_name, e.last_name, e.employee_number, d.name AS department_name
             FROM timesheet_entries te
             JOIN employees e ON e.id = te.employee_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             WHERE te.period_id = ? AND te.version = ?
             ORDER BY e.last_name, e.first_name',
            [$id, $latestVersion]
        );
        $totals = [
            'work' => array_sum(array_map(fn($r) => (int)$r['total_work_minutes'], $entries)),
            'ot' => array_sum(array_map(fn($r) => (int)$r['overtime_minutes'], $entries)),
            'late' => array_sum(array_map(fn($r) => (int)$r['late_minutes'], $entries)),
            'exceptions' => array_sum(array_map(fn($r) => (int)$r['exception_count'], $entries)),
        ];
        $history = Database::select(
            'SELECT ta.*, u.name AS actor_name FROM timesheet_approvals ta
             LEFT JOIN users u ON u.id = ta.actor_id
             WHERE ta.period_id = ? ORDER BY ta.acted_at DESC LIMIT 20',
            [$id]
        );
        return $this->view('organization.timesheets.show', [
            'title' => $period['name'],
            'period' => $period,
            'entries' => $entries,
            'totals' => $totals,
            'history' => $history,
            'latestVersion' => $latestVersion,
            'canReview' => Auth::can('timesheets.review'),
            'canApprove' => Auth::can('timesheets.approve'),
        ]);
    }

    public function generate(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $count = $this->timesheets->generate($orgId, $id, Auth::id());
        return $this->withSuccess("Timesheets generated for {$count} employees.", '/organization/timesheets/periods/' . $id);
    }

    public function submitForApproval(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->timesheets->submitForApproval($orgId, $id, Auth::id());
        return $this->withSuccess('Timesheets submitted for approval.', '/organization/timesheets/periods/' . $id);
    }

    public function approve(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->timesheets->approve($orgId, $id, Auth::id());
        return $this->withSuccess('Timesheets approved.', '/organization/timesheets/periods/' . $id);
    }

    public function reject(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $reason = trim((string)$request->input('reason', ''));
        if ($reason === '') {
            throw new BusinessRuleException('A rejection reason is required.');
        }
        $this->timesheets->reject($orgId, $id, Auth::id(), $reason);
        return $this->withSuccess('Timesheets rejected and returned to open.', '/organization/timesheets/periods/' . $id);
    }

    public function lock(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->timesheets->lock($orgId, $id, Auth::id());
        return $this->withSuccess('Timesheet period locked.', '/organization/timesheets/periods/' . $id);
    }

    public function showEntry(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $entryId = (int)$request->route['eid'];
        $this->fetchPeriod($orgId, $id);
        $entry = Database::selectOne(
            'SELECT te.*, e.first_name, e.last_name, e.employee_number
             FROM timesheet_entries te
             JOIN employees e ON e.id = te.employee_id
             WHERE te.id = ? AND te.period_id = ? AND te.organization_id = ?',
            [$entryId, $id, $orgId]
        );
        if ($entry === null) {
            throw new NotFoundException('Timesheet entry not found.');
        }
        $details = Database::select(
            'SELECT tdd.*, da.actual_time_in, da.actual_time_out
             FROM timesheet_day_details tdd
             LEFT JOIN daily_attendance da ON da.id = tdd.daily_attendance_id
             WHERE tdd.entry_id = ? ORDER BY tdd.work_date',
            [$entryId]
        );
        return $this->view('organization.timesheets.entry', [
            'title' => 'Timesheet · ' . $entry['first_name'] . ' ' . $entry['last_name'],
            'period' => $this->fetchPeriod($orgId, $id),
            'entry' => $entry,
            'details' => $details,
        ]);
    }

    private function fetchPeriod(int $orgId, int $id): array
    {
        $period = Database::selectOne('SELECT * FROM timesheet_periods WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($period === null) {
            throw new NotFoundException('Timesheet period not found.');
        }
        return $period;
    }
}
