<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Money;
use App\Core\TenantContext;
use App\Services\NotificationService;

/**
 * Integrated payroll engine.
 *
 * Inputs come exclusively from APPROVED timesheets (frozen versions) and the
 * employee's effective compensation profile. Statutory rules come from the
 * versioned rule-set configuration in the database - never from code constants.
 * Every finalized item stores an immutable snapshot of its inputs.
 *
 * All monetary math is decimal-safe via App\Core\Money (BCMath).
 */
final class PayrollService
{
    // ------------------------------------------------------------------
    // Periods
    // ------------------------------------------------------------------

    public function createPeriod(int $orgId, array $data, int $actorId): int
    {
        if ($data['end_date'] < $data['start_date']) {
            throw new BusinessRuleException('End date cannot be before the start date.');
        }
        $overlap = Database::selectOne(
            'SELECT id, name FROM payroll_periods WHERE organization_id = ? AND start_date <= ? AND end_date >= ? AND status != "cancelled"',
            [$orgId, $data['end_date'], $data['start_date']]
        );
        if ($overlap !== null) {
            throw new BusinessRuleException('This range overlaps with payroll period “' . $overlap['name'] . '”.');
        }
        $id = Database::insert('payroll_periods', [
            'organization_id' => $orgId,
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'pay_date' => $data['pay_date'] ?: null,
            'cutoff_type' => $data['cutoff_type'] ?? 'custom',
            'timesheet_period_id' => $data['timesheet_period_id'] ?: null,
            'created_by' => $actorId,
        ]);
        Audit::crud('create', 'payroll', 'payroll_period', $id, $data);
        return $id;
    }

    // ------------------------------------------------------------------
    // Processing
    // ------------------------------------------------------------------

    /**
     * Process (or re-process while unlocked) a payroll batch.
     * @return array{batch_id:int, items:int, anomalies:int}
     */
    public function process(int $orgId, int $periodId, int $actorId): array
    {
        $period = Database::selectOne(
            'SELECT * FROM payroll_periods WHERE id = ? AND organization_id = ?',
            [$periodId, $orgId]
        );
        if ($period === null) {
            throw new BusinessRuleException('Payroll period not found.');
        }
        if (in_array($period['status'], ['locked', 'published', 'cancelled'], true)) {
            throw new BusinessRuleException('This payroll period is ' . $period['status'] . ' and can no longer be processed.');
        }

        $ruleSet = $this->resolveRuleSet($orgId, $period['end_date']);
        if ($ruleSet === null) {
            throw new BusinessRuleException('No approved payroll rule set is effective for this period. Configure and approve one under Payroll Rules.');
        }

        // Payroll input: approved timesheet entries covering the exact range.
        $timesheetPeriod = null;
        if ($period['timesheet_period_id'] !== null) {
            $timesheetPeriod = Database::selectOne(
                'SELECT * FROM timesheet_periods WHERE id = ? AND organization_id = ?',
                [$period['timesheet_period_id'], $orgId]
            );
            if ($timesheetPeriod === null || $timesheetPeriod['start_date'] !== $period['start_date'] || $timesheetPeriod['end_date'] !== $period['end_date']) {
                throw new BusinessRuleException('The linked timesheet period does not match this payroll period range.');
            }
            if (!in_array($timesheetPeriod['status'], ['approved', 'locked'], true)) {
                throw new BusinessRuleException('The linked timesheet period must be approved before payroll can be processed.');
            }
        }

        $employees = Database::select(
            "SELECT e.* FROM employees e WHERE e.organization_id = ? AND e.status = 'active' ORDER BY e.employee_number",
            [$orgId]
        );
        if ($employees === []) {
            throw new BusinessRuleException('No active employees to process.');
        }

        $batchNumber = $this->nextBatchNumber($orgId, $periodId);

        $batchId = Database::transaction(function () use ($orgId, $period, $periodId, $ruleSet, $timesheetPeriod, $employees, $batchNumber, $actorId) {
            // Reset any previous unlocked batch.
            Database::run(
                "DELETE FROM payroll_items WHERE period_id = ? AND batch_id IN (SELECT id FROM payroll_batches WHERE period_id = ? AND status NOT IN ('locked','published'))",
                [$periodId, $periodId]
            );
            Database::run(
                "DELETE FROM payroll_batches WHERE period_id = ? AND status NOT IN ('locked','published')",
                [$periodId]
            );

            $batchId = Database::insert('payroll_batches', [
                'organization_id' => $orgId,
                'period_id' => $periodId,
                'batch_number' => $batchNumber,
                'rule_set_id' => $ruleSet['id'],
                'status' => 'for_review',
                'processed_by' => $actorId,
                'processed_at' => now_utc(),
            ]);

            foreach ($employees as $employee) {
                $this->processEmployee($orgId, $batchId, $period, $ruleSet, $timesheetPeriod, $employee);
            }

            $this->refreshBatchTotals($batchId);
            Database::update('payroll_periods', ['status' => 'for_review'], 'id = ?', [$periodId]);
            return $batchId;
        });

        $anomalies = (int)Database::scalar('SELECT COALESCE(SUM(anomaly_count),0) FROM payroll_batches WHERE id = ?', [$batchId]);
        Audit::record('payroll_processed', 'payroll', 'payroll_period', $periodId, null, ['batch' => $batchNumber, 'anomalies' => $anomalies]);
        return ['batch_id' => $batchId, 'items' => count($employees), 'anomalies' => $anomalies];
    }

    /**
     * Compute one employee's payroll item from approved timesheet data.
     */
    private function processEmployee(int $orgId, int $batchId, array $period, array $ruleSet, ?array $timesheetPeriod, array $employee): void
    {
        $currency = TenantContext::currency();
        $anomalies = [];
        $employeeId = (int)$employee['id'];

        // Compensation profile effective at period end.
        $profile = Database::selectOne(
            'SELECT * FROM compensation_profiles
             WHERE employee_id = ? AND organization_id = ? AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)
             ORDER BY effective_from DESC LIMIT 1',
            [$employeeId, $orgId, $period['end_date'], $period['start_date']]
        );
        if ($profile === null) {
            $anomalies[] = 'no_compensation_profile';
        }

        // Timesheet entry (approved, latest version) for the same range.
        $entry = null;
        if ($timesheetPeriod !== null) {
            $entry = Database::selectOne(
                'SELECT te.* FROM timesheet_entries te
                 WHERE te.period_id = ? AND te.employee_id = ? AND te.status = "approved"
                 ORDER BY te.version DESC LIMIT 1',
                [$timesheetPeriod['id'], $employeeId]
            );
        } else {
            $entry = Database::selectOne(
                "SELECT te.* FROM timesheet_entries te
                 JOIN timesheet_periods tp ON tp.id = te.period_id
                 WHERE te.employee_id = ? AND te.organization_id = ? AND te.status = 'approved'
                   AND tp.status IN ('approved','locked') AND tp.start_date = ? AND tp.end_date = ?
                 ORDER BY te.version DESC LIMIT 1",
                [$employeeId, $orgId, $period['start_date'], $period['end_date']]
            );
        }
        if ($entry === null) {
            $anomalies[] = 'no_approved_timesheet';
            $entry = $this->emptyEntry($employeeId, $orgId, $timesheetPeriod['id'] ?? null);
        }
        if ((int)$entry['exception_count'] > 0) {
            $anomalies[] = 'attendance_exceptions:' . (int)$entry['exception_count'];
        }

        // ----- Derived rates -----
        $salaryType = $profile['salary_type'] ?? 'monthly';
        $dailyHours = max(1.0, (float)($profile['daily_hours'] ?? 8));
        $divisor = (float)$this->ruleParam($ruleSet, 'BASIC_MONTHLY_DIVISOR', 'value', 313.0);

        $monthlyRate = Money::of($profile['monthly_rate'] ?? 0);
        $dailyRate = Money::of($profile['daily_rate'] ?? 0);
        $hourlyRate = Money::of($profile['hourly_rate'] ?? 0);

        if ($salaryType === 'monthly') {
            // daily = monthly * 12 / divisor (PH convention: divisor 313 for 6-day week)
            $dailyRate = Money::round(Money::div(Money::mul($monthlyRate, '12', 6), (string)$divisor, 6), 2);
            $hourlyRate = Money::round(Money::div($dailyRate, (string)$dailyHours, 6), 4);
        } elseif ($salaryType === 'daily') {
            $hourlyRate = Money::round(Money::div($dailyRate, (string)$dailyHours, 6), 4);
        } elseif ($salaryType === 'hourly') {
            $dailyRate = Money::round(Money::mul($hourlyRate, (string)$dailyHours, 6), 2);
        }

        // ----- Attendance-derived quantities (from the frozen timesheet) -----
        $daysPresent = (int)$entry['days_present'];
        $daysAbsent = (int)$entry['days_absent'];
        $paidLeave = (int)$entry['days_on_leave_paid'];
        $unpaidLeave = (int)$entry['days_on_leave_unpaid'];
        $regularMinutes = (int)$entry['regular_minutes'];
        $overtimeMinutes = (int)$entry['overtime_minutes'];
        $nightDiffMinutes = (int)$entry['night_diff_minutes'];
        $holidayRegularMinutes = (int)$entry['holiday_regular_minutes'];
        $holidaySpecialMinutes = (int)$entry['holiday_special_minutes'];
        $restDayMinutes = (int)$entry['rest_day_minutes'];

        // ----- Basic earnings -----
        $basic = '0.00';
        if ($salaryType === 'monthly') {
            $basic = $monthlyRate;
            // Deduct absences / unpaid leave from monthly pay (policy-gated).
            $absentDeductionPolicy = $this->ruleParam($ruleSet, 'ABSENT_DEDUCTION', 'enabled', 1);
            if ((int)$absentDeductionPolicy === 1) {
                $unpaidDays = $daysAbsent + $unpaidLeave;
                if ($unpaidDays > 0) {
                    $basic = Money::sub($basic, Money::mulMoney($dailyRate, (string)$unpaidDays));
                }
            }
        } elseif ($salaryType === 'daily') {
            $basic = Money::mulMoney($dailyRate, (string)($daysPresent + $paidLeave));
        } else { // hourly
            $basic = Money::mulMoney($hourlyRate, (string)($regularMinutes + $paidLeave * (int)round($dailyHours * 60)));
            $basic = Money::round(Money::div($basic, '60', 6), 2);
        }

        // ----- Premium earnings (each minute bucket × hourly × multiplier) -----
        $otMultiplier = (string)$this->ruleParam($ruleSet, 'OT_WEEKDAY', 'multiplier', 1.25);
        $ndRate = (string)$this->ruleParam($ruleSet, 'NIGHT_DIFFERENTIAL', 'rate', 0.10);
        $holidayRegularExtra = (string)$this->ruleParam($ruleSet, 'HOLIDAY_REGULAR_EXTRA', 'multiplier', 1.0);
        $holidaySpecialExtra = (string)$this->ruleParam($ruleSet, 'HOLIDAY_SPECIAL_EXTRA', 'multiplier', 0.30);
        $restDayExtra = (string)$this->ruleParam($ruleSet, 'REST_DAY_EXTRA', 'multiplier', 0.30);

        $otPay = Money::mulMoney($hourlyRate, bcdiv((string)$overtimeMinutes, '60', 6));
        $otPay = Money::mulMoney($otPay, $otMultiplier);

        $ndPay = Money::mulMoney($hourlyRate, bcdiv((string)$nightDiffMinutes, '60', 6));
        $ndPay = Money::mulMoney($ndPay, $ndRate);

        $holidayRegularPay = Money::mulMoney($hourlyRate, bcdiv((string)$holidayRegularMinutes, '60', 6));
        $holidayRegularPay = Money::mulMoney($holidayRegularPay, $holidayRegularExtra);

        $holidaySpecialPay = Money::mulMoney($hourlyRate, bcdiv((string)$holidaySpecialMinutes, '60', 6));
        $holidaySpecialPay = Money::mulMoney($holidaySpecialPay, $holidaySpecialExtra);

        $restDayPay = Money::mulMoney($hourlyRate, bcdiv((string)$restDayMinutes, '60', 6));
        $restDayPay = Money::mulMoney($restDayPay, $restDayExtra);

        // ----- Recurring components -----
        $components = Database::select(
            'SELECT * FROM compensation_components
             WHERE employee_id = ? AND organization_id = ? AND is_active = 1 AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?)',
            [$employeeId, $orgId, $period['end_date'], $period['start_date']]
        );
        $allowanceTotal = '0.00';
        $otherEarnings = [];
        $otherDeductions = [];
        foreach ($components as $component) {
            $amount = Money::of($component['amount']);
            if (in_array($component['component_type'], ['allowance', 'bonus', 'other_earning'], true)) {
                $allowanceTotal = Money::add($allowanceTotal, $amount);
                $otherEarnings[] = ['code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '_', $component['name']), 0, 30)), 'name' => $component['name'], 'amount' => $amount, 'taxable' => (int)$component['is_taxable'] === 1];
            } elseif ($component['component_type'] === 'recurring_deduction') {
                $otherDeductions[] = ['code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '_', $component['name']), 0, 30)), 'name' => $component['name'], 'amount' => $amount];
            }
        }

        // ----- Gross -----
        $gross = Money::add($basic, $otPay, $ndPay, $holidayRegularPay, $holidaySpecialPay, $restDayPay, $allowanceTotal);

        // ----- Statutory contributions (EE / ER) from the rule set -----
        // Monthly-equivalent compensation for contribution bases. When the
        // employee earned nothing in the period, no contributions apply.
        $spanDays = max(1, (strtotime($period['end_date']) - strtotime($period['start_date'])) / 86400 + 1);
        $periodsPerMonth = max(0.5, min(4.5, 30.44 / $spanDays));
        $monthlyEquiv = Money::round(Money::mul($gross, (string)$periodsPerMonth, 6), 2);

        if (Money::compare($gross, '0.00') > 0) {
            [$sssEe, $sssEr] = $this->computeSss($ruleSet, $monthlyEquiv, $periodsPerMonth);
            [$phEe, $phEr] = $this->computePhilHealth($ruleSet, $monthlyEquiv, $periodsPerMonth);
            [$pbiEe, $pbiEr] = $this->computePagIbig($ruleSet, $monthlyEquiv, $periodsPerMonth);
        } else {
            $sssEe = $sssEr = $phEe = $phEr = $pbiEe = $pbiEr = '0.00';
        }

        $taxableGross = Money::sub(Money::sub(Money::sub($gross, $sssEe), $phEe), $pbiEe);
        $tax = $this->computeWithholdingTax($ruleSet, $taxableGross, $spanDays, $salaryType, $profile);

        // ----- Totals (statutory + tax first so loans can be capped) -----
        $statutoryEe = Money::add($sssEe, $phEe, $pbiEe);
        $otherDedTotal = '0.00';
        foreach ($otherDeductions as $d) {
            $otherDedTotal = Money::add($otherDedTotal, $d['amount']);
        }
        $netBeforeLoans = Money::sub($gross, Money::add($statutoryEe, $tax, $otherDedTotal));
        if (Money::lessThan($netBeforeLoans, '0.00')) {
            $netBeforeLoans = '0.00';
        }

        // ----- Loans -----
        // Installments are capped so net pay never goes negative; the
        // unaffordable remainder is deferred to later periods.
        $loans = Database::select(
            "SELECT * FROM employee_loans WHERE employee_id = ? AND organization_id = ? AND status = 'active' AND balance > 0",
            [$employeeId, $orgId]
        );
        $loanDeductions = [];
        $loanTotal = '0.00';
        foreach ($loans as $loan) {
            $installment = Money::min(Money::of($loan['installment_amount']), Money::of($loan['balance']));
            $affordable = Money::sub($netBeforeLoans, $loanTotal);
            if (Money::lessThan($affordable, '0.00')) {
                $affordable = '0.00';
            }
            $installment = Money::min($installment, $affordable);
            if (Money::isZero($installment)) {
                continue;
            }
            $loanDeductions[] = ['loan_id' => (int)$loan['id'], 'name' => $loan['description'] ?? ucfirst($loan['loan_type']), 'amount' => $installment];
            $loanTotal = Money::add($loanTotal, $installment);
        }

        $totalDeductions = Money::add($statutoryEe, $tax, $loanTotal, $otherDedTotal);
        $net = Money::sub($gross, $totalDeductions);
        if (Money::lessThan($net, '0.00')) {
            $anomalies[] = 'negative_net_pay';
        }
        if ((int)$profile['is_current'] !== 1) {
            $anomalies[] = 'profile_not_current';
        }

        $employerTotal = Money::add($sssEr, $phEr, $pbiEr);

        // ----- Persist item + lines + snapshot -----
        $snapshot = [
            'computed_at' => now_utc(),
            'rule_set' => ['id' => (int)$ruleSet['id'], 'version' => (int)$ruleSet['version'], 'name' => $ruleSet['name']],
            'timesheet' => ['entry_id' => (int)$entry['id'], 'version' => (int)$entry['version'], 'status' => $entry['status']],
            'compensation_profile' => [
                'id' => (int)$profile['id'],
                'salary_type' => $salaryType,
                'monthly_rate' => $monthlyRate,
                'daily_rate_derived' => $dailyRate,
                'hourly_rate_derived' => $hourlyRate,
                'daily_hours' => $dailyHours,
                'basic_monthly_divisor' => $divisor,
            ],
            'inputs' => [
                'days_present' => $daysPresent, 'days_absent' => $daysAbsent,
                'paid_leave_days' => $paidLeave, 'unpaid_leave_days' => $unpaidLeave,
                'regular_minutes' => $regularMinutes, 'overtime_minutes' => $overtimeMinutes,
                'night_diff_minutes' => $nightDiffMinutes,
                'holiday_regular_minutes' => $holidayRegularMinutes,
                'holiday_special_minutes' => $holidaySpecialMinutes,
                'rest_day_minutes' => $restDayMinutes,
                'periods_per_month' => round($periodsPerMonth, 4),
                'monthly_equivalent_gross' => $monthlyEquiv,
            ],
            'rates_applied' => [
                'ot_multiplier' => $otMultiplier, 'nd_rate' => $ndRate,
                'holiday_regular_extra' => $holidayRegularExtra, 'holiday_special_extra' => $holidaySpecialExtra,
                'rest_day_extra' => $restDayExtra,
            ],
            'currency' => $currency,
        ];

        $itemId = Database::insert('payroll_items', [
            'organization_id' => $orgId,
            'batch_id' => $batchId,
            'period_id' => (int)$period['id'],
            'employee_id' => $employeeId,
            'timesheet_entry_id' => (int)$entry['id'],
            'compensation_profile_id' => $profile['id'] ?? null,
            'rule_set_id' => (int)$ruleSet['id'],
            'gross_pay' => $gross,
            'total_deductions' => $totalDeductions,
            'net_pay' => $net,
            'employer_total' => $employerTotal,
            'anomaly_flags' => $anomalies !== [] ? implode(',', $anomalies) : null,
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_SLASHES),
            'status' => 'for_review',
            'computed_at' => now_utc(),
        ]);

        $this->insertEarningLines($itemId, [
            ['code' => 'BASIC', 'name' => 'Basic Salary', 'amount' => $basic, 'meta' => ['salary_type' => $salaryType]],
            ['code' => 'OT', 'name' => 'Overtime Pay', 'amount' => $otPay, 'basis_minutes' => $overtimeMinutes, 'rate' => $hourlyRate, 'meta' => ['multiplier' => $otMultiplier]],
            ['code' => 'ND', 'name' => 'Night Differential', 'amount' => $ndPay, 'basis_minutes' => $nightDiffMinutes, 'rate' => $hourlyRate, 'meta' => ['rate' => $ndRate]],
            ['code' => 'HOL_REG', 'name' => 'Regular Holiday Pay (extra)', 'amount' => $holidayRegularPay, 'basis_minutes' => $holidayRegularMinutes, 'rate' => $hourlyRate],
            ['code' => 'HOL_SPECIAL', 'name' => 'Special Holiday Pay (extra)', 'amount' => $holidaySpecialPay, 'basis_minutes' => $holidaySpecialMinutes, 'rate' => $hourlyRate],
            ['code' => 'REST_DAY', 'name' => 'Rest Day Premium', 'amount' => $restDayPay, 'basis_minutes' => $restDayMinutes, 'rate' => $hourlyRate],
        ], $otherEarnings);

        $this->insertDeductionLines($itemId, [
            ['code' => 'SSS_EE', 'name' => 'SSS (employee)', 'amount' => $sssEe, 'share' => 'employee'],
            ['code' => 'PH_EE', 'name' => 'PhilHealth (employee)', 'amount' => $phEe, 'share' => 'employee'],
            ['code' => 'PBI_EE', 'name' => 'Pag-IBIG (employee)', 'amount' => $pbiEe, 'share' => 'employee'],
            ['code' => 'TAX', 'name' => 'Withholding Tax', 'amount' => $tax, 'share' => 'employee'],
        ]);
        foreach ($loanDeductions as $ld) {
            Database::insert('payroll_deduction_lines', [
                'payroll_item_id' => $itemId,
                'code' => 'LOAN_' . (int)$ld['loan_id'],
                'name' => $ld['name'],
                'amount' => $ld['amount'],
                'share' => 'employee',
                'meta' => json_encode(['loan_id' => $ld['loan_id']], JSON_UNESCAPED_SLASHES),
            ]);
        }
        foreach ($otherDeductions as $od) {
            Database::insert('payroll_deduction_lines', [
                'payroll_item_id' => $itemId,
                'code' => $od['code'],
                'name' => $od['name'],
                'amount' => $od['amount'],
                'share' => 'employee',
            ]);
        }
        // Employer share lines (not deducted from net pay).
        Database::insert('payroll_deduction_lines', [
            'payroll_item_id' => $itemId, 'code' => 'SSS_ER', 'name' => 'SSS (employer)', 'amount' => $sssEr, 'share' => 'employer',
        ]);
        Database::insert('payroll_deduction_lines', [
            'payroll_item_id' => $itemId, 'code' => 'PH_ER', 'name' => 'PhilHealth (employer)', 'amount' => $phEr, 'share' => 'employer',
        ]);
        Database::insert('payroll_deduction_lines', [
            'payroll_item_id' => $itemId, 'code' => 'PBI_ER', 'name' => 'Pag-IBIG (employer)', 'amount' => $pbiEr, 'share' => 'employer',
        ]);
    }

    // ------------------------------------------------------------------
    // Statutory computations
    // ------------------------------------------------------------------

    private function computeSss(array $ruleSet, string $monthlyEquiv, float $periodsPerMonth): array
    {
        $config = $this->statutoryConfig($ruleSet, 'SSS');
        if ($config === null) {
            return ['0.00', '0.00'];
        }
        $brackets = $config['brackets'] ?? [];
        $ee = '0.00';
        $er = '0.00';
        foreach ($brackets as $bracket) {
            if ((float)$monthlyEquiv >= (float)$bracket[0] && ((float)$monthlyEquiv <= (float)$bracket[1] || (float)$bracket[1] < 0)) {
                $ee = Money::of($bracket[2] ?? 0);
                $er = Money::of($bracket[3] ?? 0);
                break;
            }
        }
        // Prorate to the pay period.
        $ee = Money::round(Money::div($ee, (string)$periodsPerMonth, 6), 2);
        $er = Money::round(Money::div($er, (string)$periodsPerMonth, 6), 2);
        return [$ee, $er];
    }

    private function computePhilHealth(array $ruleSet, string $monthlyEquiv, float $periodsPerMonth): array
    {
        $config = $this->statutoryConfig($ruleSet, 'PHILHEALTH');
        if ($config === null) {
            return ['0.00', '0.00'];
        }
        $rate = (string)($config['rate'] ?? 0.05);
        $floor = Money::of($config['floor'] ?? 10000);
        $ceiling = Money::of($config['ceiling'] ?? 100000);
        $basis = Money::max($floor, Money::min($monthlyEquiv, $ceiling));
        $monthly = Money::mulMoney($basis, $rate);
        $ee = Money::round(Money::div(Money::round(Money::div($monthly, '2', 6), 2), (string)$periodsPerMonth, 6), 2);
        $er = $ee;
        return [$ee, $er];
    }

    private function computePagIbig(array $ruleSet, string $monthlyEquiv, float $periodsPerMonth): array
    {
        $config = $this->statutoryConfig($ruleSet, 'PAGIBIG');
        if ($config === null) {
            return ['0.00', '0.00'];
        }
        $rate = (string)($config['rate'] ?? 0.02);
        $cap = Money::of($config['cap'] ?? 100);
        $monthly = Money::min(Money::mulMoney($monthlyEquiv, $rate), $cap);
        $ee = Money::round(Money::div($monthly, (string)$periodsPerMonth, 6), 2);
        return [$ee, $ee];
    }

    private function computeWithholdingTax(array $ruleSet, string $taxableGross, float $spanDays, string $salaryType, ?array $profile): string
    {
        $config = $this->statutoryConfig($ruleSet, 'BIR_TAX');
        if ($config === null) {
            return '0.00';
        }
        // Minimum wage earners are exempt (per PH law, configurable).
        if ($profile !== null && (int)($profile['minimum_wage_exempt'] ?? 0) === 1) {
            return '0.00';
        }
        $semiMonthly = $spanDays <= 16;
        $brackets = $semiMonthly
            ? ($config['semi_monthly_brackets'] ?? [])
            : ($config['monthly_brackets'] ?? []);
        foreach ($brackets as $bracket) {
            // [from, to (-1 = infinity), base_tax, pct, over]
            $from = (float)$bracket[0];
            $to = (float)$bracket[1];
            if ((float)$taxableGross >= $from && ($to < 0 || (float)$taxableGross <= $to)) {
                $baseTax = Money::of($bracket[2]);
                $pct = (string)$bracket[3];
                $over = Money::of($bracket[4]);
                $excess = Money::sub($taxableGross, $over);
                if (Money::lessThan($excess, '0.00')) {
                    $excess = '0.00';
                }
                return Money::add($baseTax, Money::mulMoney($excess, $pct));
            }
        }
        return '0.00';
    }

    private function statutoryConfig(array $ruleSet, string $agency): ?array
    {
        $row = Database::selectOne(
            'SELECT config, verified_official FROM statutory_contribution_rules WHERE rule_set_id = ? AND agency = ? AND is_active = 1',
            [$ruleSet['id'], $agency]
        );
        if ($row === null) {
            return null;
        }
        $config = json_decode($row['config'], true);
        if (!is_array($config)) {
            return null;
        }
        $config['_verified_official'] = (int)$row['verified_official'];
        return $config;
    }

    private function ruleParam(array $ruleSet, string $code, string $key, mixed $default): mixed
    {
        $row = Database::selectOne(
            'SELECT params FROM payroll_rules WHERE rule_set_id = ? AND code = ? AND is_active = 1',
            [$ruleSet['id'], $code]
        );
        if ($row === null) {
            return $default;
        }
        $params = json_decode($row['params'], true);
        if (!is_array($params) || !array_key_exists($key, $params)) {
            return $default;
        }
        return $params[$key];
    }

    private function resolveRuleSet(int $orgId, string $effectiveDate): ?array
    {
        return Database::selectOne(
            "SELECT * FROM payroll_rule_sets
             WHERE organization_id = ? AND status = 'approved' AND effective_from <= ?
               AND (effective_to IS NULL OR effective_to >= ?)
             ORDER BY version DESC LIMIT 1",
            [$orgId, $effectiveDate, $effectiveDate]
        );
    }

    // ------------------------------------------------------------------
    // Workflow: submit → approve → lock → publish
    // ------------------------------------------------------------------

    public function submitForApproval(int $orgId, int $periodId, int $actorId): void
    {
        $period = $this->requirePeriod($orgId, $periodId);
        if (!in_array($period['status'], ['for_review', 'processing'], true)) {
            throw new BusinessRuleException('Only processed payroll (for review) can be submitted for approval.');
        }
        Database::transaction(function () use ($orgId, $periodId, $actorId) {
            Database::update('payroll_periods', ['status' => 'for_approval'], 'id = ?', [$periodId]);
            Database::update('payroll_batches', ['status' => 'for_approval', 'submitted_by' => $actorId, 'submitted_at' => now_utc()], 'period_id = ? AND status IN ("for_review","processing")', [$periodId]);
            Database::update('payroll_items', ['status' => 'for_review'], 'period_id = ?', [$periodId]);
        });
        NotificationService::sendToUsers($this->approverUserIds($orgId), 'payroll_awaiting_approval', 'Payroll awaiting approval', "Payroll for “{$period['name']}” was submitted for approval.", '/organization/payroll/periods/' . $periodId, $orgId);
        Audit::record('payroll_submitted', 'payroll', 'payroll_period', $periodId);
    }

    public function approve(int $orgId, int $periodId, int $actorId): void
    {
        $period = $this->requirePeriod($orgId, $periodId);
        if ($period['status'] !== 'for_approval') {
            throw new BusinessRuleException('Only payroll submitted for approval can be approved.');
        }
        $anomalies = (int)Database::scalar(
            'SELECT COUNT(*) FROM payroll_items WHERE period_id = ? AND anomaly_flags IS NOT NULL',
            [$periodId]
        );
        if ($anomalies > 0) {
            throw new BusinessRuleException("{$anomalies} payroll item(s) have unresolved anomalies. Review and reprocess before approval.");
        }
        Database::transaction(function () use ($orgId, $periodId, $actorId) {
            Database::update('payroll_periods', ['status' => 'approved', 'approved_by' => $actorId, 'approved_at' => now_utc()], 'id = ?', [$periodId]);
            Database::update('payroll_batches', ['status' => 'approved', 'approved_by' => $actorId, 'approved_at' => now_utc()], 'period_id = ? AND status = "for_approval"', [$periodId]);
            Database::update('payroll_items', ['status' => 'approved'], 'period_id = ?', [$periodId]);
        });
        Audit::record('payroll_approved', 'payroll', 'payroll_period', $periodId);
    }

    public function lock(int $orgId, int $periodId, int $actorId): void
    {
        $period = $this->requirePeriod($orgId, $periodId);
        if ($period['status'] !== 'approved') {
            throw new BusinessRuleException('Only approved payroll can be locked.');
        }
        Database::transaction(function () use ($orgId, $periodId, $actorId) {
            Database::update('payroll_periods', ['status' => 'locked', 'locked_at' => now_utc(), 'locked_by' => $actorId], 'id = ?', [$periodId]);
            Database::update('payroll_batches', ['status' => 'locked', 'locked_at' => now_utc(), 'locked_by' => $actorId], 'period_id = ? AND status = "approved"', [$periodId]);
            Database::update('payroll_items', ['status' => 'locked'], 'period_id = ?', [$periodId]);
            // Apply loan installments at lock time.
            $this->applyLoanInstallments($orgId, $periodId);
        });
        Audit::record('payroll_locked', 'payroll', 'payroll_period', $periodId);
    }

    public function publish(int $orgId, int $periodId, int $actorId): int
    {
        $period = $this->requirePeriod($orgId, $periodId);
        if ($period['status'] !== 'locked') {
            throw new BusinessRuleException('Lock the payroll before publishing payslips.');
        }
        $items = Database::select(
            'SELECT pi.*, e.first_name, e.last_name, e.employee_number FROM payroll_items pi
             JOIN employees e ON e.id = pi.employee_id
             WHERE pi.period_id = ? AND pi.status = "locked"',
            [$periodId]
        );
        if ($items === []) {
            throw new BusinessRuleException('No locked payroll items to publish.');
        }

        $published = 0;
        Database::transaction(function () use ($orgId, $period, $periodId, $actorId, $items, &$published) {
            foreach ($items as $item) {
                $existing = Database::selectOne('SELECT id FROM payslips WHERE payroll_item_id = ?', [$item['id']]);
                if ($existing !== null) {
                    continue;
                }
                $verification = bin2hex(random_bytes(24));
                $payslipNumber = sprintf('PS-%s-%s', str_replace('-', '', (string)$period['start_date']), $item['employee_id']);
                // Uniqueness safeguard.
                if (Database::selectOne('SELECT id FROM payslips WHERE organization_id = ? AND payslip_number = ?', [$orgId, $payslipNumber]) !== null) {
                    $payslipNumber .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                }
                Database::insert('payslips', [
                    'organization_id' => $orgId,
                    'payroll_item_id' => (int)$item['id'],
                    'payslip_number' => $payslipNumber,
                    'verification_code_hash' => hash('sha256', $verification),
                    'published_at' => now_utc(),
                    'published_by' => $actorId,
                ]);
                Database::update('payroll_items', ['status' => 'published'], 'id = ?', [$item['id']]);
                $published++;

                $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$item['employee_id']]);
                if ($userId !== null) {
                    NotificationService::send((int)$userId, 'payslip_published', 'Your payslip is ready', "Payslip {$payslipNumber} for “{$period['name']}” has been published.", '/employee/payslips', $orgId);
                }
            }
            Database::update('payroll_batches', ['status' => 'published', 'published_at' => now_utc()], 'period_id = ? AND status = "locked"', [$periodId]);
            Database::update('payroll_periods', ['status' => 'published', 'published_at' => now_utc()], 'id = ?', [$periodId]);
        });

        // Generate PDFs outside the DB transaction.
        $generator = new PayslipPdfGenerator();
        $failed = $generator->generateForPeriod($orgId, $periodId);
        if ($failed > 0) {
            Audit::record('payslip_pdf_partial_failure', 'payroll', 'payroll_period', $periodId, null, ['failed' => $failed]);
        }

        Audit::record('payroll_published', 'payroll', 'payroll_period', $periodId, null, ['published' => $published]);
        return $published;
    }

    public function cancel(int $orgId, int $periodId, int $actorId, string $reason): void
    {
        $period = $this->requirePeriod($orgId, $periodId);
        if (in_array($period['status'], ['locked', 'published'], true)) {
            throw new BusinessRuleException('Locked or published payroll cannot be cancelled. Use an adjustment workflow instead.');
        }
        Database::transaction(function () use ($orgId, $periodId, $actorId, $reason) {
            Database::update('payroll_periods', ['status' => 'cancelled', 'cancelled_by' => $actorId, 'cancel_reason' => $reason], 'id = ?', [$periodId]);
            Database::update('payroll_batches', ['status' => 'cancelled'], 'period_id = ? AND status NOT IN ("locked","published")', [$periodId]);
            Database::run('DELETE pi FROM payroll_items pi JOIN payroll_batches pb ON pb.id = pi.batch_id WHERE pi.period_id = ? AND pb.status NOT IN ("locked","published")', [$periodId]);
        });
        Audit::record('payroll_cancelled', 'payroll', 'payroll_period', $periodId, null, ['reason' => $reason]);
    }

    private function applyLoanInstallments(int $orgId, int $periodId): void
    {
        $items = Database::select('SELECT id FROM payroll_items WHERE period_id = ?', [$periodId]);
        foreach ($items as $item) {
            $lines = Database::select(
                "SELECT * FROM payroll_deduction_lines WHERE payroll_item_id = ? AND code LIKE 'LOAN_%' AND share = 'employee'",
                [$item['id']]
            );
            foreach ($lines as $line) {
                $meta = json_decode($line['meta'] ?? '', true);
                $loanId = (int)($meta['loan_id'] ?? 0);
                if ($loanId <= 0) {
                    continue;
                }
                $loan = Database::selectOne('SELECT * FROM employee_loans WHERE id = ? AND organization_id = ?', [$loanId, $orgId]);
                if ($loan === null) {
                    continue;
                }
                $paid = Money::of($line['amount']);
                $newBalance = Money::max('0.00', Money::sub($loan['balance'], $paid));
                $installmentsPaid = (int)$loan['installments_paid'] + 1;
                Database::update('employee_loans', [
                    'balance' => $newBalance,
                    'installments_paid' => $installmentsPaid,
                    'status' => (Money::compare($newBalance, '0.00') === 0) ? 'completed' : 'active',
                ], 'id = ?', [$loanId]);
                Database::insert('loan_installments', [
                    'loan_id' => $loanId,
                    'payroll_item_id' => (int)$item['id'],
                    'amount' => $paid,
                    'balance_after' => $newBalance,
                    'paid_at' => now_utc(),
                ]);
            }
        }
    }

    private function refreshBatchTotals(int $batchId): void
    {
        $totals = Database::selectOne(
            'SELECT COUNT(*) items, COALESCE(SUM(gross_pay),0) gross, COALESCE(SUM(total_deductions),0) deductions,
                    COALESCE(SUM(net_pay),0) net, COALESCE(SUM(employer_total),0) employer_cost,
                    COALESCE(SUM(anomaly_flags IS NOT NULL),0) anomalies
             FROM payroll_items WHERE batch_id = ?',
            [$batchId]
        );
        Database::update('payroll_batches', [
            'employees_count' => (int)$totals['items'],
            'total_gross' => Money::of($totals['gross']),
            'total_deductions' => Money::of($totals['deductions']),
            'total_net' => Money::of($totals['net']),
            'total_employer_cost' => Money::of($totals['employer_cost']),
            'anomaly_count' => (int)$totals['anomalies'],
        ], 'id = ?', [$batchId]);
    }

    private function insertEarningLines(int $itemId, array $lines, array $extra): void
    {
        foreach ($lines as $line) {
            if (Money::compare(Money::of($line['amount']), '0.00') === 0 && ($line['code'] ?? '') !== 'BASIC') {
                continue; // skip zero-value non-basic lines
            }
            Database::insert('payroll_earning_lines', [
                'payroll_item_id' => $itemId,
                'code' => $line['code'],
                'name' => $line['name'],
                'amount' => Money::of($line['amount']),
                'basis_minutes' => $line['basis_minutes'] ?? null,
                'rate' => $line['rate'] ?? null,
                'meta' => isset($line['meta']) ? json_encode($line['meta'], JSON_UNESCAPED_SLASHES) : null,
            ]);
        }
        foreach ($extra as $line) {
            Database::insert('payroll_earning_lines', [
                'payroll_item_id' => $itemId,
                'code' => $line['code'],
                'name' => $line['name'],
                'amount' => Money::of($line['amount']),
                'meta' => json_encode(['taxable' => $line['taxable']], JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    private function insertDeductionLines(int $itemId, array $lines): void
    {
        foreach ($lines as $line) {
            if (Money::compare(Money::of($line['amount']), '0.00') === 0) {
                continue;
            }
            Database::insert('payroll_deduction_lines', [
                'payroll_item_id' => $itemId,
                'code' => $line['code'],
                'name' => $line['name'],
                'amount' => Money::of($line['amount']),
                'share' => $line['share'],
            ]);
        }
    }

    private function emptyEntry(int $employeeId, int $orgId, ?int $periodId): array
    {
        return [
            'id' => 0, 'employee_id' => $employeeId, 'organization_id' => $orgId, 'period_id' => $periodId,
            'days_present' => 0, 'days_absent' => 0, 'days_on_leave_paid' => 0, 'days_on_leave_unpaid' => 0,
            'total_work_minutes' => 0, 'regular_minutes' => 0, 'late_minutes' => 0, 'undertime_minutes' => 0,
            'overtime_minutes' => 0, 'overtime_minutes_pending' => 0, 'night_diff_minutes' => 0,
            'holiday_regular_minutes' => 0, 'holiday_special_minutes' => 0, 'rest_day_minutes' => 0,
            'break_minutes' => 0, 'exception_count' => 0, 'status' => 'missing', 'version' => 0,
        ];
    }

    private function requirePeriod(int $orgId, int $periodId): array
    {
        $period = Database::selectOne('SELECT * FROM payroll_periods WHERE id = ? AND organization_id = ?', [$periodId, $orgId]);
        if ($period === null) {
            throw new BusinessRuleException('Payroll period not found.');
        }
        return $period;
    }

    private function nextBatchNumber(int $orgId, int $periodId): string
    {
        $count = (int)Database::scalar('SELECT COUNT(*) FROM payroll_batches WHERE organization_id = ?', [$orgId]);
        return sprintf('PB-%d-%d-%03d', $orgId, $periodId, $count + 1);
    }

    private function approverUserIds(int $orgId): array
    {
        return array_map('intval', array_column(Database::select(
            'SELECT DISTINCT m.user_id FROM organization_memberships m
             JOIN membership_roles mr ON mr.membership_id = m.id
             JOIN roles r ON r.id = mr.role_id
             WHERE m.organization_id = ? AND m.status = "active" AND r.slug IN ("org_owner")',
            [$orgId]
        ), 'user_id'));
    }
}
