<?php

declare(strict_types=1);

namespace App\Modules\Organization\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;
use App\Services\Attendance\AttendanceStatsService;

/**
 * Organization overview dashboard - all metrics from real database data.
 */
final class DashboardController extends Controller
{
    public function __construct(private readonly AttendanceStatsService $stats = new AttendanceStatsService())
    {
    }

    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $tz = TenantContext::timezone();
        $today = \App\Helpers\org_today($tz);

        $attendance = $this->stats->todayCounts($orgId, $today);
        $headcount = $this->stats->headcount($orgId);

        $pendingCorrections = (int)Database::scalar(
            'SELECT COUNT(*) FROM attendance_adjustments WHERE organization_id = ? AND status = "pending"',
            [$orgId]
        );
        $openExceptions = (int)Database::scalar(
            'SELECT COUNT(*) FROM attendance_exceptions WHERE organization_id = ? AND status = "open"',
            [$orgId]
        );
        $pendingLeave = (int)Database::scalar(
            'SELECT COUNT(*) FROM leave_requests WHERE organization_id = ? AND status = "pending"',
            [$orgId]
        );

        // Latest payroll summary.
        $latestPayroll = Database::selectOne(
            'SELECT * FROM payroll_periods WHERE organization_id = ? ORDER BY start_date DESC LIMIT 1',
            [$orgId]
        );
        $payrollTotals = null;
        if ($latestPayroll !== null) {
            $payrollTotals = Database::selectOne(
                'SELECT COUNT(*) items, COALESCE(SUM(gross_pay),0) gross, COALESCE(SUM(net_pay),0) net
                 FROM payroll_items WHERE period_id = ?',
                [$latestPayroll['id']]
            );
        }

        // Attendance trend: last 14 days present counts.
        $trend = Database::select(
            "SELECT work_date,
                    SUM(CASE WHEN status IN ('PRESENT','LATE') THEN 1 ELSE 0 END) present,
                    SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) late,
                    SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) absent,
                    SUM(CASE WHEN status = 'ON_LEAVE' THEN 1 ELSE 0 END) on_leave
             FROM daily_attendance
             WHERE organization_id = ? AND work_date > ?
             GROUP BY work_date ORDER BY work_date",
            [$orgId, gmdate('Y-m-d', time() - 14 * 86400)]
        );

        $recentEvents = Database::select(
            'SELECT ae.*, e.first_name, e.last_name, e.employee_number, k.name AS kiosk_name
             FROM attendance_events ae
             JOIN employees e ON e.id = ae.employee_id
             LEFT JOIN attendance_kiosks k ON k.id = ae.kiosk_id
             WHERE ae.organization_id = ?
             ORDER BY ae.event_at_utc DESC LIMIT 12',
            [$orgId]
        );

        $announcements = Database::select(
            'SELECT * FROM announcements WHERE organization_id = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > ?)
             ORDER BY published_at DESC LIMIT 4',
            [$orgId, now_utc()]
        );

        return $this->view('organization.dashboard', [
            'title' => 'Organization Overview',
            'today' => $today,
            'attendance' => $attendance,
            'headcount' => $headcount,
            'pendingCorrections' => $pendingCorrections,
            'openExceptions' => $openExceptions,
            'pendingLeave' => $pendingLeave,
            'latestPayroll' => $latestPayroll,
            'payrollTotals' => $payrollTotals,
            'trend' => $trend,
            'recentEvents' => $recentEvents,
            'announcements' => $announcements,
        ]);
    }
}
