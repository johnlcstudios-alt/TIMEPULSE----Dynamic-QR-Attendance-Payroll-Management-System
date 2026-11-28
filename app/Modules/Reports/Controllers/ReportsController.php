<?php

declare(strict_types=1);

namespace App\Modules\Reports\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;

/**
 * Database-driven reports with CSV and print-friendly HTML exports.
 * Every query is tenant-scoped; exports enforce the same permissions.
 */
final class ReportsController extends Controller
{
    private const REPORTS = [
        'attendance-daily' => ['Daily Attendance Report', 'attendance'],
        'attendance-monthly' => ['Monthly Attendance Report', 'attendance'],
        'attendance-employee' => ['Employee Attendance History', 'attendance'],
        'late-absence' => ['Late & Absence Report', 'attendance'],
        'incomplete-attendance' => ['Incomplete Attendance Report', 'attendance'],
        'overtime' => ['Overtime Report', 'attendance'],
        'timesheet' => ['Timesheet Report', 'timesheets'],
        'department-attendance' => ['Department Attendance Summary', 'attendance'],
        'employee-directory' => ['Employee Directory', 'hr'],
        'leave' => ['Leave Report', 'leave'],
        'payroll-register' => ['Payroll Register', 'payroll'],
        'payroll-summary' => ['Payroll Summary', 'payroll'],
        'payslip-history' => ['Payslip History', 'payroll'],
        'deductions' => ['Employee Deduction Report', 'payroll'],
        'employer-contributions' => ['Employer Contribution Report', 'payroll'],
        'adjustments' => ['Payroll Adjustment Report', 'payroll'],
        'audit' => ['Audit Trail Report', 'system'],
    ];

    public function index(Request $request): Response
    {
        return $this->view('organization.reports.index', [
            'title' => 'Reports',
            'reports' => self::REPORTS,
        ]);
    }

    public function show(Request $request): Response
    {
        $orgId = $this->orgId();
        $report = (string)$request->route['report'];
        if (!isset(self::REPORTS[$report])) {
            $this->notFound('report');
        }
        [$title, $module] = self::REPORTS[$report];
        $filters = $this->filters($request);
        $result = $this->runReport($orgId, $report, $filters);

        return $this->view('organization.reports.show', [
            'title' => $title,
            'report' => $report,
            'reportTitle' => $title,
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'totals' => $result['totals'] ?? null,
            'filters' => $filters,
            'currency' => TenantContext::currency(),
            'departments' => $this->departments($orgId),
            'employees' => $this->employees($orgId),
            'periods' => $this->payrollPeriods($orgId),
        ]);
    }

    public function export(Request $request): Response
    {
        $orgId = $this->orgId();
        $report = (string)$request->route['report'];
        $format = (string)$request->route['format'];
        if (!isset(self::REPORTS[$report]) || !in_array($format, ['csv', 'pdf'], true)) {
            $this->notFound('report');
        }
        [$title, $module] = self::REPORTS[$report];
        $filters = $this->filters($request);
        $result = $this->runReport($orgId, $report, $filters);

        Audit::record('report_exported', 'reports', 'report', null, null, ['report' => $report, 'format' => $format]);

        if ($format === 'csv') {
            return $this->csv($title, $result['columns'], $result['rows']);
        }
        return $this->printablePdf($title, $result['columns'], $result['rows'], $filters);
    }

    // ------------------------------------------------------------------
    // Report implementations
    // ------------------------------------------------------------------

    private function runReport(int $orgId, string $report, array $filters): array
    {
        $tz = TenantContext::timezone();
        $currency = TenantContext::currency();

        switch ($report) {
            case 'attendance-daily':
                return $this->query(
                    "SELECT da.work_date AS `Date`, e.employee_number AS `Employee No`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            d.name AS `Department`, da.scheduled_start AS `Scheduled In`, da.scheduled_end AS `Scheduled Out`,
                            da.actual_time_in AS `Time In`, da.actual_time_out AS `Time Out`,
                            da.worked_minutes AS `Worked (min)`, da.late_minutes AS `Late (min)`, da.undertime_minutes AS `Undertime (min)`,
                            da.status AS `Status`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     LEFT JOIN departments d ON d.id = er.department_id
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ? {$this->deptFilter($filters)} {$this->empFilter($filters)} {$this->statusFilter($filters)}
                     ORDER BY da.work_date DESC, e.last_name LIMIT 2000",
                    array_merge([$orgId, $filters['from'], $filters['to']], $this->deptParams($filters), $this->empParams($filters), $this->statusParams($filters))
                );

            case 'attendance-monthly':
                return $this->query(
                    "SELECT SUBSTRING(da.work_date, 1, 7) AS `Month`, e.employee_number AS `Employee No`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            SUM(CASE WHEN da.status IN ('PRESENT','LATE') THEN 1 ELSE 0 END) AS `Days Present`,
                            SUM(CASE WHEN da.status = 'LATE' THEN 1 ELSE 0 END) AS `Days Late`,
                            SUM(CASE WHEN da.status = 'ABSENT' THEN 1 ELSE 0 END) AS `Days Absent`,
                            SUM(CASE WHEN da.status = 'ON_LEAVE' THEN 1 ELSE 0 END) AS `Days On Leave`,
                            SUM(da.worked_minutes) AS `Total Worked (min)`,
                            SUM(da.late_minutes) AS `Total Late (min)`, SUM(da.undertime_minutes) AS `Total Undertime (min)`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ? {$this->deptFilter($filters)}
                     GROUP BY SUBSTRING(da.work_date, 1, 7), e.id
                     ORDER BY `Month` DESC, e.last_name LIMIT 2000",
                    array_merge([$orgId, $filters['from'], $filters['to']], $this->deptParams($filters))
                );

            case 'attendance-employee':
                return $this->query(
                    "SELECT da.work_date AS `Date`, e.employee_number AS `Employee No`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            da.actual_time_in AS `Time In`, da.actual_time_out AS `Time Out`,
                            da.worked_minutes AS `Worked (min)`, da.status AS `Status`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ? {$this->empFilter($filters)}
                     ORDER BY e.last_name, da.work_date LIMIT 2000",
                    array_merge([$orgId, $filters['from'], $filters['to']], $this->empParams($filters))
                );

            case 'late-absence':
                return $this->query(
                    "SELECT da.work_date AS `Date`, e.employee_number AS `Employee No`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`, d.name AS `Department`,
                            da.actual_time_in AS `Time In`, da.late_minutes AS `Late (min)`, da.status AS `Status`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     LEFT JOIN departments d ON d.id = er.department_id
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ? AND (da.status = 'ABSENT' OR da.late_minutes > 0) {$this->deptFilter($filters)}
                     ORDER BY da.work_date DESC LIMIT 2000",
                    array_merge([$orgId, $filters['from'], $filters['to']], $this->deptParams($filters))
                );

            case 'incomplete-attendance':
                return $this->query(
                    "SELECT da.work_date AS `Date`, e.employee_number AS `Employee No`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            da.actual_time_in AS `Time In`, da.actual_time_out AS `Time Out`, da.status AS `Status`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ? AND da.status = 'INCOMPLETE'
                     ORDER BY da.work_date DESC LIMIT 2000",
                    [$orgId, $filters['from'], $filters['to']]
                );

            case 'overtime':
                return $this->query(
                    "SELECT te.id AS `Entry ID`, tp.name AS `Period`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`, e.employee_number AS `Employee No`,
                            te.overtime_minutes AS `OT (min)`, te.night_diff_minutes AS `ND (min)`,
                            te.holiday_regular_minutes AS `Reg Holiday (min)`, te.rest_day_minutes AS `Rest Day (min)`,
                            te.status AS `Timesheet Status`
                     FROM timesheet_entries te
                     JOIN timesheet_periods tp ON tp.id = te.period_id
                     JOIN employees e ON e.id = te.employee_id
                     WHERE te.organization_id = ? AND te.version = (SELECT COALESCE(MAX(version),0) FROM timesheet_entries te2 WHERE te2.period_id = te.period_id AND te2.employee_id = te.employee_id)
                       AND (te.overtime_minutes > 0 OR te.night_diff_minutes > 0 OR te.holiday_regular_minutes > 0 OR te.rest_day_minutes > 0)
                     ORDER BY tp.start_date DESC LIMIT 2000",
                    [$orgId]
                );

            case 'timesheet':
                return $this->query(
                    "SELECT tp.name AS `Period`, tp.start_date AS `Start`, tp.end_date AS `End`,
                            CONCAT(e.first_name, ' ', e.last_name) AS `Employee`, e.employee_number AS `Employee No`,
                            te.days_present AS `Present`, te.days_absent AS `Absent`,
                            te.regular_minutes AS `Regular (min)`, te.overtime_minutes AS `OT (min)`,
                            te.late_minutes AS `Late (min)`, te.status AS `Status`
                     FROM timesheet_entries te
                     JOIN timesheet_periods tp ON tp.id = te.period_id
                     JOIN employees e ON e.id = te.employee_id
                     WHERE te.organization_id = ? AND te.version = (SELECT COALESCE(MAX(version),0) FROM timesheet_entries te2 WHERE te2.period_id = te.period_id AND te2.employee_id = te.employee_id)
                     ORDER BY tp.start_date DESC, e.last_name LIMIT 2000",
                    [$orgId]
                );

            case 'department-attendance':
                return $this->query(
                    "SELECT d.name AS `Department`,
                            SUM(CASE WHEN da.status IN ('PRESENT','LATE') THEN 1 ELSE 0 END) AS `Present Days`,
                            SUM(CASE WHEN da.status = 'LATE' THEN 1 ELSE 0 END) AS `Late Days`,
                            SUM(CASE WHEN da.status = 'ABSENT' THEN 1 ELSE 0 END) AS `Absent Days`,
                            SUM(CASE WHEN da.status = 'ON_LEAVE' THEN 1 ELSE 0 END) AS `Leave Days`,
                            SUM(da.worked_minutes) AS `Total Worked (min)`
                     FROM daily_attendance da
                     JOIN employees e ON e.id = da.employee_id
                     JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     JOIN departments d ON d.id = er.department_id
                     WHERE da.organization_id = ? AND da.work_date BETWEEN ? AND ?
                     GROUP BY d.id ORDER BY `Total Worked (min)` DESC LIMIT 500",
                    [$orgId, $filters['from'], $filters['to']]
                );

            case 'employee-directory':
                return $this->query(
                    "SELECT e.employee_number AS `Employee No`, CONCAT(e.first_name, ' ', e.last_name) AS `Name`,
                            d.name AS `Department`, p.name AS `Position`, er.employment_type AS `Type`,
                            er.start_date AS `Start Date`, e.email AS `Email`, e.contact_number AS `Contact`,
                            e.status AS `Status`
                     FROM employees e
                     LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     LEFT JOIN departments d ON d.id = er.department_id
                     LEFT JOIN positions p ON p.id = er.position_id
                     WHERE e.organization_id = ? {$this->empStatusFilter($filters)}
                     ORDER BY e.employee_number LIMIT 2000",
                    array_merge([$orgId], $this->empStatusParams($filters))
                );

            case 'leave':
                return $this->query(
                    "SELECT lr.start_date AS `From`, lr.end_date AS `To`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            e.employee_number AS `Employee No`, lt.name AS `Leave Type`, lt.is_paid AS `Paid`,
                            lr.days AS `Days`, lr.status AS `Status`, lr.decision_notes AS `Notes`
                     FROM leave_requests lr
                     JOIN employees e ON e.id = lr.employee_id
                     JOIN leave_types lt ON lt.id = lr.leave_type_id
                     WHERE lr.organization_id = ? AND lr.start_date <= ? AND lr.end_date >= ?
                     ORDER BY lr.start_date DESC LIMIT 2000",
                    [$orgId, $filters['to'], $filters['from']]
                );

            case 'payroll-register':
                $periodWhere = '';
                $periodParams = [];
                if ($filters['period'] > 0) {
                    $periodWhere = ' AND pp.id = ?';
                    $periodParams = [$filters['period']];
                }
                return $this->query(
                    "SELECT pp.name AS `Period`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            e.employee_number AS `Employee No`, d.name AS `Department`,
                            pi.gross_pay AS `Gross`, pi.total_deductions AS `Deductions`, pi.net_pay AS `Net`,
                            pi.employer_total AS `Employer Cost`, pi.status AS `Status`
                     FROM payroll_items pi
                     JOIN employees e ON e.id = pi.employee_id
                     JOIN payroll_periods pp ON pp.id = pi.period_id
                     LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
                     LEFT JOIN departments d ON d.id = er.department_id
                     WHERE pi.organization_id = ? {$periodWhere}
                     ORDER BY pp.start_date DESC, e.last_name LIMIT 2000",
                    array_merge([$orgId], $periodParams)
                );

            case 'payroll-summary':
                return $this->query(
                    "SELECT pp.name AS `Period`, pp.start_date AS `Start`, pp.end_date AS `End`, pp.status AS `Status`,
                            COUNT(pi.id) AS `Employees`, SUM(pi.gross_pay) AS `Total Gross`,
                            SUM(pi.total_deductions) AS `Total Deductions`, SUM(pi.net_pay) AS `Total Net`,
                            SUM(pi.employer_total) AS `Total Employer Cost`
                     FROM payroll_periods pp
                     LEFT JOIN payroll_items pi ON pi.period_id = pp.id
                     WHERE pp.organization_id = ?
                     GROUP BY pp.id ORDER BY pp.start_date DESC LIMIT 500",
                    [$orgId]
                );

            case 'payslip-history':
                return $this->query(
                    "SELECT ps.payslip_number AS `Payslip No`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            e.employee_number AS `Employee No`, pp.name AS `Period`, pp.pay_date AS `Pay Date`,
                            pi.gross_pay AS `Gross`, pi.net_pay AS `Net`, ps.published_at AS `Published`,
                            ps.downloaded_count AS `Downloads`
                     FROM payslips ps
                     JOIN payroll_items pi ON pi.id = ps.payroll_item_id
                     JOIN employees e ON e.id = pi.employee_id
                     JOIN payroll_periods pp ON pp.id = pi.period_id
                     WHERE ps.organization_id = ?
                     ORDER BY ps.published_at DESC LIMIT 2000",
                    [$orgId]
                );

            case 'deductions':
                return $this->query(
                    "SELECT pp.name AS `Period`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            e.employee_number AS `Employee No`,
                            SUM(CASE WHEN pd.code = 'SSS_EE' THEN pd.amount ELSE 0 END) AS `SSS`,
                            SUM(CASE WHEN pd.code = 'PH_EE' THEN pd.amount ELSE 0 END) AS `PhilHealth`,
                            SUM(CASE WHEN pd.code = 'PBI_EE' THEN pd.amount ELSE 0 END) AS `Pag-IBIG`,
                            SUM(CASE WHEN pd.code = 'TAX' THEN pd.amount ELSE 0 END) AS `Withholding Tax`,
                            SUM(CASE WHEN pd.code LIKE 'LOAN_%' THEN pd.amount ELSE 0 END) AS `Loans`,
                            SUM(CASE WHEN pd.share = 'employee' AND pd.code NOT IN ('SSS_EE','PH_EE','PBI_EE','TAX') AND pd.code NOT LIKE 'LOAN_%' THEN pd.amount ELSE 0 END) AS `Other`,
                            SUM(CASE WHEN pd.share = 'employee' THEN pd.amount ELSE 0 END) AS `Total`
                     FROM payroll_deduction_lines pd
                     JOIN payroll_items pi ON pi.id = pd.payroll_item_id
                     JOIN employees e ON e.id = pi.employee_id
                     JOIN payroll_periods pp ON pp.id = pi.period_id
                     WHERE pi.organization_id = ?
                     GROUP BY pi.id ORDER BY pp.start_date DESC, e.last_name LIMIT 2000",
                    [$orgId]
                );

            case 'employer-contributions':
                return $this->query(
                    "SELECT pp.name AS `Period`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            e.employee_number AS `Employee No`,
                            SUM(CASE WHEN pd.code = 'SSS_ER' THEN pd.amount ELSE 0 END) AS `SSS`,
                            SUM(CASE WHEN pd.code = 'PH_ER' THEN pd.amount ELSE 0 END) AS `PhilHealth`,
                            SUM(CASE WHEN pd.code = 'PBI_ER' THEN pd.amount ELSE 0 END) AS `Pag-IBIG`,
                            SUM(pd.amount) AS `Total Employer Cost`
                     FROM payroll_deduction_lines pd
                     JOIN payroll_items pi ON pi.id = pd.payroll_item_id
                     JOIN employees e ON e.id = pi.employee_id
                     JOIN payroll_periods pp ON pp.id = pi.period_id
                     WHERE pi.organization_id = ? AND pd.share = 'employer'
                     GROUP BY pi.id ORDER BY pp.start_date DESC, e.last_name LIMIT 2000",
                    [$orgId]
                );

            case 'adjustments':
                return $this->query(
                    "SELECT pa.created_at AS `Requested`, CONCAT(e.first_name, ' ', e.last_name) AS `Employee`,
                            pa.adjustment_type AS `Type`, pa.amount AS `Amount`, pa.reason AS `Reason`,
                            pa.status AS `Status`
                     FROM payroll_adjustments pa
                     JOIN employees e ON e.id = pa.employee_id
                     WHERE pa.organization_id = ?
                     ORDER BY pa.created_at DESC LIMIT 2000",
                    [$orgId]
                );

            case 'audit':
                return $this->query(
                    "SELECT a.created_at AS `When`, COALESCE(u.name, CONCAT('Kiosk #', a.kiosk_id), a.actor_type) AS `Actor`,
                            a.action AS `Action`, a.module AS `Module`,
                            CONCAT(COALESCE(a.entity_type, '-'), COALESCE(CONCAT(' #', a.entity_id), '')) AS `Entity`,
                            a.ip_address AS `IP`
                     FROM audit_logs a
                     LEFT JOIN users u ON u.id = a.user_id
                     WHERE a.organization_id = ?
                     ORDER BY a.id DESC LIMIT 3000",
                    [$orgId]
                );

            default:
                return ['columns' => [], 'rows' => []];
        }
    }

    private function query(string $sql, array $params): array
    {
        $rows = Database::select($sql, $params);
        $columns = [];
        if ($rows !== []) {
            $columns = array_keys($rows[0]);
        }
        // Format minutes columns for display.
        $formatted = [];
        foreach ($rows as $row) {
            $out = [];
            foreach ($row as $key => $value) {
                if (str_contains($key, '(min)') && $value !== null) {
                    $out[$key] = \App\Helpers\fmt_minutes((int)$value);
                } else {
                    $out[$key] = $value;
                }
            }
            $formatted[] = $out;
        }
        return ['columns' => $columns, 'rows' => $formatted];
    }

    // ------------------------------------------------------------------
    // Filters & exports
    // ------------------------------------------------------------------

    private function filters(Request $request): array
    {
        $tz = TenantContext::timezone();
        $today = \App\Helpers\org_today($tz);
        $from = \App\Helpers\parse_date((string)$request->input('from', ''));
        $to = \App\Helpers\parse_date((string)$request->input('to', ''));
        return [
            'from' => $from ?? gmdate('Y-m-01', time()),
            'to' => $to ?? $today,
            'department' => $request->int('department', 0),
            'employee' => $request->int('employee', 0),
            'status' => trim((string)$request->input('status', '')),
            'employment_status' => trim((string)$request->input('employment_status', '')),
            'period' => $request->int('period', 0),
        ];
    }

    private function deptFilter(array $f): string
    {
        return $f['department'] > 0 ? ' AND er.department_id = ?' : '';
    }

    private function deptParams(array $f): array
    {
        return $f['department'] > 0 ? [$f['department']] : [];
    }

    private function empFilter(array $f): string
    {
        return $f['employee'] > 0 ? ' AND e.id = ?' : '';
    }

    private function empParams(array $f): array
    {
        return $f['employee'] > 0 ? [$f['employee']] : [];
    }

    private function statusFilter(array $f): string
    {
        $statuses = ['PRESENT', 'LATE', 'ABSENT', 'ON_LEAVE', 'REST_DAY', 'HOLIDAY', 'INCOMPLETE', 'FOR_REVIEW'];
        return in_array($f['status'], $statuses, true) ? ' AND da.status = ?' : '';
    }

    private function statusParams(array $f): array
    {
        return in_array($f['status'], ['PRESENT', 'LATE', 'ABSENT', 'ON_LEAVE', 'REST_DAY', 'HOLIDAY', 'INCOMPLETE', 'FOR_REVIEW'], true) ? [$f['status']] : [];
    }

    private function empStatusFilter(array $f): string
    {
        return in_array($f['employment_status'], ['active', 'archived'], true) ? ' AND e.status = ?' : '';
    }

    private function empStatusParams(array $f): array
    {
        return in_array($f['employment_status'], ['active', 'archived'], true) ? [$f['employment_status']] : [];
    }

    private function csv(string $title, array $columns, array $rows): Response
    {
        $fh = fopen('php://temp', 'r+');
        // UTF-8 BOM for Excel compatibility.
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $columns, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($fh, array_map(fn($v) => (string)($v ?? ''), array_values($row)), ',', '"', '\\');
        }
        rewind($fh);
        $content = stream_get_contents($fh);
        fclose($fh);
        $filename = preg_replace('/[^A-Za-z0-9]+/', '_', strtolower($title)) . '_' . gmdate('Ymd_His') . '.csv';
        return Response::download($content, $filename, 'text/csv; charset=UTF-8');
    }

    private function printablePdf(string $title, array $columns, array $rows, array $filters): Response
    {
        $esc = static fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
        $head = implode('', array_map(fn($c) => '<th>' . $esc($c) . '</th>', $columns));
        $body = '';
        foreach (array_slice($rows, 0, 800) as $row) {
            $body .= '<tr>' . implode('', array_map(fn($v) => '<td>' . $esc($v) . '</td>', array_values($row))) . '</tr>';
        }
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
            body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1e293b; }
            h1 { font-size: 15px; margin: 0 0 2px; } .sub { color: #64748b; font-size: 9px; margin-bottom: 10px; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #eef2ff; color: #312e81; text-align: left; padding: 5px 6px; font-size: 8.5px; text-transform: uppercase; border: 0.5px solid #c7d2fe; }
            td { padding: 4px 6px; border: 0.5px solid #e2e8f0; }
            tr:nth-child(even) td { background: #f8fafc; }
        </style></head><body>
        <h1>TIMEPULSE — ' . $esc($title) . '</h1>
        <div class="sub">' . $esc(TenantContext::organization()['name'] ?? '') . ' · ' . $esc($filters['from']) . ' to ' . $esc($filters['to']) . ' · ' . count($rows) . ' rows · generated ' . $esc(gmdate('M j, Y H:i')) . ' UTC</div>
        <table><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>
        </body></html>';

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('a4', 'landscape');
        $dompdf->render();
        $filename = preg_replace('/[^A-Za-z0-9]+/', '_', strtolower($title)) . '_' . gmdate('Ymd_His') . '.pdf';
        return Response::download($dompdf->output(), $filename, 'application/pdf');
    }

    private function departments(int $orgId): array
    {
        return Database::select('SELECT id, name FROM departments WHERE organization_id = ? AND deleted_at IS NULL ORDER BY name', [$orgId]);
    }

    private function employees(int $orgId): array
    {
        return Database::select("SELECT id, CONCAT(last_name, ', ', first_name, ' (', employee_number, ')') AS label FROM employees WHERE organization_id = ? AND status = 'active' ORDER BY last_name", [$orgId]);
    }

    private function payrollPeriods(int $orgId): array
    {
        return Database::select('SELECT id, name FROM payroll_periods WHERE organization_id = ? ORDER BY start_date DESC LIMIT 24', [$orgId]);
    }
}
