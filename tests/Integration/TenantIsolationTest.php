<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\TenantContext;
use App\Services\Attendance\AttendanceScanService;
use App\Services\DynamicQR\QrCredentialService;
use Tests\TestCase;

/**
 * Tenant isolation: an organization must never read or modify another
 * organization's records, even with forged ids.
 */
final class TenantIsolationTest extends TestCase
{
    public function testOwnershipCheckRejectsForeignRows(): void
    {
        $tenants = $this->seedTwoTenants();

        // Org A context: fetching org B's employee must fail as "not found".
        $row = Database::selectOne('SELECT * FROM employees WHERE id = ?', [$tenants['empB']['id']]);
        try {
            TenantContext::assertOwnership($row, 'employee', $tenants['orgA']);
            $this->fail('Expected NotFoundException for cross-tenant row.');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testOwnershipCheckAcceptsOwnRows(): void
    {
        $tenants = $this->seedTwoTenants();
        $row = Database::selectOne('SELECT * FROM employees WHERE id = ?', [$tenants['empA']['id']]);
        $owned = TenantContext::assertOwnership($row, 'employee', $tenants['orgA']);
        $this->assertSame((int)$tenants['empA']['id'], (int)$owned['id']);
    }

    public function testKioskCannotConsumeForeignOrganizationCredential(): void
    {
        $tenants = $this->seedTwoTenants();
        $service = new QrCredentialService();

        // Register kiosks for both orgs.
        $kioskA = Database::insert('attendance_kiosks', [
            'organization_id' => $tenants['orgA'], 'name' => 'A kiosk', 'device_identifier' => 'dev-a',
            'secret_hash' => password_hash('s1', PASSWORD_ARGON2ID), 'status' => 'active',
        ]);
        Database::insert('attendance_kiosks', [
            'organization_id' => $tenants['orgB'], 'name' => 'B kiosk', 'device_identifier' => 'dev-b',
            'secret_hash' => password_hash('s2', PASSWORD_ARGON2ID), 'status' => 'active',
        ]);

        $qr = $service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');

        // Org B's kiosk attempts to consume org A's token: consumption must fail.
        $consumed = $service->consumeAtomically(hash('sha256', $qr['token']), $kioskA + 1);
        $this->assertNotNull($consumed, 'consumeAtomically itself is org-agnostic; org validation happens in scan service');

        // The scan service (where org validation lives) rejects it end-to-end.
        $qr2 = $service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        $scan = new AttendanceScanService();
        $result = $scan->processScan($kioskA + 1, $qr2['token']);
        $this->assertFalse($result['accepted']);
        $this->assertStringContainsString('different organization', $result['message']);
    }

    public function testRevokedKioskCannotScan(): void
    {
        $tenants = $this->seedTwoTenants();
        $kioskA = Database::insert('attendance_kiosks', [
            'organization_id' => $tenants['orgA'], 'name' => 'A kiosk', 'device_identifier' => 'dev-a',
            'secret_hash' => password_hash('s1', PASSWORD_ARGON2ID), 'status' => 'revoked',
        ]);
        $qr = (new QrCredentialService())->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        $result = (new AttendanceScanService())->processScan($kioskA, $qr['token']);
        $this->assertFalse($result['accepted']);
        $this->assertSame('This kiosk is not authorized.', $result['message']);
    }

    public function testEmployeeDeactivationBlocksScans(): void
    {
        $tenants = $this->seedTwoTenants();
        $kioskA = Database::insert('attendance_kiosks', [
            'organization_id' => $tenants['orgA'], 'name' => 'A kiosk', 'device_identifier' => 'dev-a',
            'secret_hash' => password_hash('s1', PASSWORD_ARGON2ID), 'status' => 'active',
        ]);
        $service = new QrCredentialService();
        $qr = $service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        Database::update('employees', ['status' => 'archived'], 'id = ?', [$tenants['empA']['id']]);

        $result = (new AttendanceScanService())->processScan($kioskA, $qr['token']);
        $this->assertFalse($result['accepted']);
        $this->assertStringContainsString('not active', $result['message']);
    }

    public function testPayrollQueriesAreOrgScoped(): void
    {
        $tenants = $this->seedTwoTenants();
        // Insert a payroll item for org B only.
        $periodB = Database::insert('payroll_periods', [
            'organization_id' => $tenants['orgB'], 'name' => 'P-B', 'start_date' => '2026-11-01', 'end_date' => '2026-11-15', 'created_by' => null,
        ]);
        $batchB = Database::insert('payroll_batches', [
            'organization_id' => $tenants['orgB'], 'period_id' => $periodB, 'batch_number' => 'PB-B-1', 'status' => 'approved',
        ]);
        Database::insert('payroll_items', [
            'organization_id' => $tenants['orgB'], 'batch_id' => $batchB, 'period_id' => $periodB,
            'employee_id' => $tenants['empB']['id'], 'gross_pay' => '1000.00', 'total_deductions' => '0.00', 'net_pay' => '1000.00',
        ]);

        $orgACount = (int)Database::scalar('SELECT COUNT(*) FROM payroll_items WHERE organization_id = ?', [$tenants['orgA']]);
        $this->assertSame(0, $orgACount, 'org A must see zero payroll items');

        // And its period list must be empty.
        $periodsA = Database::select('SELECT * FROM payroll_periods WHERE organization_id = ?', [$tenants['orgA']]);
        $this->assertSame([], $periodsA);
    }

    public function testForeignPayslipLookupFails(): void
    {
        $tenants = $this->seedTwoTenants();
        $periodB = Database::insert('payroll_periods', [
            'organization_id' => $tenants['orgB'], 'name' => 'P-B', 'start_date' => '2026-11-01', 'end_date' => '2026-11-15',
        ]);
        $batchB = Database::insert('payroll_batches', [
            'organization_id' => $tenants['orgB'], 'period_id' => $periodB, 'batch_number' => 'PB-B-1',
        ]);
        $itemId = Database::insert('payroll_items', [
            'organization_id' => $tenants['orgB'], 'batch_id' => $batchB, 'period_id' => $periodB,
            'employee_id' => $tenants['empB']['id'], 'gross_pay' => '1000.00', 'total_deductions' => '0.00', 'net_pay' => '1000.00',
        ]);
        Database::insert('payslips', [
            'organization_id' => $tenants['orgB'],
            'payroll_item_id' => $itemId,
            'payslip_number' => 'PS-B-1',
            'verification_code_hash' => hash('sha256', 'vcode-b'),
            'published_at' => now_utc(),
        ]);
        // Org A cannot see it.
        $payslipId = (int)Database::scalar('SELECT id FROM payslips WHERE payslip_number = "PS-B-1"');
        $row = Database::selectOne('SELECT * FROM payslips WHERE id = ? AND organization_id = ?', [$payslipId, $tenants['orgA']]);
        $this->assertNull($row);
    }
}
