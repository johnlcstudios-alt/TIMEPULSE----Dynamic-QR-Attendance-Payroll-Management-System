<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Platform admin: dashboard, monitoring, security, audit, settings.
 */
final class PlatformController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $stats = [
            'total_orgs' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE deleted_at IS NULL'),
            'active_orgs' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "active" AND deleted_at IS NULL'),
            'pending_orgs' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "pending" AND deleted_at IS NULL'),
            'suspended_orgs' => (int)Database::scalar('SELECT COUNT(*) FROM organizations WHERE status = "suspended" AND deleted_at IS NULL'),
            'total_employees' => (int)Database::scalar('SELECT COUNT(*) FROM employees e JOIN organizations o ON o.id = e.organization_id WHERE e.status = "active" AND o.status = "active" AND o.deleted_at IS NULL'),
            'registered_kiosks' => (int)Database::scalar('SELECT COUNT(*) FROM attendance_kiosks WHERE status = "active"'),
            'active_users' => (int)Database::scalar('SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE revoked_at IS NULL AND last_activity_at > ?', [gmdate('Y-m-d H:i:s', time() - 86400)]),
            'total_users' => (int)Database::scalar('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = "active"'),
        ];

        // Signups over the last 14 days (for chart).
        $signups = Database::select(
            "SELECT DATE(created_at) d, COUNT(*) c FROM organizations
             WHERE created_at > ? GROUP BY DATE(created_at) ORDER BY d",
            [gmdate('Y-m-d 00:00:00', time() - 14 * 86400)]
        );

        $recentOrgs = Database::select(
            'SELECT * FROM organizations WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 6'
        );
        $recentSecurity = $this->fetchSecurityEvents(8);

        return $this->view('platform.dashboard', [
            'title' => 'Platform Overview',
            'stats' => $stats,
            'signups' => $signups,
            'recentOrgs' => $recentOrgs,
            'recentSecurity' => $recentSecurity,
        ]);
    }

    public function monitoring(Request $request): Response
    {
        $stats = [
            'db_size' => $this->dbSize(),
            'total_events_today' => (int)Database::scalar('SELECT COUNT(*) FROM attendance_events WHERE work_date = ?', [$this->orgToday()]),
            'payslips_generated' => (int)Database::scalar('SELECT COUNT(*) FROM payslips'),
            'outbox_queued' => (int)Database::scalar('SELECT COUNT(*) FROM email_outbox WHERE status = "queued"'),
            'outbox_failed' => (int)Database::scalar('SELECT COUNT(*) FROM email_outbox WHERE status = "failed"'),
            'php_version' => PHP_VERSION,
            'db_version' => (string)Database::scalar('SELECT VERSION()'),
        ];
        $logs = Database::select('SELECT * FROM system_logs ORDER BY id DESC LIMIT 60');
        return $this->view('platform.monitoring', ['title' => 'System Monitoring', 'stats' => $stats, 'logs' => $logs]);
    }

    public function securityEvents(Request $request): Response
    {
        $events = $this->fetchSecurityEvents(60);
        $loginAttempts = Database::select(
            'SELECT la.*, u.name AS user_name FROM login_attempts la LEFT JOIN users u ON u.email = la.email ORDER BY la.id DESC LIMIT 40'
        );
        return $this->view('platform.security', ['title' => 'Security Events', 'events' => $events, 'loginAttempts' => $loginAttempts]);
    }

    public function audit(Request $request): Response
    {
        $page = max(1, $request->int('page', 1));
        $perPage = 50;
        $filters = [
            'action' => trim((string)$request->input('action', '')),
            'module' => trim((string)$request->input('module', '')),
        ];
        $where = ['1=1'];
        $params = [];
        if ($filters['action'] !== '') {
            $where[] = 'action LIKE ?';
            $params[] = '%' . $filters['action'] . '%';
        }
        if ($filters['module'] !== '') {
            $where[] = 'module = ?';
            $params[] = $filters['module'];
        }
        $whereSql = implode(' AND ', $where);
        $total = (int)Database::scalar("SELECT COUNT(*) FROM audit_logs WHERE {$whereSql}", $params);
        $logs = Database::select(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, o.name AS org_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN organizations o ON o.id = a.organization_id
             WHERE {$whereSql}
             ORDER BY a.id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $params
        );
        $modules = array_column(Database::select('SELECT DISTINCT module FROM audit_logs ORDER BY module'), 'module');
        return $this->view('platform.audit', [
            'title' => 'Platform Audit Logs', 'logs' => $logs, 'total' => $total,
            'page' => $page, 'perPage' => $perPage, 'filters' => $filters, 'modules' => $modules,
        ]);
    }

    public function settings(Request $request): Response
    {
        $rows = Database::select('SELECT * FROM platform_settings');
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $this->view('platform.settings', ['title' => 'Platform Settings', 'settings' => $settings]);
    }

    public function saveSettings(Request $request): Response
    {
        $keys = ['platform_name', 'support_email', 'allow_registration', 'maintenance_mode'];
        foreach ($keys as $key) {
            $value = (string)$request->input($key, '');
            $exists = Database::selectOne('SELECT setting_key FROM platform_settings WHERE setting_key = ?', [$key]);
            if ($exists === null) {
                Database::insert('platform_settings', ['setting_key' => $key, 'setting_value' => $value, 'updated_by' => \App\Core\Auth::id()]);
            } else {
                Database::update('platform_settings', ['setting_value' => $value, 'updated_by' => \App\Core\Auth::id()], 'setting_key = ?', [$key]);
            }
        }
        Audit::record('platform_settings_updated', 'platform', 'platform_settings', null, null, $request->only($keys));
        return $this->withSuccess('Platform settings saved.', '/platform/settings');
    }

    private function fetchSecurityEvents(int $limit): array
    {
        return Database::select(
            "SELECT * FROM system_logs WHERE level = 'security' ORDER BY id DESC LIMIT " . (int)$limit
        );
    }

    private function dbSize(): string
    {
        $row = Database::selectOne(
            "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) AS size_mb
             FROM information_schema.tables WHERE table_schema = DATABASE()"
        );
        return ($row['size_mb'] ?? '0') . ' MB';
    }

    private function orgToday(): string
    {
        // Platform-wide "today" uses the most common org timezone; keep simple UTC+8 default.
        return (new \DateTime('now', new \DateTimeZone('Asia/Manila')))->format('Y-m-d');
    }
}
