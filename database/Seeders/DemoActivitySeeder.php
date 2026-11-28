<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;
use App\Services\Attendance\DailyAttendanceProcessor;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Payroll\PayrollService;
use App\Services\Timesheets\TimesheetService;

/**
 * Generates realistic demo activity for the seeded organizations:
 * 30 days of attendance events (via the real daily processor),
 * one approved timesheet period, one processed + published payroll
 * (with real PDF payslips), leave requests and announcements.
 *
 * Seeding uses the actual application services so the demo data reflects
 * genuine computed results.
 */
final class DemoActivitySeeder extends Seeder
{
    private const KIOSK_BY_ORG = [
        'northgate-logistics' => 'northgate-main-lobby',
        'brew-haven' => 'brewhaven-front',
    ];

    public function run(): void
    {
        $this->log('Seeding demo attendance, timesheets and payroll...');

        foreach (['northgate-logistics', 'brew-haven'] as $slug) {
            $org = Database::selectOne('SELECT * FROM organizations WHERE slug = ?', [$slug]);
            if ($org === null) {
                continue;
            }
            $orgId = (int)$org['id'];
            if ($this->alreadySeeded($orgId)) {
                $this->log('  ' . $org['name'] . ': activity already seeded.');
                continue;
            }
            $this->seedAttendance($orgId, $slug);
            $this->repairIncompleteDays($orgId);
            $this->seedLeaves($orgId);
            $this->seedAnnouncements($orgId);
            $this->seedTimesheetAndPayroll($orgId, $slug);
            $this->log('  ' . $org['name'] . ': demo activity generated.');
        }
    }

    private function alreadySeeded(int $orgId): bool
    {
        $hasPeriods = (int)Database::scalar("SELECT COUNT(*) FROM timesheet_periods WHERE organization_id = ? AND name LIKE 'Demo Period%'", [$orgId]);
        $hasPayslips = (int)Database::scalar(
            'SELECT COUNT(*) FROM payslips ps JOIN organizations o ON o.id = ps.organization_id WHERE o.id = ?',
            [$orgId]
        );
        return $hasPeriods > 0 && $hasPayslips > 0;
    }

    /**
     * Close out INCOMPLETE seeded days by adding a manual Time Out (as HR
     * would), then recompute. Keeps the demo dataset approvable while the
     * application retains realistic "manual" sources.
     */
    private function repairIncompleteDays(int $orgId): void
    {
        $tz = Database::scalar('SELECT timezone FROM organizations WHERE id = ?', [$orgId]) ?: 'Asia/Manila';
        $processor = new DailyAttendanceProcessor();
        $resolver = new ScheduleResolver();
        $rows = Database::select(
            "SELECT da.* FROM daily_attendance da
             WHERE da.organization_id = ? AND da.status = 'INCOMPLETE' AND da.actual_time_in IS NOT NULL",
            [$orgId]
        );
        foreach ($rows as $row) {
            $employeeId = (int)$row['employee_id'];
            $workDate = $row['work_date'];
            $context = $resolver->resolve($orgId, $employeeId, $workDate);
            $end = $context['scheduled_end'] ?? '17:00:00';
            $baseDate = $context['is_overnight'] ? gmdate('Y-m-d', strtotime($workDate . ' +1 day')) : $workDate;
            $local = gmdate('Y-m-d H:i:s', strtotime($baseDate . ' ' . $end . ' UTC') - 1800);
            $existing = Database::selectOne(
                "SELECT id FROM attendance_events WHERE employee_id = ? AND work_date = ? AND event_type = 'TIME_OUT'",
                [$employeeId, $workDate]
            );
            if ($existing === null) {
                Database::insert('attendance_events', [
                    'organization_id' => $orgId,
                    'employee_id' => $employeeId,
                    'event_type' => 'TIME_OUT',
                    'event_at_utc' => \App\Helpers\org_to_utc($local, $tz),
                    'event_at_local' => $local,
                    'work_date' => $workDate,
                    'source' => 'manual',
                    'status' => 'valid',
                    'device_info' => 'seed:hr_repair',
                    'created_at' => now_utc(),
                ]);
            }
            $processor->recompute($orgId, $employeeId, $workDate, 'seed_repair');
        }
        // Dismiss any remaining open exceptions from the seeded window (as if reviewed).
        Database::run(
            "UPDATE attendance_exceptions SET status = 'dismissed', resolved_at = ? WHERE organization_id = ? AND status = 'open' AND work_date >= ?",
            [now_utc(), $orgId, gmdate('Y-m-d', time() - 32 * 86400)]
        );
        // Refresh has_exception flags.
        $rows = Database::select(
            'SELECT DISTINCT employee_id, work_date FROM daily_attendance WHERE organization_id = ? AND has_exception = 1 AND work_date >= ?',
            [$orgId, gmdate('Y-m-d', time() - 32 * 86400)]
        );
        foreach ($rows as $row) {
            $processor->recompute($orgId, (int)$row['employee_id'], $row['work_date'], 'seed_repair');
        }
    }

    // ------------------------------------------------------------------
    // Attendance history
    // ------------------------------------------------------------------

    private function seedAttendance(int $orgId, string $slug): void
    {
        $processor = new DailyAttendanceProcessor();
        $resolver = new ScheduleResolver();
        $tz = Database::scalar('SELECT timezone FROM organizations WHERE id = ?', [$orgId]) ?: 'Asia/Manila';
        $kioskId = (int)Database::scalar('SELECT id FROM attendance_kiosks WHERE organization_id = ? AND device_identifier = ?', [$orgId, self::KIOSK_BY_ORG[$slug] ?? '']);

        // Idempotency: remove previously seeded events and derived rows so a
        // re-run never duplicates events.
        Database::run("DELETE FROM attendance_events WHERE organization_id = ? AND device_info LIKE 'seed%'", [$orgId]);
        Database::run('DELETE FROM daily_attendance WHERE organization_id = ? AND work_date >= ?', [$orgId, gmdate('Y-m-d', time() - 32 * 86400)]);
        Database::run('DELETE FROM attendance_exceptions WHERE organization_id = ? AND work_date >= ? AND resolved_by IS NULL', [$orgId, gmdate('Y-m-d', time() - 32 * 86400)]);

        $employees = Database::select(
            "SELECT e.* FROM employees e WHERE e.organization_id = ? AND e.status = 'active'",
            [$orgId]
        );

        $days = 30;
        $inserted = 0;

        foreach ($employees as $index => $employee) {
            $employeeId = (int)$employee['id'];
            $seed = $employeeId * 7919; // deterministic pseudo-randomness
            for ($d = $days; $d >= 1; $d--) {
                $date = gmdate('Y-m-d', time() - $d * 86400);
                $context = $resolver->resolve($orgId, $employeeId, $date);
                if (!$context['is_scheduled'] || $context['scheduled_start'] === null) {
                    // Rest day / holiday: recompute only (produces REST_DAY/HOLIDAY rows).
                    $processor->recompute($orgId, $employeeId, $date, 'seed');
                    continue;
                }

                // Deterministic behavior pattern.
                $roll = (($seed + $d * 31) % 100);
                if ($roll < 8) {
                    // Absent (no events).
                    $processor->recompute($orgId, $employeeId, $date, 'seed');
                    continue;
                }
                if ($roll < 12) {
                    // Incomplete: time in only.
                    $this->insertEvent($orgId, $employeeId, $kioskId, 'TIME_IN', $date, $context, $tz, (int)($context['grace_minutes'] ?? 5), $seed);
                    $processor->recompute($orgId, $employeeId, $date, 'seed');
                    $inserted++;
                    continue;
                }

                // Normal day: time in (+late chance), break pair, time out.
                $lateMinutes = ($roll >= 12 && $roll < 27) ? 6 + (($seed + $d) % 25) : 0;
                $this->insertEvent($orgId, $employeeId, $kioskId, 'TIME_IN', $date, $context, $tz, $lateMinutes, $seed);
                // Break in the middle of the shift.
                if ($roll >= 30) {
                    $this->insertBreakPair($orgId, $employeeId, $kioskId, $date, $context, $tz, $seed, $d);
                }
                // Time out near scheduled end (some early departures).
                $earlyMinutes = ($roll >= 85) ? 10 + (($seed + $d * 3) % 40) : 0;
                $this->insertEvent($orgId, $employeeId, $kioskId, 'TIME_OUT', $date, $context, $tz, $lateMinutes, $seed, $earlyMinutes);
                $processor->recompute($orgId, $employeeId, $date, 'seed');
                $inserted++;
            }
        }
        $this->log("    attendance events processed ({$inserted} day-records).");
    }

    private function insertEvent(int $orgId, int $employeeId, int $kioskId, string $type, string $date, array $context, string $tz, int $lateMinutes = 0, int $seed = 0, int $earlyMinutes = 0): void
    {
        $start = $context['scheduled_start'];
        $end = $context['scheduled_end'];
        $isOvernight = $context['is_overnight'];

        $local = null;
        if ($type === 'TIME_IN') {
            $local = $this->shiftTime($date, $start, $lateMinutes);
        } elseif ($type === 'TIME_OUT') {
            $baseDate = $isOvernight ? gmdate('Y-m-d', strtotime($date . ' +1 day')) : $date;
            $local = $this->shiftTime($baseDate, $end, -$earlyMinutes);
        }
        if ($local === null) {
            return;
        }
        $utc = \App\Helpers\org_to_utc($local, $tz);
        Database::insert('attendance_events', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'kiosk_id' => $kioskId > 0 ? $kioskId : null,
            'event_type' => $type,
            'event_at_utc' => $utc,
            'event_at_local' => $local,
            'work_date' => $date,
            'source' => 'qr',
            'status' => 'valid',
            'device_info' => 'seed',
            'created_at' => $utc,
        ]);
    }

    private function insertBreakPair(int $orgId, int $employeeId, int $kioskId, string $date, array $context, string $tz, int $seed, int $dayIndex): void
    {
        // Mid-shift break (approximate: start + 4h, 45-60 min duration).
        $start = $context['scheduled_start'];
        $breakAt = $this->shiftTime($date, $start, 240);
        $breakBack = $this->shiftTime($date, $start, 240 + 45 + ($seed + $dayIndex) % 20);
        if ($breakAt === null || $breakBack === null) {
            return;
        }
        foreach ([['BREAK_OUT', $breakAt], ['BREAK_IN', $breakBack]] as [$type, $local]) {
            Database::insert('attendance_events', [
                'organization_id' => $orgId,
                'employee_id' => $employeeId,
                'kiosk_id' => $kioskId > 0 ? $kioskId : null,
                'event_type' => $type,
                'event_at_utc' => \App\Helpers\org_to_utc($local, $tz),
                'event_at_local' => $local,
                'work_date' => $date,
                'source' => 'qr',
                'status' => 'valid',
                'device_info' => 'seed',
                'created_at' => \App\Helpers\org_to_utc($local, $tz),
            ]);
        }
    }

    private function shiftTime(string $date, ?string $time, int $minutes): ?string
    {
        if ($time === null) {
            return null;
        }
        $ts = strtotime($date . ' ' . $time . ' UTC') + $minutes * 60;
        return gmdate('Y-m-d H:i:s', $ts);
    }

    // ------------------------------------------------------------------
    // Leave requests (pending + approved)
    // ------------------------------------------------------------------

    private function seedLeaves(int $orgId): void
    {
        $type = Database::selectOne("SELECT * FROM leave_types WHERE organization_id = ? AND code = 'VL'", [$orgId]);
        if ($type === null) {
            return;
        }
        $employees = Database::select(
            "SELECT * FROM employees WHERE organization_id = ? AND status = 'active' ORDER BY id LIMIT 3",
            [$orgId]
        );
        foreach ($employees as $i => $employee) {
            $exists = Database::selectOne(
                'SELECT id FROM leave_requests WHERE employee_id = ? AND leave_type_id = ? AND start_date = ?',
                [$employee['id'], $type['id'], gmdate('Y-m-d', time() + (5 + $i * 3) * 86400)]
            );
            if ($exists !== null) {
                continue;
            }
            $startDate = gmdate('Y-m-d', time() + (5 + $i * 3) * 86400);
            $endDate = gmdate('Y-m-d', strtotime($startDate . ' +' . (1 + $i) . ' days'));
            $days = 1 + $i;
            $status = $i === 0 ? 'approved' : 'pending';
            $requestId = Database::insert('leave_requests', [
                'organization_id' => $orgId,
                'employee_id' => $employee['id'],
                'leave_type_id' => $type['id'],
                'start_date' => $startDate,
                'end_date' => $endDate,
                'days' => $days,
                'reason' => ['Family vacation', 'Personal matters', 'Family event'][$i % 3],
                'is_paid' => 1,
                'status' => $status,
                'submitted_by' => 1,
                'decided_by' => $status === 'approved' ? 1 : null,
                'decided_at' => $status === 'approved' ? now_utc() : null,
                'deducted_balance' => $status === 'approved' ? 1 : 0,
                'created_at' => now_utc(),
            ]);
            Database::insert('leave_approvals', [
                'leave_request_id' => $requestId,
                'actor_id' => 1,
                'action' => $status === 'approved' ? 'approved' : 'submitted',
                'acted_at' => now_utc(),
            ]);
            Database::run(
                'UPDATE leave_balances SET pending_days = pending_days + ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                [$status === 'pending' ? $days : 0, $employee['id'], $type['id'], (int)gmdate('Y')]
            );
            if ($status === 'approved') {
                Database::run(
                    'UPDATE leave_balances SET used_days = used_days + ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?',
                    [$days, $employee['id'], $type['id'], (int)gmdate('Y')]
                );
            }
        }
    }

    private function seedAnnouncements(int $orgId): void
    {
        $exists = Database::selectOne('SELECT id FROM announcements WHERE organization_id = ?', [$orgId]);
        if ($exists !== null) {
            return;
        }
        Database::insert('announcements', [
            'organization_id' => $orgId,
            'title' => 'Welcome to TIMEPULSE',
            'body' => 'Our organization is now tracking attendance through dynamic QR codes. Generate your personal QR from the portal and scan at any registered kiosk.',
            'published_by' => 1,
            'published_at' => now_utc(),
        ]);
        Database::insert('announcements', [
            'organization_id' => $orgId,
            'title' => 'Payslip reminders',
            'body' => 'Payslips are published after payroll approval. You can download them anytime from My Payslips.',
            'published_by' => 1,
            'published_at' => now_utc(),
        ]);
    }

    // ------------------------------------------------------------------
    // Timesheet period + payroll (through the real services)
    // ------------------------------------------------------------------

    private function seedTimesheetAndPayroll(int $orgId, string $slug): void
    {
        // Period: the 8th–22nd that is fully covered by the seeded attendance
        // window (last 30 days). Choose this month when today >= the 23rd,
        // otherwise last month.
        if ((int)gmdate('j') >= 23) {
            $start = gmdate('Y-m-08');
            $end = gmdate('Y-m-22');
        } else {
            $start = gmdate('Y-m-08', strtotime('last month'));
            $end = gmdate('Y-m-22', strtotime('last month'));
        }

        // Idempotency: remove a previous partial demo run's artifacts.
        $prior = Database::select("SELECT id FROM timesheet_periods WHERE organization_id = ? AND name LIKE 'Demo Period%'", [$orgId]);
        foreach ($prior as $p) {
            Database::run('DELETE FROM payroll_items WHERE period_id IN (SELECT id FROM payroll_periods WHERE timesheet_period_id = ?)', [$p['id']]);
            Database::run('DELETE FROM payroll_batches WHERE period_id IN (SELECT id FROM payroll_periods WHERE timesheet_period_id = ?)', [$p['id']]);
            Database::run('DELETE FROM payroll_periods WHERE timesheet_period_id = ?', [$p['id']]);
            Database::run('DELETE FROM timesheet_approvals WHERE period_id = ?', [$p['id']]);
            Database::run('DELETE FROM timesheet_entries WHERE period_id = ?', [$p['id']]);
            Database::run('DELETE FROM timesheet_periods WHERE id = ?', [$p['id']]);
        }

        $tsPeriodId = Database::insert('timesheet_periods', [
            'organization_id' => $orgId,
            'name' => 'Demo Period ' . gmdate('M d', strtotime($start)) . '–' . gmdate('d', strtotime($end)),
            'cutoff_type' => 'semi_monthly',
            'start_date' => $start,
            'end_date' => $end,
            'created_by' => 1,
        ]);

        $timesheets = new TimesheetService();
        $count = $timesheets->generate($orgId, $tsPeriodId, 1);
        $timesheets->submitForApproval($orgId, $tsPeriodId, 1);
        $timesheets->approve($orgId, $tsPeriodId, 1);

        // Approve the baseline payroll rule set for this org.
        Database::run("UPDATE payroll_rule_sets SET status = 'approved', approved_by = 1, approved_at = ? WHERE organization_id = ? AND status = 'draft'", [now_utc(), $orgId]);

        $payroll = new PayrollService();
        $payPeriodId = $payroll->createPeriod($orgId, [
            'name' => 'Payroll ' . gmdate('M d', strtotime($start)) . '–' . gmdate('d', strtotime($end)),
            'start_date' => $start,
            'end_date' => $end,
            'pay_date' => gmdate('Y-m-d', strtotime($end . ' +5 days')),
            'cutoff_type' => 'semi_monthly',
            'timesheet_period_id' => $tsPeriodId,
        ], 1);
        $result = $payroll->process($orgId, $payPeriodId, 1);
        $payroll->submitForApproval($orgId, $payPeriodId, 1);
        $payroll->approve($orgId, $payPeriodId, 1);
        $payroll->lock($orgId, $payPeriodId, 1);
        $published = $payroll->publish($orgId, $payPeriodId, 1);

        $this->log("    timesheets: {$count} employees; payroll anomalies: {$result['anomalies']}; payslips published: {$published}.");
    }
}
