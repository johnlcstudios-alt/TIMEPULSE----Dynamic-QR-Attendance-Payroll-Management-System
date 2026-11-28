<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Services\DynamicQR\QrCredentialService;
use Tests\TestCase;

final class QrCredentialSecurityTest extends TestCase
{
    private QrCredentialService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new QrCredentialService();
    }

    private int $kioskId;

    protected function seedKiosk(int $orgId): int
    {
        $this->kioskId = \App\Core\Database::insert('attendance_kiosks', [
            'organization_id' => $orgId, 'name' => 'K', 'device_identifier' => 'k' . $orgId,
            'secret_hash' => password_hash('s', PASSWORD_ARGON2ID), 'status' => 'active',
        ]);
        return $this->kioskId;
    }

    public function testIssuedTokenIsHashedNotStored(): void
    {
        $tenants = $this->seedTwoTenants();
        $result = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');

        $token = $result['token'];
        $this->assertNotEmpty($token);
        $this->assertSame(64, strlen($token)); // 32 random bytes

        $row = \App\Core\Database::selectOne('SELECT * FROM qr_credentials WHERE token_hash = ?', [hash('sha256', $token)]);
        $this->assertNotNull($row, 'credential row must exist by hash');
        // The raw token never appears in the database row.
        foreach ($row as $column => $value) {
            $this->assertStringNotContainsString($token, (string)$value, 'raw token must not be stored');
        }
        $this->assertSame('active', $row['status']);
    }

    public function testIssuingRevokesPriorActiveCredentials(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);
        $first = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        $second = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');

        $firstRow = \App\Core\Database::selectOne('SELECT * FROM qr_credentials WHERE token_hash = ?', [hash('sha256', $first['token'])]);
        $this->assertSame('revoked', $firstRow['status'], 'old credential must be revoked when a new one is issued');

        // The revoked token cannot be consumed.
        $this->assertNull($this->service->consumeAtomically(hash('sha256', $first['token']), $this->kioskId));
        // The current one can.
        $this->assertNotNull($this->service->consumeAtomically(hash('sha256', $second['token']), $this->kioskId));
    }

    public function testExpiredTokenCannotBeConsumed(): void
    {
        $tenants = $this->seedTwoTenants();
        $result = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        // Backdate expiry to simulate the passage of time.
        \App\Core\Database::run(
            "UPDATE qr_credentials SET expires_at = ? WHERE token_hash = ?",
            [gmdate('Y-m-d H:i:s', time() - 3600), hash('sha256', $result['token'])]
        );
        $this->assertNull($this->service->consumeAtomically(hash('sha256', $result['token']), 1));
        $row = \App\Core\Database::selectOne('SELECT status FROM qr_credentials WHERE token_hash = ?', [hash('sha256', $result['token'])]);
        $this->assertSame('active', $row['status'], 'expired credentials are marked expired only on consumption attempts');
    }

    public function testSingleUseConsumptionIsAtomic(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);
        $result = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        $hash = hash('sha256', $result['token']);

        $this->assertNotNull($this->service->consumeAtomically($hash, $this->kioskId));
        // Second consumption attempt must fail.
        $this->assertNull($this->service->consumeAtomically($hash, $this->kioskId));
        $row = \App\Core\Database::selectOne('SELECT status FROM qr_credentials WHERE token_hash = ?', [$hash]);
        $this->assertSame('consumed', $row['status']);
    }

    public function testUnknownOrTamperedTokenIsRejected(): void
    {
        $tenants = $this->seedTwoTenants();
        $result = $this->service->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1');
        $tampered = substr($result['token'], 0, 62) . 'ff';

        $this->assertNull($this->service->consumeAtomically(hash('sha256', $tampered), 1));
        $this->assertNull($this->service->consumeAtomically(hash('sha256', bin2hex(random_bytes(32))), 1));
    }

    public function testQrSvgContainsPayloadOnly(): void
    {
        $payload = json_encode(['version' => 1, 'type' => 'attendance', 'credential' => 'secrettoken123']);
        $svg = $this->service->renderQrSvg($payload);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString('secrettoken123', $svg, 'SVG contains QR modules, not plaintext payload');
    }

    public function testSettingsBounds(): void
    {
        $tenants = $this->seedTwoTenants();
        \App\Core\Database::update('organization_settings', ['qr_ttl_seconds' => 500, 'qr_refresh_seconds' => 1], 'organization_id = ?', [$tenants['orgA']]);
        $settings = $this->service->settingsFor($tenants['orgA']);
        $this->assertLessThanOrEqual(QrCredentialService::MAX_TTL_SECONDS, $settings['ttl']);
        $this->assertGreaterThanOrEqual(QrCredentialService::MIN_TTL_SECONDS, $settings['ttl']);
        $this->assertLessThanOrEqual(QrCredentialService::MAX_REFRESH_SECONDS, $settings['refresh']);
        $this->assertGreaterThanOrEqual(QrCredentialService::MIN_REFRESH_SECONDS, $settings['refresh']);
    }
}
