<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Core\Database;

/**
 * Recomputes the daily_attendance row from stored attendance events,
 * the resolved schedule, holidays, approved leave and organization policy.
 *
 * Original events are never modified - this processor only derives the
 * daily summary and raises exceptions for review.
 */
final class DailyAttendanceProcessor
{
    public function __construct(private readonly ScheduleResolver $resolver = new ScheduleResolver())
    {
    }

    /**
     * Recompute (upsert) the daily attendance summary for one employee/date.
     * @return array The stored daily_attendance row.
     */
    public function recompute(int $orgId, int $employeeId, string $workDate, ?string $reason = null): array
    {
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ?', [$orgId]);
        $settings = Database::selectOne('SELECT * FROM organization_settings WHERE organization_id = ?', [$orgId]);
        $tz = $org['timezone'] ?? 'Asia/Manila';
        $graceDefault = (int)($settings['late_grace_minutes'] ?? 5);
        $ndStart = ($settings['night_diff_start_time'] ?? '22:00:00');
        $ndEnd = ($settings['night_diff_end_time'] ?? '06:00:00');

        $context = $this->resolver->resolve($orgId, $employeeId, $workDate);
        $events = Database::select(
            "SELECT * FROM attendance_events
             WHERE employee_id = ? AND work_date = ? AND status = 'valid'
             ORDER BY event_at_utc ASC, id ASC",
            [$employeeId, $workDate]
        );

        $timeIn = null;
        $timeOut = null;
        $timeInUtc = null;
        $timeOutUtc = null;
        $breakMinutes = 0;
        $hasOpenBreak = false;
        $openBreakOut = null;

        foreach ($events as $event) {
            switch ($event['event_type']) {
                case 'TIME_IN':
                    if ($timeIn === null) {
                        $timeIn = $event['event_at_local'];
                        $timeInUtc = $event['event_at_utc'];
                    }
                    break;
                case 'BREAK_OUT':
                    if ($openBreakOut === null) {
                        $openBreakOut = $event;
                    }
                    break;
                case 'BREAK_IN':
                    if ($openBreakOut !== null) {
                        $breakMinutes += max(0, (int)round((strtotime($event['event_at_utc']) - strtotime($openBreakOut['event_at_utc'])) / 60));
                        $openBreakOut = null;
                    }
                    break;
                case 'TIME_OUT':
                    $timeOut = $event['event_at_local'];
                    $timeOutUtc = $event['event_at_utc'];
                    break;
            }
        }
        $hasOpenBreak = $openBreakOut !== null;

        // Unpaired break at end of day: count scheduled break or flag.
        if ($openBreakOut !== null && $timeOut !== null) {
            $breakMinutes += $context['break_minutes'];
        }

        // Approved leave covering this date.
        $leave = Database::selectOne(
            "SELECT lr.*, lt.name AS type_name, lt.is_paid
             FROM leave_requests lr
             JOIN leave_types lt ON lt.id = lr.leave_type_id
             WHERE lr.employee_id = ? AND lr.status = 'approved' AND lr.start_date <= ? AND lr.end_date >= ?
             LIMIT 1",
            [$employeeId, $workDate, $workDate]
        );

        // Compute worked minutes: pair in/out (handles overnight via UTC diff).
        $workedMinutes = 0;
        $lateMinutes = 0;
        $undertimeMinutes = 0;
        $nightDiffMinutes = 0;
        $overtimeMinutes = 0;

        if ($timeIn !== null && $timeOut !== null) {
            $totalMinutes = (int)round((strtotime($timeOutUtc) - strtotime($timeInUtc)) / 60);
            $workedMinutes = max(0, $totalMinutes - $breakMinutes);
            $nightDiffMinutes = $this->nightDiffMinutes($timeInUtc, $timeOutUtc, $breakMinutes, $ndStart, $ndEnd, $tz);
            // Overtime candidate: minutes beyond the scheduled window (approved
            // OT is granted separately via attendance_adjustments).
            if ($context['is_scheduled'] && $context['scheduled_start'] !== null && $context['scheduled_end'] !== null) {
                $schedMinutes = \App\Helpers\time_diff_minutes($context['scheduled_start'], $context['scheduled_end']);
                $schedMinutes = max(0, $schedMinutes - $context['break_minutes']);
                $overtimeMinutes = max(0, $workedMinutes - $schedMinutes);
            } elseif ($context['is_rest_day'] || $context['is_holiday']) {
                $overtimeMinutes = 0; // rest/holiday work is premium pay, not OT
            }
        }

        // Late / undertime vs schedule.
        if ($context['is_scheduled'] && $context['scheduled_start'] !== null) {
            $grace = $context['grace_minutes'] ?: $graceDefault;
            $schedStartTs = strtotime($workDate . ' ' . $context['scheduled_start'] . ' ' . $tz);
            if ($timeIn !== null) {
                $inTs = strtotime($timeIn . ' ' . $tz);
                $lateMinutes = max(0, (int)floor(($inTs - ($schedStartTs + $grace * 60)) / 60));
                if ($lateMinutes < 0) {
                    $lateMinutes = 0;
                }
            }
            if ($context['scheduled_end'] !== null && $timeOut !== null) {
                $schedEndTs = strtotime($workDate . ' ' . $context['scheduled_end'] . ' ' . $tz);
                if ($context['is_overnight']) {
                    $schedEndTs += 86400;
                }
                $outTs = strtotime($timeOut . ' ' . $tz);
                $ugrace = $context['undertime_grace_minutes'];
                $undertimeMinutes = max(0, (int)floor((($schedEndTs - $ugrace * 60) - $outTs) / 60));
            }
        }

        // Status determination.
        $status = 'INCOMPLETE';
        if ($leave !== null && $timeIn === null) {
            $status = 'ON_LEAVE';
        } elseif ($timeIn === null) {
            if ($context['is_holiday']) {
                $status = 'HOLIDAY';
            } elseif ($context['is_rest_day']) {
                $status = 'REST_DAY';
            } elseif ($this->pastAbsentCutoff($workDate, $context, $tz, $settings)) {
                $status = 'ABSENT';
            } else {
                $status = 'INCOMPLETE';
            }
        } elseif ($context['is_holiday']) {
            $status = $lateMinutes > 0 ? 'LATE' : 'PRESENT';
        } elseif ($context['is_rest_day']) {
            $status = 'PRESENT';
        } elseif ($timeOut === null) {
            $status = 'INCOMPLETE';
        } elseif ($lateMinutes > 0) {
            $status = 'LATE';
        } else {
            $status = 'PRESENT';
        }

        // Exceptions raised for review.
        $exceptions = [];
        if ($timeIn !== null && $timeOut === null && $leave === null) {
            $exceptions[] = ['exception_type' => 'missing_time_out', 'details' => 'Time In recorded without a matching Time Out.'];
        }
        if ($hasOpenBreak && $timeOut === null) {
            $exceptions[] = ['exception_type' => 'unpaired_break', 'details' => 'Break Out recorded without a matching Break In.'];
        }
        $timeInCount = count(array_filter($events, fn($e) => $e['event_type'] === 'TIME_IN'));
        if ($timeInCount > 1) {
            $exceptions[] = ['exception_type' => 'duplicate_time_in', 'details' => $timeInCount . ' time-in events recorded for this work day.'];
        }
        if ($leave !== null && $timeIn !== null) {
            $exceptions[] = ['exception_type' => 'other', 'details' => 'Employee worked on an approved leave day (' . ($leave['type_name'] ?? 'leave') . ').'];
        }
        if ($context['is_rest_day'] && $timeIn !== null) {
            // Rest day work is not an error but is noteworthy for payroll premiums.
            $exceptions[] = ['exception_type' => 'other', 'details' => 'Worked on a rest day - rest day pay premium may apply.'];
        }

        Database::transaction(function () use ($orgId, $employeeId, $workDate, $context, $status, $timeIn, $timeOut, $timeInUtc, $timeOutUtc, $breakMinutes, $workedMinutes, $lateMinutes, $undertimeMinutes, $nightDiffMinutes, $overtimeMinutes, $exceptions, $leave, $reason) {
            $existing = Database::selectOne(
                'SELECT id FROM daily_attendance WHERE organization_id = ? AND employee_id = ? AND work_date = ?',
                [$orgId, $employeeId, $workDate]
            );
            $payload = [
                'schedule_id' => $context['schedule_id'],
                'is_scheduled' => $context['is_scheduled'] ? 1 : 0,
                'scheduled_start' => $context['scheduled_start'],
                'scheduled_end' => $context['scheduled_end'],
                'actual_time_in' => $timeIn,
                'actual_time_out' => $timeOut,
                'actual_time_in_utc' => $timeInUtc,
                'actual_time_out_utc' => $timeOutUtc,
                'break_minutes' => $breakMinutes,
                'worked_minutes' => $workedMinutes,
                'late_minutes' => $lateMinutes,
                'undertime_minutes' => $undertimeMinutes,
                'night_diff_minutes' => $nightDiffMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'status' => $status,
                'is_overnight' => $context['is_overnight'] ? 1 : 0,
                'has_exception' => $exceptions !== [] ? 1 : 0,
                'leave_request_id' => $leave['id'] ?? null,
                'holiday_id' => $context['holiday_id'],
                'computed_at' => now_utc(),
                'recalc_reason' => $reason,
            ];
            if ($existing === null) {
                Database::insert('daily_attendance', array_merge($payload, [
                    'organization_id' => $orgId,
                    'employee_id' => $employeeId,
                    'work_date' => $workDate,
                ]));
            } else {
                Database::update('daily_attendance', $payload, 'id = ?', [$existing['id']]);
            }
        });

        $this->raiseExceptions($orgId, $employeeId, $workDate, $exceptions);

        return Database::selectOne(
            'SELECT * FROM daily_attendance WHERE organization_id = ? AND employee_id = ? AND work_date = ?',
            [$orgId, $employeeId, $workDate]
        );
    }

    /**
     * Night differential minutes: overlap of the work interval with the
     * configured night window (default 22:00-06:00), minus break minutes.
     */
    private function nightDiffMinutes(string $inUtc, string $outUtc, int $breakMinutes, string $ndStart, string $ndEnd, string $tz): int
    {
        $start = strtotime($inUtc . ' UTC');
        $end = strtotime($outUtc . ' UTC');
        if ($end <= $start) {
            return 0;
        }
        $total = 0;
        // Walk hour-ish segments (30-minute resolution is precise enough and cheap).
        for ($t = $start; $t < $end; $t += 1800) {
            $segEnd = min($t + 1800, $end);
            $local = gmdate('H:i:s', $t + $this->tzOffsetSeconds($tz, $t));
            $inWindow = ($ndStart < $ndEnd)
                ? ($local >= $ndStart && $local < $ndEnd)
                : ($local >= $ndStart || $local < $ndEnd);
            if ($inWindow) {
                $total += (int)(($segEnd - $t) / 60);
            }
        }
        return max(0, $total - $breakMinutes);
    }

    private function tzOffsetSeconds(string $tz, int $timestamp): int
    {
        try {
            $dt = new \DateTime('@' . $timestamp);
            $dt->setTimezone(new \DateTimeZone($tz));
            return (int)$dt->format('Z');
        } catch (\Throwable) {
            return 8 * 3600;
        }
    }

    private function pastAbsentCutoff(string $workDate, array $context, string $tz, ?array $settings): bool
    {
        if ($context['scheduled_end'] === null) {
            return false;
        }
        $autoAbsent = (bool)($settings['auto_absent_after_cutoff'] ?? 1);
        if (!$autoAbsent) {
            return false;
        }
        $cutoffTime = $settings['absent_cutoff_time'] ?? null;
        $endTs = strtotime($workDate . ' ' . $context['scheduled_end'] . ' ' . $tz);
        if ($context['is_overnight']) {
            $endTs += 86400;
        }
        if ($cutoffTime !== null && $cutoffTime !== '') {
            $cutoffTs = strtotime($workDate . ' ' . $cutoffTime . ' ' . $tz);
            if ($cutoffTs < strtotime($workDate . ' 12:00 ' . $tz) && $context['is_overnight']) {
                $cutoffTs += 86400;
            }
            $endTs = max($endTs, $cutoffTs);
        }
        return time() >= $endTs;
    }

    private function raiseExceptions(int $orgId, int $employeeId, string $workDate, array $exceptions): void
    {
        foreach ($exceptions as $exception) {
            // Avoid duplicate open exceptions of the same type for the same day.
            $existing = Database::selectOne(
                "SELECT id FROM attendance_exceptions
                 WHERE organization_id = ? AND employee_id = ? AND work_date = ? AND exception_type = ? AND status = 'open'",
                [$orgId, $employeeId, $workDate, $exception['exception_type']]
            );
            if ($existing === null) {
                Database::insert('attendance_exceptions', [
                    'organization_id' => $orgId,
                    'employee_id' => $employeeId,
                    'work_date' => $workDate,
                    'exception_type' => $exception['exception_type'],
                    'details' => $exception['details'],
                    'created_at' => now_utc(),
                ]);
            }
        }
        // Auto-resolve exceptions that no longer apply (e.g. time out was recorded).
        if ($exceptions === []) {
            Database::run(
                "UPDATE attendance_exceptions SET status = 'resolved', resolved_at = ?
                 WHERE organization_id = ? AND employee_id = ? AND work_date = ? AND status = 'open'",
                [now_utc(), $orgId, $employeeId, $workDate]
            );
        }
    }
}
