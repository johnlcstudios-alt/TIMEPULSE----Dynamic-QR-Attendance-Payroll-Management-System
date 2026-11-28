<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * Seeds a baseline payroll rule set (v1) per organization.
 *
 * IMPORTANT: statutory configurations are functional but NOT verified against
 * official sources. verified_official = 0 and PAYROLL_RULES.md documents which
 * values must be validated before production use. Employers must confirm the
 * applicable SSS / PhilHealth / Pag-IBIG / BIR tables for their period.
 */
final class PayrollConfigSeeder extends Seeder
{
    public function run(): void
    {
        $this->log('Seeding baseline payroll rule sets...');

        $orgs = Database::select('SELECT id FROM organizations WHERE deleted_at IS NULL');
        foreach ($orgs as $org) {
            $orgId = (int)$org['id'];
            $existing = Database::selectOne('SELECT id FROM payroll_rule_sets WHERE organization_id = ?', [$orgId]);
            if ($existing !== null) {
                $this->log('  org #' . $orgId . ' already has a rule set.');
                continue;
            }
            $this->seedForOrg($orgId);
            $this->log('  org #' . $orgId . ': rule set v1 seeded (unverified statutory rates).');
        }
    }

    /**
     * Public entry for tests: seed a baseline rule set for a specific org.
     */
    public static function seedForOrgPublic(int $orgId): int
    {
        $existing = Database::selectOne('SELECT id FROM payroll_rule_sets WHERE organization_id = ?', [$orgId]);
        if ($existing !== null) {
            return (int)$existing['id'];
        }
        $seeder = new self();
        $seeder->seedForOrg($orgId);
        return (int)Database::scalar('SELECT id FROM payroll_rule_sets WHERE organization_id = ? ORDER BY version DESC LIMIT 1', [$orgId]);
    }

    private function seedForOrg(int $orgId): void
    {
        $rulesetId = Database::insert('payroll_rule_sets', [
            'organization_id' => $orgId,
            'version' => 1,
            'name' => 'Baseline Philippine Rules',
            'effective_from' => '2026-01-01',
            'status' => 'draft',
            'notes' => 'Baseline configuration — statutory rates marked UNVERIFIED. Validate against official tables before production.',
            'created_at' => now_utc(),
        ]);

        $rules = [
            // [code, name, category, applies_to, calc_type, params, reference]
            ['BASIC_MONTHLY_DIVISOR', 'Monthly-to-daily rate divisor', 'policy', 'monthly', 'policy_flag', ['value' => 313], 'PH practice: daily = monthly x 12 / 313 (313 avg working days/yr, 6-day week).'],
            ['ABSENT_DEDUCTION', 'Deduct absences from monthly pay', 'policy', 'monthly', 'policy_flag', ['enabled' => 1], 'Company policy switch.'],
            ['UNPAID_LEAVE_DEDUCTION', 'Deduct unpaid leave days', 'policy', 'all', 'policy_flag', ['enabled' => 1], 'Company policy switch.'],
            ['OT_WEEKDAY', 'Overtime multiplier (weekday)', 'earning', 'all', 'minutes_based', ['multiplier' => 1.25], 'PH Labor Code: +25% for overtime on ordinary days.'],
            ['NIGHT_DIFFERENTIAL', 'Night differential rate', 'earning', 'all', 'minutes_based', ['rate' => 0.10], 'PH Labor Code: +10% between 22:00-06:00.'],
            ['HOLIDAY_REGULAR_EXTRA', 'Regular holiday extra pay (worked)', 'earning', 'all', 'minutes_based', ['multiplier' => 1.0], 'PH Labor Code: 200% for work on regular holiday (100% extra over straight pay).'],
            ['HOLIDAY_SPECIAL_EXTRA', 'Special holiday extra pay (worked)', 'earning', 'all', 'minutes_based', ['multiplier' => 0.30], 'PH Labor Code: 130% for work on special non-working day (30% extra).'],
            ['REST_DAY_EXTRA', 'Rest day work extra pay', 'earning', 'all', 'minutes_based', ['multiplier' => 0.30], 'PH Labor Code: +30% for work on rest day.'],
            ['UNDERTIME_DEDUCTION', 'Undertime deduction', 'policy', 'all', 'policy_flag', ['enabled' => 0], 'Company policy; disabled by default (legal review required).'],
            ['TAX_MINIMUM_WAGE_EXEMPT', 'Minimum wage earners exempt from withholding tax', 'policy', 'all', 'policy_flag', ['enabled' => 1], 'TRAIN law: minimum wage earners are exempt from income tax on their minimum wage.'],
        ];
        foreach ($rules as [$code, $name, $category, $appliesTo, $calcType, $params, $reference]) {
            Database::insert('payroll_rules', [
                'rule_set_id' => $rulesetId,
                'organization_id' => $orgId,
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'applies_to' => $appliesTo,
                'calc_type' => $calcType,
                'params' => json_encode($params, JSON_UNESCAPED_SLASHES),
                'priority' => 100,
                'is_active' => 1,
                'reference_source' => $reference,
            ]);
        }

        // --- SSS: 2025 monthly salary credit bracket table (EE/ER shares). UNVERIFIED.
        $sssBrackets = [
            [0, 4249.99, 180.00, 380.00],
            [4250, 4749.99, 202.50, 402.50],
            [4750, 5249.99, 225.00, 425.00],
            [5250, 5749.99, 247.50, 447.50],
            [5750, 6249.99, 270.00, 470.00],
            [6250, 6749.99, 292.50, 492.50],
            [6750, 7249.99, 315.00, 515.00],
            [7250, 7749.99, 337.50, 537.50],
            [7750, 8249.99, 360.00, 560.00],
            [8250, 8749.99, 382.50, 582.50],
            [8750, 9249.99, 405.00, 605.00],
            [9250, 9749.99, 427.50, 627.50],
            [9750, 10249.99, 450.00, 650.00],
            [10250, 10749.99, 472.50, 672.50],
            [10750, 11249.99, 495.00, 695.00],
            [11250, 11749.99, 517.50, 717.50],
            [11750, 12249.99, 540.00, 740.00],
            [12250, 12749.99, 562.50, 762.50],
            [12750, 13249.99, 585.00, 785.00],
            [13250, 13749.99, 607.50, 807.50],
            [13750, 14249.99, 630.00, 830.00],
            [14250, 14749.99, 652.50, 852.50],
            [14750, 15249.99, 675.00, 875.00],
            [15250, 15749.99, 697.50, 897.50],
            [15750, 16249.99, 720.00, 920.00],
            [16250, 16749.99, 742.50, 942.50],
            [16750, 17249.99, 765.00, 965.00],
            [17250, 17749.99, 787.50, 987.50],
            [17750, 18249.99, 810.00, 1010.00],
            [18250, 18749.99, 832.50, 1032.50],
            [18750, 19249.99, 855.00, 1055.00],
            [19250, 19749.99, 877.50, 1077.50],
            [19750, 20249.99, 900.00, 1100.00],
            [20250, 20749.99, 922.50, 1122.50],
            [20750, 21249.99, 945.00, 1145.00],
            [21250, 21749.99, 967.50, 1167.50],
            [21750, 22249.99, 990.00, 1190.00],
            [22250, 22749.99, 1012.50, 1212.50],
            [22750, 23249.99, 1035.00, 1235.00],
            [23250, 23749.99, 1057.50, 1257.50],
            [23750, 24249.99, 1080.00, 1280.00],
            [24250, 24749.99, 1102.50, 1302.50],
            [24750, 25249.99, 1125.00, 1325.00],
            [25250, 25749.99, 1147.50, 1347.50],
            [25750, 26249.99, 1170.00, 1370.00],
            [26250, 26749.99, 1192.50, 1392.50],
            [26750, 27249.99, 1215.00, 1415.00],
            [27250, 27749.99, 1237.50, 1437.50],
            [27750, 28249.99, 1260.00, 1460.00],
            [28250, 28749.99, 1282.50, 1482.50],
            [28750, 29249.99, 1305.00, 1505.00],
            [29250, 29749.99, 1327.50, 1527.50],
            [29750, 999999.99, 1350.00, 1550.00],
        ];
        Database::insert('statutory_contribution_rules', [
            'rule_set_id' => $rulesetId,
            'organization_id' => $orgId,
            'agency' => 'SSS',
            'config' => json_encode(['brackets' => $sssBrackets], JSON_UNESCAPED_SLASHES),
            'employee_share_note' => 'EE share per salary bracket (monthly).',
            'employer_share_note' => 'ER share per salary bracket (monthly). Excludes EC/SSS sickness contributions.',
            'official_reference' => 'SSS contribution schedule 2025 (TO VERIFY at sss.gov.ph before production).',
            'verified_official' => 0,
        ]);

        // --- PhilHealth: 5% of monthly basic salary (floor/ceiling), split 50/50. UNVERIFIED.
        Database::insert('statutory_contribution_rules', [
            'rule_set_id' => $rulesetId,
            'organization_id' => $orgId,
            'agency' => 'PHILHEALTH',
            'config' => json_encode(['rate' => 0.05, 'floor' => 10000, 'ceiling' => 100000], JSON_UNESCAPED_SLASHES),
            'employee_share_note' => '50% of the computed monthly premium.',
            'employer_share_note' => '50% of the computed monthly premium.',
            'official_reference' => 'PhilHealth premium rate 5% (2024 schedule; TO VERIFY at philhealth.gov.ph).',
            'verified_official' => 0,
        ]);

        // --- Pag-IBIG: 2% EE (cap PHP 100/month), 2% ER (cap 100). UNVERIFIED.
        Database::insert('statutory_contribution_rules', [
            'rule_set_id' => $rulesetId,
            'organization_id' => $orgId,
            'agency' => 'PAGIBIG',
            'config' => json_encode(['rate' => 0.02, 'cap' => 100], JSON_UNESCAPED_SLASHES),
            'employee_share_note' => '2% of monthly compensation, capped at PHP 100.',
            'employer_share_note' => '2% of monthly compensation, capped at PHP 100.',
            'official_reference' => 'Pag-IBIG Fund contribution table (TO VERIFY at pagibigfund.gov.ph).',
            'verified_official' => 0,
        ]);

        // --- BIR withholding tax: TRAIN + CREATE-adjusted 2023 monthly table, and
        //     a derived semi-monthly approximation. UNVERIFIED.
        $monthlyBrackets = [
            [0, 20832.99, 0, 0, 0],
            [20833, 33332.99, 0, 0.15, 20833],
            [33333, 66666.99, 1875, 0.20, 33333],
            [66667, 166666.99, 8541.80, 0.25, 66667],
            [166667, 666666.99, 33541.80, 0.30, 166667],
            [666667, 999999.99, 183541.80, 0.32, 666667],
            [1000000, -1, 503541.80, 0.35, 1000000],
        ];
        $semiMonthlyBrackets = [
            [0, 10416.99, 0, 0, 0],
            [10417, 16666.99, 0, 0.15, 10417],
            [16667, 33333.99, 937.50, 0.20, 16667],
            [33334, 83333.99, 4270.90, 0.25, 33334],
            [83334, 333333.99, 16770.90, 0.30, 83334],
            [333334, 499999.99, 91770.90, 0.32, 333334],
            [500000, -1, 251770.90, 0.35, 500000],
        ];
        Database::insert('statutory_contribution_rules', [
            'rule_set_id' => $rulesetId,
            'organization_id' => $orgId,
            'agency' => 'BIR_TAX',
            'config' => json_encode([
                'monthly_brackets' => $monthlyBrackets,
                'semi_monthly_brackets' => $semiMonthlyBrackets,
            ], JSON_UNESCAPED_SLASHES),
            'employee_share_note' => 'Withheld from employee, remitted by employer.',
            'employer_share_note' => 'N/A - employer withholding obligation only.',
            'official_reference' => 'BIR TRAIN withholding tax tables (REVISED 2023; TO VERIFY at bir.gov.ph).',
            'verified_official' => 0,
        ]);
    }
}
