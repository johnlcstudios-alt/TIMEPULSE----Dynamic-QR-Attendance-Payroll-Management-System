<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Core\Database;

/**
 * Aggregated attendance statistics used by dashboards.
 */
final class AttendanceStatsService
{
    /** Today's attendance counts for an organization. */
    public function todayCounts(int $orgId, string $today): array
    {
        $row = Database::selectOne(
            "SELECT
                SUM(CASE WHEN status IN ('PRESENT','LATE') THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN status = 'ON_LEAVE' THEN 1 ELSE 0 END) AS on_leave,
                SUM(CASE WHEN status = 'INCOMPLETE' THEN 1 ELSE 0 END) AS incomplete,
                SUM(CASE WHEN status = 'FOR_REVIEW' THEN 1 ELSE 0 END) AS for_review,
                SUM(CASE WHEN status = 'HOLIDAY' THEN 1 ELSE 0 END) AS holiday,
                SUM(CASE WHEN status = 'REST_DAY' THEN 1 ELSE 0 END) AS rest_day,
                COUNT(*) AS total
             FROM daily_attendance
             WHERE organization_id = ? AND work_date = ?",
            [$orgId, $today]
        ) ?? [];

        // Employees currently clocked in (time in without time out today or yesterday overnight).
        $clockedIn = (int)Database::scalar(
            "SELECT COUNT(*) FROM daily_attendance
             WHERE organization_id = ? AND work_date IN (?, ?)
               AND actual_time_in IS NOT NULL AND actual_time_out IS NULL",
            [$orgId, $today, gmdate('Y-m-d', strtotime($today . ' -1 day'))]
        );

        $row['clocked_in'] = $clockedIn;
        foreach (['present', 'late', 'absent', 'on_leave', 'incomplete', 'for_review', 'holiday', 'rest_day', 'total'] as $key) {
            $row[$key] = (int)($row[$key] ?? 0);
        }
        return $row;
    }

    public function headcount(int $orgId): array
    {
        return [
            'total' => (int)Database::scalar('SELECT COUNT(*) FROM employees WHERE organization_id = ? AND status = "active"', [$orgId]),
            'departments' => (int)Database::scalar('SELECT COUNT(*) FROM departments WHERE organization_id = ? AND deleted_at IS NULL AND status = "active"', [$orgId]),
            'positions' => (int)Database::scalar('SELECT COUNT(*) FROM positions WHERE organization_id = ? AND deleted_at IS NULL AND status = "active"', [$orgId]),
            'kiosks' => (int)Database::scalar('SELECT COUNT(*) FROM attendance_kiosks WHERE organization_id = ? AND status = "active"', [$orgId]),
        ];
    }
}
