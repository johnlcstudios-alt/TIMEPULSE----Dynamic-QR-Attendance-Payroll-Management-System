<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\AuthException;
use App\Core\Exceptions\ForbiddenException;

/**
 * Authentication state for the current request plus permission checks.
 * The session stores only the user id; the user row is re-verified against
 * the database on every request (so suspensions take effect immediately).
 */
final class Auth
{
    private static ?array $user = null;
    private static ?array $membership = null;
    private static ?array $organization = null;
    private static ?Rbac $rbac = null;

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $userId = Session::get('user_id');
        if ($userId === null) {
            return null;
        }
        $user = Database::selectOne(
            'SELECT u.* FROM users u WHERE u.id = ? AND u.deleted_at IS NULL',
            [$userId]
        );
        if ($user === null || $user['status'] !== 'active') {
            self::logout();
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int)$user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isPlatformAdmin(): bool
    {
        $user = self::user();
        return $user !== null && (int)($user['is_platform_admin'] ?? 0) === 1;
    }

    /**
     * Current organization membership (org users only).
     */
    public static function membership(): ?array
    {
        if (self::$membership !== null) {
            return self::$membership;
        }
        $membershipId = Session::get('membership_id');
        if ($membershipId === null) {
            return null;
        }
        $membership = Database::selectOne(
            'SELECT m.* FROM organization_memberships m
             JOIN organizations o ON o.id = m.organization_id
             WHERE m.id = ? AND m.user_id = ? AND m.status = "active" AND o.status = "active" AND o.deleted_at IS NULL',
            [$membershipId, self::id()]
        );
        if ($membership === null) {
            return null;
        }
        self::$membership = $membership;
        return $membership;
    }

    public static function organization(): ?array
    {
        if (self::$organization !== null) {
            return self::$organization;
        }
        $membership = self::membership();
        if ($membership === null) {
            return null;
        }
        $org = Database::selectOne(
            'SELECT * FROM organizations WHERE id = ? AND status = "active" AND deleted_at IS NULL',
            [$membership['organization_id']]
        );
        if ($org === null) {
            return null;
        }
        self::$organization = $org;
        return $org;
    }

    public static function organizationId(): ?int
    {
        $membership = self::membership();
        return $membership === null ? null : (int)$membership['organization_id'];
    }

    /** The employee record linked to the signed-in user (employee portal). */
    public static function employee(): ?array
    {
        $membership = self::membership();
        if ($membership === null || $membership['employee_id'] === null) {
            return null;
        }
        return Database::selectOne(
            'SELECT * FROM employees WHERE id = ? AND organization_id = ? AND status = "active"',
            [$membership['employee_id'], $membership['organization_id']]
        );
    }

    public static function employeeId(): ?int
    {
        $employee = self::employee();
        return $employee === null ? null : (int)$employee['id'];
    }

    /**
     * True when this session acts through the employee self-service portal
     * (a membership whose role set is limited to "employee").
     */
    public static function isEmployeePortal(): bool
    {
        $membership = self::membership();
        if ($membership === null) {
            return false;
        }
        if (Session::get('portal') === 'organization' && !self::isOnlyEmployeeRole()) {
            return false;
        }
        if (Session::get('portal') === 'employee') {
            return true;
        }
        return self::isOnlyEmployeeRole();
    }

    private static function isOnlyEmployeeRole(): bool
    {
        $roles = self::rbac()->roleSlugs();
        return $roles !== [] && $roles === ['employee'];
    }

    public static function rbac(): Rbac
    {
        if (self::$rbac === null) {
            self::$rbac = new Rbac();
        }
        return self::$rbac;
    }

    public static function can(string $permission): bool
    {
        return self::rbac()->can($permission);
    }

    public static function assert(string $permission): void
    {
        if (!self::can($permission)) {
            throw new ForbiddenException('You do not have permission to perform this action.');
        }
    }

    /**
     * Log a user in: creates a DB session record and regenerates the PHP id.
     */
    public static function login(array $user, ?int $membershipId = null, ?string $portal = null): void
    {
        Session::regenerate();
        Session::set('user_id', (int)$user['id']);
        if ($membershipId !== null) {
            Session::set('membership_id', $membershipId);
        }
        if ($portal !== null) {
            Session::set('portal', $portal);
        }
        Database::insert('user_sessions', [
            'user_id' => (int)$user['id'],
            'session_id_hash' => hash('sha256', Session::id()),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => now_utc(),
            'last_activity_at' => now_utc(),
        ]);
        Database::update('users', ['last_login_at' => now_utc(), 'failed_login_count' => 0, 'locked_until' => null], 'id = ?', [$user['id']]);
    }

    public static function logout(): void
    {
        $userId = Session::get('user_id');
        if ($userId !== null) {
            Database::update('user_sessions', ['revoked_at' => now_utc()], 'session_id_hash = ?', [hash('sha256', Session::id())]);
        }
        Session::destroy();
        self::$user = null;
        self::$membership = null;
        self::$organization = null;
        self::$rbac = null;
    }

    /** Ensure the PHP session still matches a live DB session record. */
    public static function verifySessionRecord(): void
    {
        $userId = Session::get('user_id');
        if ($userId === null) {
            return;
        }
        $record = Database::selectOne(
            'SELECT id FROM user_sessions WHERE session_id_hash = ? AND user_id = ? AND revoked_at IS NULL',
            [hash('sha256', Session::id()), $userId]
        );
        if ($record === null) {
            // Session was revoked elsewhere (or DB was reset) - force logout.
            Session::destroy();
            self::$user = null;
        } else {
            Database::update('user_sessions', ['last_activity_at' => now_utc()], 'id = ?', [$record['id']]);
        }
    }
}
