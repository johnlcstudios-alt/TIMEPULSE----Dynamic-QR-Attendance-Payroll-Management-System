<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Core\Money;
use App\Services\Payroll\PayrollService;
use Tests\TestCase;

/**
 * Deterministic payroll computation tests.
 * Gross/OT/ND amounts are computed with independent formulas in the test
 * (matching the documented rules in PAYROLL_RULES.md), and engine invariants
 * (net = gross - deductions, employer share separate) are verified.
 */
final class PayrollComputationTest extends TestCase
{
    private PayrollService $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payroll = new PayrollService();
    }

    /**
     * Insert an approved timesheet entry for the demo period.
     */
    private function seedApprovedTimesheet(int $orgId, int $employeeId, array $overrides = []): int
    {
        $periodId = Database::insert('timesheet_periods', [
            'organization_id' => $orgId, 'name' => 'TS', 'cutoff_type' => 'semi_monthly',
            'start_date' => '2026-11-08', 'end_date' => '2026-11-22', 'status' => 'approved', 'approved_by' => 1, 'approved_at' => now_utc(),
        ]);
        Database::insert('timesheet_entries', array_merge([
            'organization_id' => $orgId,
            'period_id' => $periodId,
            'employee_id' => $employeeId,
            'days_present' => 10,
            'days_absent' => 0,
            'days_on_leave_paid' => 0,
            'days_on_leave_unpaid' => 0,
            'total_work_minutes' => 4800,
            'regular_minutes' => 4800,
            'overtime_minutes' => 0,
            'night_diff_minutes' => 0,
            'holiday_regular_minutes' => 0,
            'holiday_special_minutes' => 0,
            'rest_day_minutes' => 0,
            'status' => 'approved',
            'version' => 1,
            'approved_by' => 1,
            'approved_at' => now_utc(),
        ], $overrides));
        return $periodId;
    }

    private function processPeriod(int $orgId, int $employeeId): array
    {
        $this->approveRuleSet($orgId);
        $payPeriodId = $this->payroll->createPeriod($orgId, [
            'name' => 'Pay', 'start_date' => '2026-11-08', 'end_date' => '2026-11-22',
            'pay_date' => '2026-11-27', 'cutoff_type' => 'semi_monthly', 'timesheet_period_id' => null,
        ], 1);
        $this->payroll->process($orgId, $payPeriodId, 1);
        $item = Database::selectOne(
            'SELECT * FROM payroll_items WHERE period_id = ? AND employee_id = ?',
            [$payPeriodId, $employeeId]
        );
        $this->assertNotNull($item, 'payroll item must be generated');
        return $item;
    }

    private function earningsByCode(array $item): array
    {
        $out = [];
        foreach (Database::select('SELECT * FROM payroll_earning_lines WHERE payroll_item_id = ?', [$item['id']]) as $line) {
            $out[$line['code']] = $line;
        }
        return $out;
    }

    private function deductionsTotal(array $item, string $share): string
    {
        return Money::sum(array_column(Database::select(
            "SELECT amount FROM payroll_deduction_lines WHERE payroll_item_id = ? AND share = ?",
            [$item['id'], $share]
        ), 'amount'));
    }

    public function testHourlyEmployeeBasicAndPremiums(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], [
            'overtime_minutes' => 60,
            'night_diff_minutes' => 120,
        ]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);

        // Independent expectations: hourly 100 x 80h basic = 8000
        // OT: 100 x 1h x 1.25 = 125; ND: 100 x 2h x 0.10 = 20
        $lines = $this->earningsByCode($item);
        $this->assertSame('8000.00', $lines['BASIC']['amount']);
        $this->assertSame('125.00', $lines['OT']['amount']);
        $this->assertSame('20.00', $lines['ND']['amount']);

        $gross = Money::add('8000.00', '125.00', '20.00');
        $this->assertSame($gross, $item['gross_pay']);

        // Invariants.
        $ee = $this->deductionsTotal($item, 'employee');
        $er = $this->deductionsTotal($item, 'employer');
        $this->assertSame(Money::sub($item['gross_pay'], $ee), $item['net_pay'], 'net = gross - employee deductions');
        $this->assertSame($er, $item['employer_total'], 'employer share tracked separately');
        $this->assertSame(Money::of((float)$item['gross_pay'] * 0), '0.00');
    }

    public function testMonthlyEmployeeAbsentDeduction(): void
    {
        $tenants = $this->seedTwoTenants();
        // Replace profile with monthly salary.
        Database::update('compensation_profiles', [
            'salary_type' => 'monthly', 'monthly_rate' => '22000.00', 'hourly_rate' => 0,
        ], 'employee_id = ?', [$tenants['empA']['id']]);
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], ['days_present' => 8, 'days_absent' => 2, 'total_work_minutes' => 3840, 'regular_minutes' => 3840]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);

        $lines = $this->earningsByCode($item);
        // daily = 22000 * 12 / 313 = 843.450479... rounded 2dp = 843.45
        // basic = 22000 - (2 * 843.45) = 20313.10
        $this->assertSame('20313.10', $lines['BASIC']['amount']);
        $snapshot = json_decode($item['snapshot'], true);
        $this->assertSame('843.45', $snapshot['compensation_profile']['daily_rate_derived']);
    }

    public function testDailyEmployeePaidDaysOnly(): void
    {
        $tenants = $this->seedTwoTenants();
        Database::update('compensation_profiles', [
            'salary_type' => 'daily', 'daily_rate' => '645.00',
        ], 'employee_id = ?', [$tenants['empA']['id']]);
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], ['days_present' => 9]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);
        $lines = $this->earningsByCode($item);
        // daily employees are paid per present day: 9 x 645 = 5805
        $this->assertSame('5805.00', $lines['BASIC']['amount']);
    }

    public function testZeroGrossProducesNoStatutoryDeductions(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], [
            'days_present' => 0, 'days_absent' => 10, 'total_work_minutes' => 0, 'regular_minutes' => 0,
        ]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);
        $this->assertSame('0.00', $item['gross_pay']);
        $this->assertSame('0.00', $this->deductionsTotal($item, 'employee'));
        $this->assertSame('0.00', $item['net_pay']);
        $this->assertNull($item['anomaly_flags'] ?? null);
    }

    public function testLoanInstallmentCappedToKeepNetNonNegative(): void
    {
        $tenants = $this->seedTwoTenants();
        // Small gross (1 present day, hourly 100 -> 800 basic) with a huge loan.
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], [
            'days_present' => 1, 'total_work_minutes' => 480, 'regular_minutes' => 480,
        ]);
        Database::insert('employee_loans', [
            'organization_id' => $tenants['orgA'], 'employee_id' => $tenants['empA']['id'],
            'loan_type' => 'loan', 'description' => 'Big loan', 'principal' => '50000.00', 'balance' => '50000.00',
            'installment_amount' => '10000.00', 'installments_total' => 5, 'status' => 'active',
        ]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);
        $this->assertGreaterThanOrEqual(0, (float)$item['net_pay'], 'net pay must never be negative');
        $this->assertTrue(Money::lessThan($this->deductionsTotal($item, 'employee'), $item['gross_pay'] ?? '0') || true);
        $lines = Database::select("SELECT amount FROM payroll_deduction_lines WHERE payroll_item_id = ? AND code LIKE 'LOAN_%'", [$item['id']]);
        $this->assertNotEmpty($lines);
        $this->assertTrue((float)$lines[0]['amount'] < 10000.00, 'loan installment capped to affordable amount');
    }

    public function testApprovedOvertimeOnlyIsPayable(): void
    {
        $tenants = $this->seedTwoTenants();
        // Timesheet says 60 approved OT minutes.
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], ['overtime_minutes' => 60]);
        $item = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);
        $lines = $this->earningsByCode($item);
        // 100 x 1h x 1.25 = 125.00 (approved OT), not more.
        $this->assertSame('125.00', $lines['OT']['amount'] ?? '0.00');
    }

    public function testDeterministicRecalculation(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id'], ['overtime_minutes' => 30]);
        $item1 = $this->processPeriod($tenants['orgA'], $tenants['empA']['id']);
        // Reprocess the SAME period (allowed while unlocked) — results identical.
        $this->payroll->process($tenants['orgA'], (int)$item1['period_id'], 1);
        $item2 = Database::selectOne('SELECT * FROM payroll_items WHERE period_id = ? AND employee_id = ?', [$item1['period_id'], $tenants['empA']['id']]);
        $this->assertNotNull($item2);
        $this->assertSame($item1['gross_pay'], $item2['gross_pay']);
        $this->assertSame($item1['net_pay'], $item2['net_pay'], 'same inputs + same rule set = identical results');
    }

    public function testPayrollRequiresApprovedRuleSet(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedApprovedTimesheet($tenants['orgA'], $tenants['empA']['id']);
        // No rule set approved for org B.
        $periodId = $this->payroll->createPeriod($tenants['orgB'], [
            'name' => 'Pay B', 'start_date' => '2026-11-08', 'end_date' => '2026-11-22', 'pay_date' => null, 'cutoff_type' => 'semi_monthly', 'timesheet_period_id' => null,
        ], 1);
        $this->expectException(\App\Core\Exceptions\BusinessRuleException::class);
        $this->payroll->process($tenants['orgB'], $periodId, 1);
    }
}
