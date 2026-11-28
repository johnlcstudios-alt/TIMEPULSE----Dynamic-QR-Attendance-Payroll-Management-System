<?php

declare(strict_types=1);

namespace App\Modules\Organization\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Services\Mailer;
use App\Services\NotificationService;

/**
 * Organization user management: invite users, assign roles, suspend.
 */
final class UsersController extends Controller
{
    private const ASSIGNABLE_ROLES = ['org_owner', 'hr_admin', 'payroll_officer', 'department_supervisor', 'employee'];

    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $members = Database::select(
            "SELECT m.*, u.email, u.name AS user_name, u.status AS user_status, u.last_login_at,
                    e.employee_number, e.first_name, e.last_name,
                    GROUP_CONCAT(r.slug ORDER BY r.id) AS role_slugs,
                    GROUP_CONCAT(r.name ORDER BY r.id SEPARATOR ', ') AS role_names
             FROM organization_memberships m
             JOIN users u ON u.id = m.user_id
             LEFT JOIN employees e ON e.id = m.employee_id
             LEFT JOIN membership_roles mr ON mr.membership_id = m.id
             LEFT JOIN roles r ON r.id = mr.role_id
             WHERE m.organization_id = ?
             GROUP BY m.id
             ORDER BY m.id",
            [$orgId]
        );
        return $this->view('organization.users', [
            'title' => 'User Management',
            'members' => $members,
            'assignableRoles' => self::ASSIGNABLE_ROLES,
        ]);
    }

    public function invite(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'email' => 'required|email|max:190',
            'name' => 'required|max:190',
            'roles' => 'required',
            'password' => 'required|min:8|max:200',
        ], ['email' => 'Email', 'name' => 'Name', 'roles' => 'Roles', 'password' => 'Password']);

        $roleSlugs = array_values(array_filter(array_map('trim', explode(',', (string)$data['roles']))));
        foreach ($roleSlugs as $slug) {
            if (!in_array($slug, self::ASSIGNABLE_ROLES, true)) {
                throw new BusinessRuleException('Role "' . $slug . '" cannot be assigned.');
            }
        }

        $email = strtolower($data['email']);
        $user = Database::selectOne('SELECT * FROM users WHERE email = ?', [$email]);
        Database::transaction(function () use ($orgId, $data, $roleSlugs, $email, &$user) {
            if ($user === null) {
                $userId = Database::insert('users', [
                    'email' => $email,
                    'password_hash' => password_hash($data['password'], PASSWORD_ARGON2ID),
                    'name' => $data['name'],
                    'status' => 'active',
                    'must_change_password' => 1,
                    'created_at' => now_utc(),
                ]);
                $user = Database::selectOne('SELECT * FROM users WHERE id = ?', [$userId]);
                Mailer::queue($email, 'Your TIMEPULSE account', \App\Core\View::email('employee_invite', [
                    'name' => $data['name'],
                    'orgName' => \App\Core\TenantContext::organization()['name'] ?? 'the organization',
                    'email' => $email,
                    'password' => $data['password'],
                    'loginUrl' => $this->loginUrl(),
                ]));
            } else {
                $exists = Database::selectOne('SELECT id FROM organization_memberships WHERE organization_id = ? AND user_id = ?', [$orgId, $user['id']]);
                if ($exists !== null) {
                    throw new BusinessRuleException('This user already belongs to your organization.');
                }
            }

            $membershipId = Database::insert('organization_memberships', [
                'organization_id' => $orgId,
                'user_id' => (int)$user['id'],
                'status' => 'active',
                'joined_at' => now_utc(),
            ]);
            foreach ($roleSlugs as $slug) {
                Database::insert('membership_roles', [
                    'membership_id' => $membershipId,
                    'role_id' => (int)Database::scalar('SELECT id FROM roles WHERE slug = ?', [$slug]),
                ]);
            }
        });

        NotificationService::send((int)$user['id'], 'account_activated', 'You have been added to ' . (\App\Core\TenantContext::organization()['name'] ?? 'an organization'), 'You can now sign in to TIMEPULSE.', '/', $orgId);
        Audit::record('org_user_invited', 'organization', 'membership', null, null, ['email' => $email, 'roles' => $roleSlugs]);
        return $this->withSuccess('User ' . $email . ' added with roles: ' . implode(', ', $roleSlugs) . '.', '/organization/users');
    }

    public function updateRoles(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $membership = Database::selectOne('SELECT * FROM organization_memberships WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($membership === null) {
            throw new NotFoundException('Membership not found.');
        }
        $roleSlugs = array_values(array_filter(array_map('trim', explode(',', (string)$request->input('roles', '')))));
        foreach ($roleSlugs as $slug) {
            if (!in_array($slug, self::ASSIGNABLE_ROLES, true)) {
                throw new BusinessRuleException('Role "' . $slug . '" cannot be assigned.');
            }
        }
        Database::transaction(function () use ($membership, $id, $roleSlugs) {
            Database::run('DELETE FROM membership_roles WHERE membership_id = ?', [$id]);
            foreach ($roleSlugs as $slug) {
                Database::insert('membership_roles', [
                    'membership_id' => $id,
                    'role_id' => (int)Database::scalar('SELECT id FROM roles WHERE slug = ?', [$slug]),
                ]);
            }
        });
        Audit::record('org_user_roles_updated', 'organization', 'membership', $id, null, ['roles' => $roleSlugs]);
        return $this->withSuccess('Roles updated for this member.', '/organization/users');
    }

    public function suspendMembership(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $membership = Database::selectOne('SELECT * FROM organization_memberships WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($membership === null) {
            throw new NotFoundException('Membership not found.');
        }
        if ((int)$membership['user_id'] === \App\Core\Auth::id()) {
            throw new BusinessRuleException('You cannot suspend your own membership.');
        }
        Database::transaction(function () use ($membership, $id) {
            Database::update('organization_memberships', ['status' => 'suspended'], 'id = ?', [$id]);
            Database::run(
                'UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL',
                [now_utc(), $membership['user_id']]
            );
        });
        Audit::record('org_user_suspended', 'organization', 'membership', $id);
        return $this->withSuccess('Member suspended and signed out.', '/organization/users');
    }

    public function activateMembership(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $membership = Database::selectOne('SELECT * FROM organization_memberships WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($membership === null) {
            throw new NotFoundException('Membership not found.');
        }
        Database::update('organization_memberships', ['status' => 'active'], 'id = ?', [$id]);
        Audit::record('org_user_activated', 'organization', 'membership', $id);
        return $this->withSuccess('Member activated.', '/organization/users');
    }

    private function loginUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . base_url() . '/login';
    }
}
