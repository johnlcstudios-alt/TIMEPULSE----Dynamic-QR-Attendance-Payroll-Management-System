<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Core\Database;

/**
 * Resolves the applicable schedule for an employee on a given work date,
 * including effective-dated assignments, holidays and schedule exceptions.
 */
final class ScheduleResolver
{
    /**
     * Resolve schedule context for an employee and work date.
     *
     * @return array{
     *   is_scheduled: bool, schedule_id: ?int, scheduled_start: ?string, scheduled_end: ?string,
     *   break_minutes: int, is_overnight: bool, grace_minutes: int, undertime_grace_minutes: int,
     *   is_holiday: bool, holiday_id: ?int, holiday_type: ?string, holiday_name: ?string,
     *   is_rest_day: bool, exception: ?array
     * }
     */
    public function resolve(int $orgId, int $employeeId, string $workDate): array
    {
        $context = [
            'is_scheduled' => false,
            'schedule_id' => null,
            'scheduled_start' => null,
            'scheduled_end' => null,
            'break_minutes' => 0,
            'is_overnight' => false,
            'grace_minutes' => 5,
            'undertime_grace_minutes' => 5,
            'is_holiday' => false,
            'holiday_id' => null,
            'holiday_type' => null,
            'holiday_name' => null,
            'is_rest_day' => false,
            'exception' => null,
        ];

        // Holiday check first (org-level).
        $holiday = Database::selectOne(
            'SELECT * FROM holidays WHERE organization_id = ? AND holiday_date = ?',
            [$orgId, $workDate]
        );
        if ($holiday !== null) {
            $context['is_holiday'] = true;
            $context['holiday_id'] = (int)$holiday['id'];
            $context['holiday_type'] = $holiday['holiday_type'];
            $context['holiday_name'] = $holiday['name'];
        }

        // Schedule exception (temporary change) wins over the recurring schedule.
        $exception = Database::selectOne(
            'SELECT * FROM schedule_exceptions WHERE organization_id = ? AND employee_id = ? AND exception_date = ?',
            [$orgId, $employeeId, $workDate]
        );
        if ($exception !== null) {
            $context['exception'] = $exception;
            $context['is_scheduled'] = (int)$exception['is_working_day'] === 1;
            $context['scheduled_start'] = $exception['shift_start'];
            $context['scheduled_end'] = $exception['shift_end'];
            $context['schedule_id'] = $exception['schedule_id'] !== null ? (int)$exception['schedule_id'] : null;
            if ($context['is_scheduled']) {
                $context['is_overnight'] = $context['scheduled_start'] !== null
                    && $context['scheduled_end'] !== null
                    && strtotime($context['scheduled_end']) <= strtotime($context['scheduled_start']);
                if ($context['schedule_id'] !== null) {
                    $grace = Database::selectOne('SELECT grace_minutes, undertime_grace_minutes FROM work_schedules WHERE id = ?', [$context['schedule_id']]);
                    if ($grace !== null) {
                        $context['grace_minutes'] = (int)$grace['grace_minutes'];
                        $context['undertime_grace_minutes'] = (int)$grace['undertime_grace_minutes'];
                    }
                }
            }
            return $context;
        }

        // Effective-dated assignment.
        $assignment = Database::selectOne(
            'SELECT esa.*, ws.grace_minutes, ws.undertime_grace_minutes
             FROM employee_schedule_assignments esa
             JOIN work_schedules ws ON ws.id = esa.schedule_id
             WHERE esa.employee_id = ? AND esa.is_current = 1 AND esa.effective_from <= ?
               AND (esa.effective_to IS NULL OR esa.effective_to >= ?)
             ORDER BY esa.effective_from DESC LIMIT 1',
            [$employeeId, $workDate, $workDate]
        );
        if ($assignment === null) {
            // No schedule assigned at all: treat as rest day unless holiday.
            $context['is_rest_day'] = true;
            return $context;
        }

        $dayOfWeek = (int)(new \DateTime($workDate))->format('w');
        $day = Database::selectOne(
            'SELECT * FROM work_schedule_days WHERE schedule_id = ? AND day_of_week = ?',
            [(int)$assignment['schedule_id'], $dayOfWeek]
        );
        if ($day === null || (int)$day['is_working_day'] !== 1) {
            $context['is_rest_day'] = true;
            $context['schedule_id'] = (int)$assignment['schedule_id'];
            $context['grace_minutes'] = (int)$assignment['grace_minutes'];
            $context['undertime_grace_minutes'] = (int)$assignment['undertime_grace_minutes'];
            return $context;
        }

        $context['is_scheduled'] = true;
        $context['schedule_id'] = (int)$assignment['schedule_id'];
        $context['scheduled_start'] = $day['shift_start'];
        $context['scheduled_end'] = $day['shift_end'];
        $context['break_minutes'] = (int)$day['break_minutes'];
        $context['grace_minutes'] = (int)$assignment['grace_minutes'];
        $context['undertime_grace_minutes'] = (int)$assignment['undertime_grace_minutes'];
        $context['is_overnight'] = strtotime($day['shift_end']) <= strtotime($day['shift_start']);
        return $context;
    }

    /**
     * Determine the work_date an event at $localDateTime belongs to.
     * Handles overnight shifts crossing midnight.
     */
    public function resolveWorkDate(int $orgId, int $employeeId, string $localDateTime, string $eventType): string
    {
        $localDate = substr($localDateTime, 0, 10);
        $localTime = substr($localDateTime, 11, 8);
        $nightCutoff = '05:00:00';

        if ($eventType === 'TIME_IN') {
            // Early-morning time-in may belong to yesterday's overnight shift.
            if ($localTime < $nightCutoff) {
                $yesterday = gmdate('Y-m-d', strtotime($localDate . ' -1 day'));
                $yesterdayContext = $this->resolve($orgId, $employeeId, $yesterday);
                if ($yesterdayContext['is_scheduled']
                    && $yesterdayContext['is_overnight']
                    && $yesterdayContext['scheduled_start'] !== null
                    && strtotime($yesterdayContext['scheduled_start']) >= strtotime('18:00')) {
                    return $yesterday;
                }
            }
            return $localDate;
        }

        // Non-time-in events attach to the open shift's work_date when one exists.
        $open = Database::selectOne(
            "SELECT work_date FROM daily_attendance
             WHERE employee_id = ? AND actual_time_in IS NOT NULL AND actual_time_out IS NULL
             ORDER BY work_date DESC LIMIT 1",
            [$employeeId]
        );
        if ($open !== null) {
            return (string)$open['work_date'];
        }
        return $localDate;
    }
}
