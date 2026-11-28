<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;

/**
 * Platform-level user administration.
 */
final class PlatformUsersController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string)$request->input('q', ''));
        $where = ['u.deleted_at IS NULL'];
        $params = [];
        if ($search !== '') {
            $where[] = '(u.email LIKE ? OR u.name LIKE ?)';
            $params = ["%{$search}%", "%{$search}%"];
        }
        $whereSql = implode(' AND ', $where);
        $users = Database::select(
            "SELECT u.*,
                (SELECT COUNT(*) FROM user_sessions s WHERE s.user_id = u.id AND s.revoked_at IS NULL) AS active_sessions,
                (SELECT GROUP_CONCAT(DISTINCT o.name SEPARATOR ', ')
                   FROM organization_memberships m JOIN organizations o ON o.id = m.organization_id
                   WHERE m.user_id = u.id) AS orgs
             FROM users u
             WHERE {$whereSql} ORDER BY u.created_at DESC LIMIT 200",
            $params
        );
        return $this->view('platform.users', ['title' => 'Platform Users', 'users' => $users, 'search' => $search]);
    }

    public function create(Request $request): Response
    {
        $data = $this->validate($request, [
            'email' => 'required|email|max:190',
            'name' => 'required|max:190',
            'password' => 'required|min:8|max:200',
            'is_platform_admin' => 'in:0,1',
        ]);
        $email = strtolower($data['email']);
        if (Database::selectOne('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
            throw new BusinessRuleException('A user with this email already exists.');
        }
        $userId = Database::insert('users', [
            'email' => $email,
            'password_hash' => password_hash($data['password'], PASSWORD_ARGON2ID),
            'name' => $data['name'],
            'is_platform_admin' => (int)($data['is_platform_admin'] ?? 0) === 1 ? 1 : 0,
            'status' => 'active',
            'must_change_password' => 1,
            'created_at' => now_utc(),
        ]);
        Audit::crud('create', 'platform', 'user', $userId, ['email' => $email, 'is_platform_admin' => $data['is_platform_admin'] ?? 0]);
        return $this->withSuccess('Platform user created. They must change their password at first sign-in.', '/platform/users');
    }

    public function disable(Request $request): Response
    {
        $user = $this->targetUser((int)$request->route['id']);
        if ((int)$user['id'] === \App\Core\Auth::id()) {
            throw new BusinessRuleException('You cannot disable your own account.');
        }
        Database::update('users', ['status' => 'disabled'], 'id = ?', [$user['id']]);
        Database::update('user_sessions', ['revoked_at' => now_utc()], 'user_id = ? AND revoked_at IS NULL', [$user['id']]);
        Audit::record('user_disabled', 'platform', 'user', $user['id'], ['status' => $user['status']], ['status' => 'disabled']);
        return $this->withSuccess('User disabled and signed out everywhere.', '/platform/users');
    }

    public function enable(Request $request): Response
    {
        $user = $this->targetUser((int)$request->route['id']);
        Database::update('users', ['status' => 'active', 'failed_login_count' => 0, 'locked_until' => null], 'id = ?', [$user['id']]);
        Audit::record('user_enabled', 'platform', 'user', $user['id'], ['status' => $user['status']], ['status' => 'active']);
        return $this->withSuccess('User enabled.', '/platform/users');
    }

    public function unlock(Request $request): Response
    {
        $user = $this->targetUser((int)$request->route['id']);
        Database::update('users', ['failed_login_count' => 0, 'locked_until' => null], 'id = ?', [$user['id']]);
        Audit::record('user_unlocked', 'platform', 'user', $user['id']);
        return $this->withSuccess('Account lockout cleared.', '/platform/users');
    }

    private function targetUser(int $id): array
    {
        $user = Database::selectOne('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($user === null) {
            throw new NotFoundException('User not found.');
        }
        return $user;
    }
}
