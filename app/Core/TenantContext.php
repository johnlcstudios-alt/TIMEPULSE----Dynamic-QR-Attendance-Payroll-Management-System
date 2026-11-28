<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\AuthException;
use App\Core\Exceptions\ForbiddenException;

/**
 * Centralized tenant context.
 *
 * The organization id is ALWAYS resolved from the authenticated user's
 * verified membership - never from client input. Repositories call
 * TenantContext::requireOrganizationId() to scope every tenant query.
 */
final class TenantContext
{
    private static ?array $org = null;

    public static function organizationId(): ?int
    {
        return Auth::organizationId();
    }

    public static function organization(): ?array
    {
        return Auth::organization();
    }

    /**
     * Organization id for tenant-scoped operations; throws when absent.
     */
    public static function requireOrganizationId(): int
    {
        $id = self::organizationId();
        if ($id === null) {
            throw new AuthException('No active organization context for this session.');
        }
        return $id;
    }

    /**
     * Effective timezone for calendar interpretation of dates.
     */
    public static function timezone(): string
    {
        $org = self::organization();
        return $org['timezone'] ?? 'Asia/Manila';
    }

    public static function currency(): string
    {
        $org = self::organization();
        return $org['currency'] ?? 'PHP';
    }

    /**
     * Assert that a tenant row belongs to the current organization (or an
     * explicitly provided one, used by services/tests without a session).
     * Returns the row when ownership checks out; throws otherwise.
     */
    public static function assertOwnership(?array $row, string $what = 'resource', ?int $expectedOrgId = null): array
    {
        if ($row === null) {
            throw new Exceptions\NotFoundException("{$what} not found.");
        }
        $orgId = $expectedOrgId ?? self::organizationId();
        if ($orgId === null || (int)($row['organization_id'] ?? -1) !== $orgId) {
            // Deliberately indistinguishable from "not found" to avoid probing.
            throw new Exceptions\NotFoundException("{$what} not found.");
        }
        return $row;
    }

    /** Fetch a tenant-owned row by id and assert ownership. */
    public static function findOwned(string $table, int $id, string $what = 'resource'): array
    {
        $row = Database::selectOne("SELECT * FROM `{$table}` WHERE id = ?", [$id]);
        return self::assertOwnership($row, $what);
    }
}
