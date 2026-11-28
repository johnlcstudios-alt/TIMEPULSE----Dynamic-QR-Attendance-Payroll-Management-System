<?php

declare(strict_types=1);

namespace App\Modules\Employees\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;

/**
 * Departments and positions management.
 */
final class DepartmentsController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $departments = Database::select(
            "SELECT d.*,
                (SELECT COUNT(*) FROM employment_records er WHERE er.department_id = d.id AND er.is_current = 1) AS headcount
             FROM departments d
             WHERE d.organization_id = ? AND d.deleted_at IS NULL
             ORDER BY d.name",
            [$orgId]
        );
        return $this->view('organization.departments', [
            'title' => 'Departments',
            'departments' => $departments,
            'canManage' => \App\Core\Auth::can('departments.manage'),
        ]);
    }

    public function store(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'code' => 'max:50',
            'description' => 'max:255',
        ], ['name' => 'Department name']);

        if (Database::selectOne('SELECT id FROM departments WHERE organization_id = ? AND name = ?', [$orgId, $data['name']]) !== null) {
            throw new BusinessRuleException('A department with this name already exists.');
        }
        $id = Database::insert('departments', [
            'organization_id' => $orgId,
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'description' => $data['description'] ?: null,
        ]);
        Audit::crud('create', 'employees', 'department', $id, $data);
        return $this->withSuccess('Department created.', '/organization/departments');
    }

    public function update(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $dept = Database::selectOne('SELECT * FROM departments WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($dept === null) {
            throw new NotFoundException('Department not found.');
        }
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'code' => 'max:50',
            'status' => 'in:active,archived',
        ], ['name' => 'Department name']);
        Database::update('departments', [
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'status' => $data['status'] ?? 'active',
        ], 'id = ?', [$id]);
        Audit::crud('update', 'employees', 'department', $id, $data);
        return $this->withSuccess('Department updated.', '/organization/departments');
    }

    public function positions(Request $request): Response
    {
        $orgId = $this->orgId();
        $positions = Database::select(
            "SELECT p.*,
                (SELECT COUNT(*) FROM employment_records er WHERE er.position_id = p.id AND er.is_current = 1) AS headcount
             FROM positions p
             WHERE p.organization_id = ? AND p.deleted_at IS NULL
             ORDER BY p.name",
            [$orgId]
        );
        return $this->view('organization.positions', [
            'title' => 'Positions',
            'positions' => $positions,
            'canManage' => \App\Core\Auth::can('departments.manage'),
        ]);
    }

    public function storePosition(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'code' => 'max:50',
            'level' => 'integer',
        ], ['name' => 'Position name']);
        if (Database::selectOne('SELECT id FROM positions WHERE organization_id = ? AND name = ?', [$orgId, $data['name']]) !== null) {
            throw new BusinessRuleException('A position with this name already exists.');
        }
        $id = Database::insert('positions', [
            'organization_id' => $orgId,
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'level' => $data['level'] ?: null,
        ]);
        Audit::crud('create', 'employees', 'position', $id, $data);
        return $this->withSuccess('Position created.', '/organization/positions');
    }

    public function updatePosition(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $pos = Database::selectOne('SELECT * FROM positions WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($pos === null) {
            throw new NotFoundException('Position not found.');
        }
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'code' => 'max:50',
            'status' => 'in:active,archived',
        ], ['name' => 'Position name']);
        Database::update('positions', [
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'status' => $data['status'] ?? 'active',
        ], 'id = ?', [$id]);
        Audit::crud('update', 'employees', 'position', $id, $data);
        return $this->withSuccess('Position updated.', '/organization/positions');
    }
}
