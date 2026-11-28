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
use App\Services\NotificationService;

/**
 * Platform administration of organizations.
 * NOTE: Platform admins see organizational metadata only - never private
 * payroll data, by design.
 */
final class OrganizationsController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string)$request->input('status', '');
        $search = trim((string)$request->input('q', ''));
        $where = ['deleted_at IS NULL'];
        $params = [];
        if (in_array($status, ['pending', 'active', 'suspended', 'rejected', 'archived'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(name LIKE ? OR slug LIKE ? OR contact_email LIKE ?)';
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        $whereSql = implode(' AND ', $where);
        $orgs = Database::select(
            "SELECT o.*,
                (SELECT COUNT(*) FROM employees e WHERE e.organization_id = o.id AND e.status = 'active') AS employees_count,
                (SELECT COUNT(*) FROM organization_memberships m WHERE m.organization_id = o.id AND m.status = 'active') AS members_count,
                (SELECT COUNT(*) FROM attendance_kiosks k WHERE k.organization_id = o.id AND k.status = 'active') AS kiosks_count
             FROM organizations o
             WHERE {$whereSql} ORDER BY o.created_at DESC LIMIT 200",
            $params
        );
        $counts = [
            'all' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE deleted_at IS NULL'),
            'pending' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "pending" AND deleted_at IS NULL'),
            'active' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "active" AND deleted_at IS NULL'),
            'suspended' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "suspended" AND deleted_at IS NULL'),
        ];
        return $this->view('platform.organizations.index', [
            'title' => 'Organizations', 'orgs' => $orgs, 'counts' => $counts,
            'status' => $status, 'search' => $search,
        ]);
    }

    public function pending(Request $request): Response
    {
        $orgs = Database::select(
            "SELECT o.*, u.email AS owner_email, u.name AS owner_name
             FROM organizations o
             LEFT JOIN organization_memberships m ON m.organization_id = o.id
             LEFT JOIN users u ON u.id = m.user_id
             WHERE o.status = 'pending' AND o.deleted_at IS NULL
             ORDER BY o.created_at ASC LIMIT 100"
        );
        return $this->view('platform.organizations.pending', ['title' => 'Pending Registrations', 'orgs' => $orgs]);
    }

    public function show(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        $members = Database::select(
            'SELECT m.*, u.email, u.name AS user_name, u.status AS user_status,
                    GROUP_CONCAT(r.name SEPARATOR ", ") AS roles
             FROM organization_memberships m
             JOIN users u ON u.id = m.user_id
             LEFT JOIN membership_roles mr ON mr.membership_id = m.id
             LEFT JOIN roles r ON r.id = mr.role_id
             WHERE m.organization_id = ?
             GROUP BY m.id ORDER BY m.id LIMIT 50',
            [$id]
        );
        $stats = [
            'employees' => (int)Database::scalar('SELECT COUNT(*) FROM employees WHERE organization_id = ? AND status = "active"', [$id]),
            'departments' => (int)Database::scalar('SELECT COUNT(*) FROM departments WHERE organization_id = ? AND deleted_at IS NULL', [$id]),
            'kiosks' => (int)Database::scalar('SELECT COUNT(*) FROM attendance_kiosks WHERE organization_id = ? AND status = "active"', [$id]),
            'events_last_7d' => (int)Database::scalar('SELECT COUNT(*) FROM attendance_events WHERE organization_id = ? AND work_date >= ?', [$id, gmdate('Y-m-d', time() - 7 * 86400)]),
        ];
        return $this->view('platform.organizations.show', [
            'title' => $org['name'], 'org' => $org, 'members' => $members, 'stats' => $stats,
        ]);
    }

    public function approve(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        if ($org['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending organizations can be approved.');
        }
        Database::update('organizations', [
            'status' => 'active',
            'approved_by' => \App\Core\Auth::id(),
            'approved_at' => now_utc(),
        ], 'id = ?', [$id]);

        $memberUserIds = array_map('intval', array_column(
            Database::select('SELECT user_id FROM organization_memberships WHERE organization_id = ?', [$id]),
            'user_id'
        ));
        NotificationService::sendToUsers($memberUserIds, 'org_status_changed', 'Your organization is now active', "“{$org['name']}” has been approved. You can now access your workspace.", '/organization', $id);

        Audit::record('organization_approved', 'platform', 'organization', $id, ['status' => $org['status']], ['status' => 'active']);
        return $this->withSuccess("Organization “{$org['name']}” approved.", '/platform/organizations');
    }

    public function reject(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        if ($org['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending organizations can be rejected.');
        }
        $reason = trim((string)$request->input('reason', 'Registration rejected by platform administrator.'));
        Database::update('organizations', ['status' => 'rejected', 'rejection_reason' => $reason], 'id = ?', [$id]);
        Audit::record('organization_rejected', 'platform', 'organization', $id, ['status' => $org['status']], ['status' => 'rejected', 'reason' => $reason]);
        return $this->withSuccess("Organization “{$org['name']}” rejected.", '/platform/pending-registrations');
    }

    public function suspend(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        if ($org['status'] !== 'active') {
            throw new BusinessRuleException('Only active organizations can be suspended.');
        }
        Database::update('organizations', ['status' => 'suspended', 'suspended_at' => now_utc()], 'id = ?', [$id]);
        // Force-terminate active sessions of that org's users.
        Database::run(
            'UPDATE user_sessions us JOIN organization_memberships m ON m.user_id = us.user_id
             SET us.revoked_at = ? WHERE m.organization_id = ? AND us.revoked_at IS NULL',
            [now_utc(), $id]
        );
        Audit::record('organization_suspended', 'platform', 'organization', $id, ['status' => $org['status']], ['status' => 'suspended']);
        return $this->withSuccess("Organization “{$org['name']}” suspended.", '/platform/organizations');
    }

    public function reactivate(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        if ($org['status'] !== 'suspended') {
            throw new BusinessRuleException('Only suspended organizations can be reactivated.');
        }
        Database::update('organizations', ['status' => 'active', 'suspended_at' => null], 'id = ?', [$id]);
        Audit::record('organization_reactivated', 'platform', 'organization', $id, ['status' => $org['status']], ['status' => 'active']);
        return $this->withSuccess("Organization “{$org['name']}” reactivated.", '/platform/organizations');
    }

    public function archive(Request $request): Response
    {
        $id = (int)$request->route['id'];
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($org === null) {
            throw new NotFoundException('Organization not found.');
        }
        Database::update('organizations', ['status' => 'archived', 'deleted_at' => now_utc()], 'id = ?', [$id]);
        Audit::record('organization_archived', 'platform', 'organization', $id, ['status' => $org['status']], ['status' => 'archived']);
        return $this->withSuccess("Organization “{$org['name']}” archived.", '/platform/organizations');
    }
}
