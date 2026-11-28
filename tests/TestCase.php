<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base test case with shared org/employee fixture helpers.
 */
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Fresh tenant data per test for isolation.
        tp_truncate_tenant_tables();
    }

    protected function tearDown(): void
    {
        tp_truncate_tenant_tables();
    }

    /**
     * Create two organizations with one employee each (and a shared user
     * linkage for cross-tenant checks). Returns org/employee ids.
     */
    protected function seedTwoTenants(): array
    {
        $orgA = \App\Core\Database::insert('organizations', [
            'name' => 'Tenant A', 'slug' => 'tenant-a', 'status' => 'active', 'timezone' => 'Asia/Manila', 'currency' => 'PHP', 'created_at' => now_utc(),
        ]);
        \App\Core\Database::insert('organization_settings', ['organization_id' => $orgA]);
        $orgB = \App\Core\Database::insert('organizations', [
            'name' => 'Tenant B', 'slug' => 'tenant-b', 'status' => 'active', 'timezone' => 'Asia/Manila', 'currency' => 'PHP', 'created_at' => now_utc(),
        ]);
        \App\Core\Database::insert('organization_settings', ['organization_id' => $orgB]);

        $empA = $this->createEmployee($orgA, 'TA-0001', 'Alice', 'One', 'hourly', ['hourly_rate' => '100.0000']);
        $empB = $this->createEmployee($orgB, 'TB-0001', 'Bob', 'Two', 'hourly', ['hourly_rate' => '100.0000']);

        $this->createSchedule($orgA, $empA['id']);
        $this->createSchedule($orgB, $empB['id']);

        return ['orgA' => $orgA, 'orgB' => $orgB, 'empA' => $empA, 'empB' => $empB];
    }

    protected function createEmployee(int $orgId, string $number, string $first, string $last, string $salaryType, array $rates): array
    {
        $id = \App\Core\Database::insert('employees', [
            'organization_id' => $orgId,
            'employee_number' => $number,
            'first_name' => $first,
            'last_name' => $last,
            'status' => 'active',
            'created_at' => now_utc(),
        ]);
        \App\Core\Database::insert('compensation_profiles', array_merge([
            'organization_id' => $orgId,
            'employee_id' => $id,
            'salary_type' => $salaryType,
            'monthly_rate' => 0,
            'daily_rate' => 0,
            'hourly_rate' => 0,
            'daily_hours' => 8,
            'effective_from' => '2026-01-01',
            'is_current' => 1,
        ], $rates));
        return ['id' => $id, 'org_id' => $orgId, 'employee_number' => $number];
    }

    protected function createSchedule(int $orgId, int $employeeId, string $start = '08:00:00', string $end = '17:00:00'): int
    {
        $scheduleId = \App\Core\Database::insert('work_schedules', [
            'organization_id' => $orgId, 'name' => 'Std ' . $orgId, 'schedule_type' => 'regular', 'grace_minutes' => 5,
        ]);
        for ($day = 0; $day <= 6; $day++) {
            \App\Core\Database::insert('work_schedule_days', [
                'schedule_id' => $scheduleId,
                'day_of_week' => $day,
                'is_working_day' => ($day >= 1 && $day <= 6) ? 1 : 0,
                'shift_start' => ($day >= 1 && $day <= 6) ? $start : null,
                'shift_end' => ($day >= 1 && $day <= 6) ? $end : null,
                'break_minutes' => 60,
            ]);
        }
        \App\Core\Database::insert('employee_schedule_assignments', [
            'organization_id' => $orgId,
            'employee_id' => $employeeId,
            'schedule_id' => $scheduleId,
            'effective_from' => '2026-01-01',
            'is_current' => 1,
        ]);
        return $scheduleId;
    }

    protected function approveRuleSet(int $orgId): int
    {
        $ruleSet = \App\Core\Database::selectOne(
            "SELECT id FROM payroll_rule_sets WHERE organization_id = ? AND status = 'draft' ORDER BY version DESC LIMIT 1",
            [$orgId]
        );
        if ($ruleSet === null) {
            \Database\Seeders\PayrollConfigSeeder::seedForOrgPublic($orgId);
            $ruleSet = \App\Core\Database::selectOne(
                "SELECT id FROM payroll_rule_sets WHERE organization_id = ? ORDER BY version DESC LIMIT 1",
                [$orgId]
            );
        }
        \App\Core\Database::update('payroll_rule_sets', ['status' => 'approved', 'approved_at' => now_utc()], 'id = ?', [$ruleSet['id']]);
        return (int)$ruleSet['id'];
    }
}
