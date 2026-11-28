<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 * Boots the application against the dedicated test database and ensures
 * the schema + baseline seeders exist (fresh database = deterministic tests).
 */

require dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

use App\Core\Database;
use App\Core\Env;

// Force the test database BEFORE Env::load caches values.
$_ENV['DB_DATABASE'] = 'timepulse_test';
Env::load(BASE_PATH);

// Ensure env helper reads from $_ENV.
App\Core\Env::set('DB_DATABASE', 'timepulse_test');
App\Core\Env::set('APP_ENV', 'testing');

$root = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), Env::get('DB_PORT', '3306')),
    Env::get('DB_USERNAME', 'root'),
    Env::get('DB_PASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$root->exec('CREATE DATABASE IF NOT EXISTS `timepulse_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

// Run migrations + baseline seeders (idempotent).
run_cli('php bin/migrate.php');
run_cli('php bin/seed.php RbacSeeder');
run_cli('php bin/seed.php PayrollConfigSeeder');

function run_cli(string $command): void
{
    $cwd = BASE_PATH;
    $cmd = 'cd /d ' . escapeshellarg($cwd) . ' && ' . $command . ' 2>&1';
    exec($cmd, $output, $exit);
    if ($exit !== 0) {
        fwrite(STDERR, "Bootstrap command failed: {$command}\n" . implode("\n", $output) . "\n");
        exit(1);
    }
}

/**
 * Test helper: reset tenant-relevant tables between test classes.
 */
function tp_truncate_tenant_tables(): void
{
    $pdo = Database::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ([
        'payslips', 'payroll_deduction_lines', 'payroll_earning_lines', 'payroll_items', 'payroll_batches',
        'payroll_periods', 'loan_installments', 'employee_loans', 'payroll_adjustments',
        'statutory_contribution_rules', 'payroll_rules', 'payroll_rule_sets',
        'timesheet_approvals', 'timesheet_day_details', 'timesheet_entries', 'timesheet_periods',
        'leave_approvals', 'leave_requests', 'leave_balances', 'leave_types',
        'attendance_exceptions', 'attendance_adjustments', 'daily_attendance', 'attendance_events', 'qr_credentials', 'attendance_kiosks',
        'holidays', 'schedule_exceptions', 'employee_schedule_assignments', 'schedule_breaks', 'work_schedule_days', 'work_schedules',
        'compensation_components', 'compensation_profiles', 'employee_documents', 'employment_records', 'employees', 'positions', 'departments',
        'membership_roles', 'organization_memberships', 'announcements', 'organization_locations', 'organization_settings', 'organization_subscriptions', 'organizations',
        'audit_logs', 'notifications', 'idempotency_keys', 'login_attempts', 'password_reset_tokens', 'user_sessions', 'rate_limit_hits',
    ] as $table) {
        $pdo->exec("DELETE FROM `{$table}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
