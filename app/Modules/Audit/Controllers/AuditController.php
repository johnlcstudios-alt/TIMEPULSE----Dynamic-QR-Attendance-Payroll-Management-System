<?php

declare(strict_types=1);

namespace App\Modules\Audit\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Organization audit log viewer (tenant-scoped automatically).
 */
final class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $page = max(1, $request->int('page', 1));
        $perPage = 50;
        $filters = [
            'action' => trim((string)$request->input('action', '')),
            'module' => trim((string)$request->input('module', '')),
            'entity' => trim((string)$request->input('entity', '')),
        ];
        $where = ['a.organization_id = ?'];
        $params = [$orgId];
        if ($filters['action'] !== '') {
            $where[] = 'a.action LIKE ?';
            $params[] = '%' . $filters['action'] . '%';
        }
        if ($filters['module'] !== '') {
            $where[] = 'a.module = ?';
            $params[] = $filters['module'];
        }
        if ($filters['entity'] !== '') {
            $where[] = 'a.entity_type = ?';
            $params[] = $filters['entity'];
        }
        $whereSql = implode(' AND ', $where);
        $total = (int)Database::scalar("SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}", $params);
        $logs = Database::select(
            "SELECT a.*, u.name AS user_name, u.email AS user_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE {$whereSql}
             ORDER BY a.id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $params
        );
        $modules = array_column(Database::select('SELECT DISTINCT module FROM audit_logs WHERE organization_id = ? ORDER BY module', [$orgId]), 'module');
        $entities = array_column(Database::select('SELECT DISTINCT entity_type FROM audit_logs WHERE organization_id = ? AND entity_type IS NOT NULL ORDER BY entity_type', [$orgId]), 'entity_type');
        return $this->view('organization.audit', [
            'title' => 'Audit Logs',
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'filters' => $filters,
            'modules' => $modules,
            'entities' => $entities,
        ]);
    }
}
