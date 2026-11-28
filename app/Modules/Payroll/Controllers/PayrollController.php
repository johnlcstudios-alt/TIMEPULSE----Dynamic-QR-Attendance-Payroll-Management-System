<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Services\Payroll\PayrollService;

/**
 * Payroll periods, batches, rules and loans (organization portal).
 */
final class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payroll = new PayrollService())
    {
    }

    public function periods(Request $request): Response
    {
        $orgId = $this->orgId();
        $periods = Database::select(
            "SELECT pp.*,
                (SELECT COUNT(*) FROM payroll_items pi WHERE pi.period_id = pp.id) AS items_count,
                (SELECT COALESCE(SUM(pi.net_pay),0) FROM payroll_items pi WHERE pi.period_id = pp.id) AS net_total
             FROM payroll_periods pp
             WHERE pp.organization_id = ?
             ORDER BY pp.start_date DESC LIMIT 60",
            [$orgId]
        );
        $timesheetPeriods = Database::select(
            "SELECT id, name, start_date, end_date, status FROM timesheet_periods
             WHERE organization_id = ? AND status IN ('approved','locked','open','for_approval')
             ORDER BY start_date DESC LIMIT 20",
            [$orgId]
        );
        return $this->view('organization.payroll.periods', [
            'title' => 'Payroll Periods',
            'periods' => $periods,
            'timesheetPeriods' => $timesheetPeriods,
            'canManage' => \App\Core\Auth::can('payroll.manage_periods'),
            'canProcess' => \App\Core\Auth::can('payroll.process'),
            'canApprove' => \App\Core\Auth::can('payroll.approve'),
            'canPublish' => \App\Core\Auth::can('payslips.publish'),
        ]);
    }

    public function createPeriod(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'pay_date' => 'date',
            'cutoff_type' => 'required|in:semi_monthly,monthly,weekly,bi_weekly,custom',
            'timesheet_period_id' => 'integer',
        ], ['name' => 'Period name', 'start_date' => 'Start date', 'end_date' => 'End date']);

        $id = $this->payroll->createPeriod($orgId, $data, \App\Core\Auth::id());
        return $this->withSuccess('Payroll period created.', '/organization/payroll/periods/' . $id);
    }

    public function showPeriod(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $period = $this->fetchPeriod($orgId, $id);
        $batch = Database::selectOne(
            'SELECT * FROM payroll_batches WHERE period_id = ? ORDER BY id DESC LIMIT 1',
            [$id]
        );
        $items = $batch === null ? [] : Database::select(
            'SELECT pi.*, e.first_name, e.last_name, e.employee_number, d.name AS department_name
             FROM payroll_items pi
             JOIN employees e ON e.id = pi.employee_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             WHERE pi.batch_id = ?
             ORDER BY e.last_name, e.first_name',
            [$batch['id']]
        );
        $totals = $batch === null ? null : [
            'gross' => Money::of($batch['total_gross']),
            'deductions' => Money::of($batch['total_deductions']),
            'net' => Money::of($batch['total_net']),
            'employer' => Money::of($batch['total_employer_cost']),
        ];
        return $this->view('organization.payroll.show', [
            'title' => $period['name'],
            'period' => $period,
            'batch' => $batch,
            'items' => $items,
            'totals' => $totals,
            'currency' => \App\Core\TenantContext::currency(),
            'canProcess' => \App\Core\Auth::can('payroll.process'),
            'canApprove' => \App\Core\Auth::can('payroll.approve'),
            'canPublish' => \App\Core\Auth::can('payslips.publish'),
        ]);
    }

    public function process(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $result = $this->payroll->process($orgId, $id, \App\Core\Auth::id());
        $message = 'Payroll processed: ' . $result['items'] . ' employee item(s).';
        if ($result['anomalies'] > 0) {
            $message .= ' ' . $result['anomalies'] . ' item(s) flagged for review.';
        }
        return $this->withSuccess($message, '/organization/payroll/periods/' . $id);
    }

    public function submitForApproval(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->payroll->submitForApproval($orgId, $id, \App\Core\Auth::id());
        return $this->withSuccess('Payroll submitted for approval.', '/organization/payroll/periods/' . $id);
    }

    public function approve(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->payroll->approve($orgId, $id, \App\Core\Auth::id());
        return $this->withSuccess('Payroll approved. You can now lock the batch.', '/organization/payroll/periods/' . $id);
    }

    public function lock(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $this->payroll->lock($orgId, $id, \App\Core\Auth::id());
        return $this->withSuccess('Payroll batch locked. Loan installments have been applied.', '/organization/payroll/periods/' . $id);
    }

    public function publish(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $count = $this->payroll->publish($orgId, $id, \App\Core\Auth::id());
        return $this->withSuccess("{$count} payslip(s) published. Employees can now view and download them.", '/organization/payroll/periods/' . $id);
    }

    public function cancel(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $this->fetchPeriod($orgId, $id);
        $reason = trim((string)$request->input('reason', '')) ?: 'Cancelled by administrator';
        $this->payroll->cancel($orgId, $id, \App\Core\Auth::id(), $reason);
        return $this->withSuccess('Payroll period cancelled.', '/organization/payroll/periods');
    }

    public function showItem(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $item = Database::selectOne(
            'SELECT pi.*, e.first_name, e.last_name, e.employee_number, pp.name AS period_name, pp.start_date, pp.end_date, pp.pay_date,
                    pb.batch_number, pb.status AS batch_status
             FROM payroll_items pi
             JOIN employees e ON e.id = pi.employee_id
             JOIN payroll_periods pp ON pp.id = pi.period_id
             JOIN payroll_batches pb ON pb.id = pi.batch_id
             WHERE pi.id = ? AND pi.organization_id = ?',
            [$id, $orgId]
        );
        if ($item === null) {
            throw new NotFoundException('Payroll item not found.');
        }
        $earnings = Database::select('SELECT * FROM payroll_earning_lines WHERE payroll_item_id = ? ORDER BY id', [$id]);
        $deductions = Database::select("SELECT * FROM payroll_deduction_lines WHERE payroll_item_id = ? ORDER BY id", [$id]);
        $snapshot = json_decode($item['snapshot'] ?? '{}', true) ?: [];
        return $this->view('organization.payroll.item', [
            'title' => 'Payroll Detail · ' . $item['first_name'] . ' ' . $item['last_name'],
            'item' => $item,
            'earnings' => $earnings,
            'deductions' => $deductions,
            'snapshot' => $snapshot,
            'currency' => \App\Core\TenantContext::currency(),
        ]);
    }

    public function register(Request $request): Response
    {
        $orgId = $this->orgId();
        $from = \App\Helpers\parse_date((string)$request->input('from', ''));
        $to = \App\Helpers\parse_date((string)$request->input('to', ''));
        $where = ['pi.organization_id = ?'];
        $params = [$orgId];
        if ($from !== null) {
            $where[] = 'pp.start_date >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where[] = 'pp.end_date <= ?';
            $params[] = $to;
        }
        $whereSql = implode(' AND ', $where);
        $items = Database::select(
            "SELECT pi.*, e.first_name, e.last_name, e.employee_number, d.name AS department_name,
                    pp.name AS period_name, pp.start_date, pp.end_date
             FROM payroll_items pi
             JOIN employees e ON e.id = pi.employee_id
             JOIN payroll_periods pp ON pp.id = pi.period_id
             LEFT JOIN employment_records er ON er.employee_id = e.id AND er.is_current = 1
             LEFT JOIN departments d ON d.id = er.department_id
             WHERE {$whereSql}
             ORDER BY pp.start_date DESC, e.last_name LIMIT 500",
            $params
        );
        return $this->view('organization.payroll.register', [
            'title' => 'Payroll Register',
            'items' => $items,
            'from' => $from,
            'to' => $to,
            'currency' => \App\Core\TenantContext::currency(),
        ]);
    }

    // ------------------------------------------------------------------
    // Rules
    // ------------------------------------------------------------------

    public function rules(Request $request): Response
    {
        $orgId = $this->orgId();
        $ruleSets = Database::select(
            'SELECT rs.*, u.name AS created_by_name,
                (SELECT COUNT(*) FROM payroll_rules r WHERE r.rule_set_id = rs.id AND r.is_active = 1) AS rule_count
             FROM payroll_rule_sets rs
             LEFT JOIN users u ON u.id = rs.created_by
             WHERE rs.organization_id = ? ORDER BY rs.version DESC',
            [$orgId]
        );
        $selectedId = $request->int('set', $ruleSets[0]['id'] ?? 0);
        $selected = null;
        $rules = [];
        $statutory = [];
        if ($selectedId > 0) {
            $selected = Database::selectOne('SELECT * FROM payroll_rule_sets WHERE id = ? AND organization_id = ?', [$selectedId, $orgId]);
            if ($selected !== null) {
                $rules = Database::select('SELECT * FROM payroll_rules WHERE rule_set_id = ? ORDER BY category, code', [$selectedId]);
                $statutory = Database::select('SELECT agency, verified_official, official_reference, config FROM statutory_contribution_rules WHERE rule_set_id = ?', [$selectedId]);
            }
        }
        return $this->view('organization.payroll.rules', [
            'title' => 'Payroll Rules',
            'ruleSets' => $ruleSets,
            'selected' => $selected,
            'rules' => $rules,
            'statutory' => $statutory,
            'canManage' => \App\Core\Auth::can('payroll.manage_periods'),
        ]);
    }

    public function createRuleSet(Request $request): Response
    {
        $orgId = $this->orgId();
        $latest = Database::selectOne(
            'SELECT * FROM payroll_rule_sets WHERE organization_id = ? ORDER BY version DESC LIMIT 1',
            [$orgId]
        );
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'effective_from' => 'required|date',
        ], ['name' => 'Rule set name', 'effective_from' => 'Effective date']);
        if ($latest === null) {
            throw new BusinessRuleException('Seed a baseline rule set first (run: php bin/seed.php PayrollConfigSeeder).');
        }
        $newVersion = (int)$latest['version'] + 1;
        $id = Database::transaction(function () use ($orgId, $data, $latest, $newVersion) {
            // Close out the previous set.
            Database::update('payroll_rule_sets', ['effective_to' => gmdate('Y-m-d', strtotime($data['effective_from'] . ' -1 day'))], 'id = ?', [$latest['id']]);
            $id = Database::insert('payroll_rule_sets', [
                'organization_id' => $orgId,
                'version' => $newVersion,
                'name' => $data['name'],
                'effective_from' => $data['effective_from'],
                'status' => 'draft',
                'notes' => 'Copied from v' . $latest['version'] . ' — review rates before approving.',
                'created_by' => \App\Core\Auth::id(),
            ]);
            Database::run(
                'INSERT INTO payroll_rules (rule_set_id, organization_id, code, name, category, applies_to, calc_type, params, priority, is_active, reference_source)
                 SELECT ?, organization_id, code, name, category, applies_to, calc_type, params, priority, is_active, reference_source
                 FROM payroll_rules WHERE rule_set_id = ?',
                [$id, $latest['id']]
            );
            Database::run(
                'INSERT INTO statutory_contribution_rules (rule_set_id, organization_id, agency, config, employee_share_note, employer_share_note, official_reference, verified_official, is_active)
                 SELECT ?, organization_id, agency, config, employee_share_note, employer_share_note, official_reference, verified_official, is_active
                 FROM statutory_contribution_rules WHERE rule_set_id = ?',
                [$id, $latest['id']]
            );
            return $id;
        });
        Audit::record('payroll_ruleset_created', 'payroll', 'payroll_rule_set', $id, null, ['version' => $newVersion]);
        return $this->withSuccess('Rule set v' . $newVersion . ' created as a draft copy. Review and approve it.', '/organization/payroll/rules?set=' . $id);
    }

    public function approveRuleSet(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $ruleSet = Database::selectOne('SELECT * FROM payroll_rule_sets WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($ruleSet === null) {
            throw new NotFoundException('Rule set not found.');
        }
        if ($ruleSet['status'] !== 'draft') {
            throw new BusinessRuleException('Only draft rule sets can be approved.');
        }
        $unverified = (int)Database::scalar('SELECT COUNT(*) FROM statutory_contribution_rules WHERE rule_set_id = ? AND verified_official = 0', [$id]);
        Database::update('payroll_rule_sets', ['status' => 'approved', 'approved_by' => \App\Core\Auth::id(), 'approved_at' => now_utc()], 'id = ?', [$id]);
        Audit::record('payroll_ruleset_approved', 'payroll', 'payroll_rule_set', $id, null, ['unverified_agencies' => $unverified]);
        $message = 'Rule set approved and now effective for processing.';
        if ($unverified > 0) {
            $message .= " WARNING: {$unverified} statutory configuration(s) are not verified against official sources — see PAYROLL_RULES.md.";
        }
        return $this->withSuccess($message, '/organization/payroll/rules?set=' . $id);
    }

    // ------------------------------------------------------------------
    // Loans
    // ------------------------------------------------------------------

    public function loans(Request $request): Response
    {
        $orgId = $this->orgId();
        $loans = Database::select(
            'SELECT el.*, e.first_name, e.last_name, e.employee_number FROM employee_loans el
             JOIN employees e ON e.id = el.employee_id
             WHERE el.organization_id = ?
             ORDER BY el.status = "active" DESC, el.created_at DESC LIMIT 200',
            [$orgId]
        );
        $employees = Database::select(
            "SELECT id, first_name, last_name, employee_number FROM employees WHERE organization_id = ? AND status = 'active' ORDER BY last_name",
            [$orgId]
        );
        return $this->view('organization.payroll.loans', [
            'title' => 'Loans & Cash Advances',
            'loans' => $loans,
            'employees' => $employees,
            'canManage' => \App\Core\Auth::can('payroll.process'),
        ]);
    }

    public function createLoan(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'employee_id' => 'required|exists:employees,id,organization_id,' . $orgId,
            'loan_type' => 'required|in:loan,cash_advance',
            'description' => 'required|max:190',
            'principal' => 'required|numeric|gt:0',
            'installment_amount' => 'required|numeric|gt:0',
        ], ['employee_id' => 'Employee', 'loan_type' => 'Type', 'description' => 'Description', 'principal' => 'Principal', 'installment_amount' => 'Installment']);

        if (Money::greaterThan(Money::of($data['installment_amount']), Money::of($data['principal']))) {
            throw new BusinessRuleException('Installment cannot exceed the principal.');
        }
        $installments = (int)ceil((float)$data['principal'] / (float)$data['installment_amount']);
        $id = Database::insert('employee_loans', [
            'organization_id' => $orgId,
            'employee_id' => $data['employee_id'],
            'loan_type' => $data['loan_type'],
            'description' => $data['description'],
            'principal' => Money::of($data['principal']),
            'balance' => Money::of($data['principal']),
            'installment_amount' => Money::of($data['installment_amount']),
            'installments_total' => $installments,
            'status' => 'active',
            'created_by' => \App\Core\Auth::id(),
        ]);
        Audit::crud('create', 'payroll', 'employee_loan', $id, $data);
        $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$data['employee_id']]);
        if ($userId !== null) {
            \App\Services\NotificationService::send((int)$userId, 'loan_recorded', 'Loan recorded', 'A ' . str_replace('_', ' ', $data['loan_type']) . ' of ' . money($data['principal']) . ' was recorded with installment ' . money($data['installment_amount']) . '.', '/employee/payroll', $orgId);
        }
        return $this->withSuccess('Loan recorded.', '/organization/payroll/loans');
    }

    public function cancelLoan(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $loan = Database::selectOne('SELECT * FROM employee_loans WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($loan === null) {
            throw new NotFoundException('Loan not found.');
        }
        if ($loan['status'] !== 'active') {
            throw new BusinessRuleException('Only active loans can be cancelled.');
        }
        Database::update('employee_loans', ['status' => 'cancelled'], 'id = ?', [$id]);
        Audit::record('loan_cancelled', 'payroll', 'employee_loan', $id, $loan);
        return $this->withSuccess('Loan cancelled.', '/organization/payroll/loans');
    }

    private function fetchPeriod(int $orgId, int $id): array
    {
        $period = Database::selectOne('SELECT * FROM payroll_periods WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($period === null) {
            throw new NotFoundException('Payroll period not found.');
        }
        return $period;
    }
}
