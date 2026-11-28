<?php

declare(strict_types=1);

namespace App\Services\DynamicQR;

use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\RateLimiter;

/**
 * Dynamic QR credential issuance and consumption.
 *
 * Security design:
 *  - Tokens are cryptographically random (32 bytes), returned to the client once.
 *  - Only a SHA-256 hash is stored; the DB never holds the raw token.
 *  - Short server-enforced expiration (default 30s, configurable 10-120s).
 *  - Single-use: consumption is an atomic conditional UPDATE.
 *  - Prior active credentials are revoked when a new one is issued.
 *  - Raw tokens are never logged.
 */
final class QrCredentialService
{
    public const MIN_REFRESH_SECONDS = 10;
    public const MAX_REFRESH_SECONDS = 60;
    public const MIN_TTL_SECONDS = 15;
    public const MAX_TTL_SECONDS = 120;

    /**
     * Issue a new attendance credential for an employee.
     *
     * @return array{token:string, expires_at_utc:string, expires_in:int, refresh_after:int, svg:string}
     */
    public function issue(int $orgId, int $employeeId, string $ip): array
    {
        if (!RateLimiter::hit("qr:emp:{$employeeId}", 20)) {
            throw new BusinessRuleException('Too many QR requests. Please wait a moment before generating a new code.');
        }

        $settings = Database::selectOne('SELECT * FROM organization_settings WHERE organization_id = ?', [$orgId]);
        $ttl = max(self::MIN_TTL_SECONDS, min(self::MAX_TTL_SECONDS, (int)($settings['qr_ttl_seconds'] ?? 30)));
        $refresh = max(self::MIN_REFRESH_SECONDS, min(self::MAX_REFRESH_SECONDS, (int)($settings['qr_refresh_seconds'] ?? 15)));
        if ($refresh >= $ttl) {
            $refresh = max(self::MIN_REFRESH_SECONDS, $ttl - 5);
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $now = time();
        $expiresUtc = gmdate('Y-m-d H:i:s', $now + $ttl);

        Database::transaction(function () use ($orgId, $employeeId, $tokenHash, $ttl, $expiresUtc, $now) {
            // Revoke any still-active credentials for this employee (single active QR).
            Database::run(
                "UPDATE qr_credentials SET status = 'revoked', revoked_reason = 'superseded'
                 WHERE employee_id = ? AND status = 'active' AND expires_at > ?",
                [$employeeId, gmdate('Y-m-d H:i:s', $now)]
            );
            Database::insert('qr_credentials', [
                'organization_id' => $orgId,
                'employee_id' => $employeeId,
                'token_hash' => $tokenHash,
                'issued_at' => gmdate('Y-m-d H:i:s', $now),
                'expires_at' => $expiresUtc,
                'status' => 'active',
                'created_at' => now_utc(),
            ]);
            // Opportunistic cleanup of long-expired credentials.
            Database::run(
                "UPDATE qr_credentials SET status = 'expired' WHERE status = 'active' AND expires_at <= ?",
                [gmdate('Y-m-d H:i:s', $now)]
            );
        });

        $payload = json_encode([
            'version' => 1,
            'type' => 'attendance',
            'credential' => $token,
        ], JSON_UNESCAPED_SLASHES);

        return [
            'token' => $token,
            'expires_at_utc' => $expiresUtc,
            'expires_in' => $ttl,
            'refresh_after' => $refresh,
            'svg' => $this->renderQrSvg($payload),
        ];
    }

    /**
     * Render a QR code as SVG (bacon/bacon-qr-code, pure PHP).
     */
    public function renderQrSvg(string $payload, int $size = 320): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 2),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $writer = new \BaconQrCode\Writer($renderer);
        return $writer->writeString($payload, 'UTF-8');
    }

    /**
     * Atomic consumption of a credential token inside the caller's transaction.
     * Uses a conditional UPDATE so concurrent scans can never both consume.
     *
     * @return array|null The consumed credential row, or null when not consumable.
     */
    public function consumeAtomically(string $tokenHash, int $kioskId): ?array
    {
        $nowUtc = gmdate('Y-m-d H:i:s');
        $updated = Database::run(
            "UPDATE qr_credentials
             SET status = 'consumed', consumed_at = ?, consumed_by_kiosk_id = ?
             WHERE token_hash = ? AND status = 'active' AND expires_at > ?
               AND EXISTS (SELECT 1 FROM employees e WHERE e.id = qr_credentials.employee_id AND e.status = 'active')",
            [$nowUtc, $kioskId, $tokenHash, $nowUtc]
        );
        if ($updated->rowCount() !== 1) {
            return null;
        }
        return Database::selectOne('SELECT * FROM qr_credentials WHERE token_hash = ?', [$tokenHash]);
    }

    public function settingsFor(int $orgId): array
    {
        $settings = Database::selectOne('SELECT * FROM organization_settings WHERE organization_id = ?', [$orgId]);
        $ttl = max(self::MIN_TTL_SECONDS, min(self::MAX_TTL_SECONDS, (int)($settings['qr_ttl_seconds'] ?? 30)));
        $refresh = max(self::MIN_REFRESH_SECONDS, min(self::MAX_REFRESH_SECONDS, (int)($settings['qr_refresh_seconds'] ?? 15)));
        return ['ttl' => $ttl, 'refresh' => min($refresh, $ttl - 5)];
    }
}
