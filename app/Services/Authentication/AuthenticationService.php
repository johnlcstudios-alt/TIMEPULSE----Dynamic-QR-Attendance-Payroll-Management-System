<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Services\Mailer;
use App\Services\NotificationService;

/**
 * Core authentication use-cases: login, throttling, password reset,
 * password change, organization registration.
 */
final class AuthenticationService
{
    // ------------------------------------------------------------------
    // Login
    // ------------------------------------------------------------------

    /**
     * Attempt a user login. Throws BusinessRuleException on failure.
     * @return array The authenticated user row.
     */
    public function attemptLogin(string $email, string $password, string $ip, string $userAgent): array
    {
        $email = strtolower(trim($email));

        if (!RateLimiter::hit('login:ip:' . $ip, 30)) {
            Logger::security('Login rate limit hit (IP)', ['ip' => $ip]);
            throw new BusinessRuleException('Too many login attempts from your network. Please try again in a minute.');
        }

        $user = Database::selectOne('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);

        // Uniform failure messages: never reveal whether the account exists.
        $genericError = 'These credentials do not match our records.';

        if ($user === null) {
            $this->recordAttempt($email, $ip, $userAgent, false, 'unknown_email');
            throw new BusinessRuleException($genericError);
        }

        if ($user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
            $this->recordAttempt($email, $ip, $userAgent, false, 'locked');
            $minutes = (int)ceil((strtotime($user['locked_until']) - time()) / 60);
            throw new BusinessRuleException("This account is temporarily locked due to failed sign-in attempts. Try again in {$minutes} minute(s).");
        }

        if (!password_verify($password, $user['password_hash'])) {
            $this->recordAttempt($email, $ip, $userAgent, false, 'bad_password');
            $failed = (int)$user['failed_login_count'] + 1;
            $update = ['failed_login_count' => $failed];
            if ($failed >= 5) {
                // Progressive lockout: 5 fails -> 5 minutes, then 15, then 30.
                $lockMinutes = min(30, 5 * (int)floor($failed / 5));
                $update['locked_until'] = gmdate('Y-m-d H:i:s', time() + $lockMinutes * 60);
                Logger::security('Account locked after failed logins', ['user_id' => $user['id'], 'ip' => $ip]);
            }
            Database::update('users', $update, 'id = ?', [$user['id']]);
            throw new BusinessRuleException($genericError);
        }

        if ($user['status'] !== 'active') {
            $this->recordAttempt($email, $ip, $userAgent, false, 'inactive');
            throw new BusinessRuleException('This account is not active. Please contact your administrator.');
        }

        $this->recordAttempt($email, $ip, $userAgent, true, null);
        Audit::record('user_login', 'authentication', 'user', $user['id']);
        return $user;
    }

    private function recordAttempt(string $email, string $ip, string $userAgent, bool $success, ?string $reason): void
    {
        Database::insert('login_attempts', [
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => substr($userAgent, 0, 255),
            'success' => $success ? 1 : 0,
            'reason' => $reason,
            'attempted_at' => now_utc(),
        ]);
    }

    /**
     * Resolve the primary organization membership for a user after login.
     * Prefers an active membership in an active organization; falls back to
     * any membership (to surface a pending-organization screen).
     */
    public function resolveMembership(array $user): ?array
    {
        return Database::selectOne(
            'SELECT m.*, o.status AS org_status, o.name AS org_name
             FROM organization_memberships m
             JOIN organizations o ON o.id = m.organization_id
             WHERE m.user_id = ? AND o.deleted_at IS NULL
             ORDER BY (m.status = "active" AND o.status = "active") DESC, m.id ASC
             LIMIT 1',
            [$user['id']]
        ) ?: null;
    }

    // ------------------------------------------------------------------
    // Password reset
    // ------------------------------------------------------------------

    public function requestPasswordReset(string $email, string $ip): void
    {
        $email = strtolower(trim($email));
        if (!RateLimiter::hit('pwreset:ip:' . $ip, 5)) {
            throw new BusinessRuleException('Too many reset requests. Please try again later.');
        }

        $user = Database::selectOne('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
        // Always respond identically whether or not the account exists.
        if ($user === null) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        Database::insert('password_reset_tokens', [
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
            'requested_ip' => $ip,
            'created_at' => now_utc(),
        ]);

        $resetUrl = $this->appBaseUrl() . '/reset-password?token=' . $token . '&email=' . urlencode($email);
        $bodyHtml = View::email('password_reset', ['name' => $user['name'] ?? $email, 'resetUrl' => $resetUrl]);
        Mailer::queue($email, 'Reset your TIMEPULSE password', $bodyHtml);
        Audit::record('password_reset_requested', 'authentication', 'user', $user['id']);
    }

    /**
     * Reset the password using a valid token. Throws on invalid/expired.
     */
    public function resetPassword(string $email, string $token, string $newPassword): void
    {
        $email = strtolower(trim($email));
        $row = Database::selectOne(
            'SELECT * FROM password_reset_tokens WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [$email, hash('sha256', $token), now_utc()]
        );
        if ($row === null) {
            throw new BusinessRuleException('This password reset link is invalid or has expired.');
        }
        $user = Database::selectOne('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
        if ($user === null) {
            throw new BusinessRuleException('This password reset link is invalid or has expired.');
        }

        Database::transaction(function () use ($row, $user, $newPassword) {
            Database::update('users', [
                'password_hash' => password_hash($newPassword, PASSWORD_ARGON2ID),
                'failed_login_count' => 0,
                'locked_until' => null,
                'must_change_password' => 0,
                'password_changed_at' => now_utc(),
            ], 'id = ?', [$user['id']]);
            Database::update('password_reset_tokens', ['used_at' => now_utc()], 'id = ?', [$row['id']]);
            // Revoke all sessions.
            Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id = ? AND revoked_at IS NULL', [$user['id']]);
        });

        NotificationService::send((int)$user['id'], 'password_changed', 'Your password was changed', 'Your TIMEPULSE password was reset using a recovery link. If this was not you, contact support immediately.', null, null);
        Audit::record('password_reset_completed', 'authentication', 'user', $user['id']);
    }

    // ------------------------------------------------------------------
    // Change password
    // ------------------------------------------------------------------

    public function changePassword(array $user, string $currentPassword, string $newPassword): void
    {
        if (!password_verify($currentPassword, $user['password_hash'])) {
            throw new BusinessRuleException('Your current password is incorrect.');
        }
        if ($currentPassword === $newPassword) {
            throw new BusinessRuleException('The new password must be different from the current password.');
        }
        Database::update('users', [
            'password_hash' => password_hash($newPassword, PASSWORD_ARGON2ID),
            'must_change_password' => 0,
            'password_changed_at' => now_utc(),
        ], 'id = ?', [$user['id']]);
        NotificationService::send((int)$user['id'], 'password_changed', 'Your password was changed', 'Your TIMEPULSE password was updated.', null, $user['is_platform_admin'] ? null : null);
        Audit::record('password_changed', 'authentication', 'user', $user['id']);
    }

    // ------------------------------------------------------------------
    // Organization registration
    // ------------------------------------------------------------------

    /**
     * Register a new organization with its owner account.
     * The organization starts in "pending" status awaiting platform approval.
     * @return array{organizationId:int, userId:int}
     */
    public function registerOrganization(array $data): array
    {
        $slug = $this->uniqueSlug($data['organization_name']);

        $userId = null;
        $organizationId = Database::transaction(function () use ($data, $slug, &$userId) {
            // Owner account (or link to an existing account with the same email).
            $existing = Database::selectOne('SELECT * FROM users WHERE email = ?', [strtolower($data['email'])]);
            if ($existing !== null) {
                // An account with this email already exists - do not take it over.
                $membershipCount = (int)Database::scalar(
                    'SELECT COUNT(*) FROM organization_memberships WHERE user_id = ?',
                    [$existing['id']]
                );
                if ($membershipCount > 0 || (int)$existing['is_platform_admin'] === 1) {
                    throw new BusinessRuleException('An account with this email already exists and is already in use. Please use a different email or sign in.');
                }
                $userId = (int)$existing['id'];
            } else {
                $userId = Database::insert('users', [
                    'email' => strtolower($data['email']),
                    'password_hash' => password_hash($data['password'], PASSWORD_ARGON2ID),
                    'name' => $data['owner_name'],
                    'status' => 'active',
                    'created_at' => now_utc(),
                ]);
            }

            $organizationId = Database::insert('organizations', [
                'name' => $data['organization_name'],
                'slug' => $slug,
                'business_info' => $data['business_info'] ?? null,
                'contact_email' => strtolower($data['contact_email'] ?? $data['email']),
                'contact_phone' => $data['contact_phone'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'country' => $data['country'] ?? 'Philippines',
                'timezone' => $data['timezone'] ?? 'Asia/Manila',
                'currency' => $data['currency'] ?? 'PHP',
                'status' => 'pending',
                'created_by' => $userId,
                'created_at' => now_utc(),
            ]);

            Database::insert('organization_settings', ['organization_id' => $organizationId]);

            $membershipId = Database::insert('organization_memberships', [
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'status' => 'active',
                'joined_at' => now_utc(),
            ]);
            Database::insert('membership_roles', [
                'membership_id' => $membershipId,
                'role_id' => (int)Database::scalar('SELECT id FROM roles WHERE slug = "org_owner"'),
            ]);

            return $organizationId;
        });

        Logger::info('Organization registered', ['org_id' => $organizationId, 'slug' => $slug]);
        Audit::record('organization_registered', 'organizations', 'organization', $organizationId, null, ['name' => $data['organization_name'], 'slug' => $slug]);
        return ['organizationId' => $organizationId, 'userId' => $userId];
    }

    private function uniqueSlug(string $name): string
    {
        $base = $this->slugify($name);
        $slug = $base;
        $suffix = 1;
        while (Database::selectOne('SELECT id FROM organizations WHERE slug = ?', [$slug]) !== null) {
            $slug = $base . '-' . (++$suffix);
        }
        return $slug;
    }

    private function slugify(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');
        return $text !== '' ? substr($text, 0, 100) : 'org-' . bin2hex(random_bytes(3));
    }

    private function appBaseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . (\base_url());
    }
}
