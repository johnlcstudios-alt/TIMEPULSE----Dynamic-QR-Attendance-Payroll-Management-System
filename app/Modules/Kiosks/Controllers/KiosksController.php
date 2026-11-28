<?php

declare(strict_types=1);

namespace App\Modules\Kiosks\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Organization-side kiosk management (registration, revocation, secrets).
 */
final class KiosksController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $kiosks = Database::select(
            'SELECT k.*, l.name AS location_name,
                (SELECT COUNT(*) FROM attendance_events ae WHERE ae.kiosk_id = k.id AND ae.work_date >= ?) AS scans_30d
             FROM attendance_kiosks k
             LEFT JOIN organization_locations l ON l.id = k.location_id
             WHERE k.organization_id = ?
             ORDER BY k.status = "active" DESC, k.name',
            [gmdate('Y-m-d', time() - 30 * 86400), $orgId]
        );
        $locations = Database::select(
            'SELECT id, name FROM organization_locations WHERE organization_id = ? AND is_active = 1 ORDER BY name',
            [$orgId]
        );
        // Show the generated secret once after creation.
        $newSecret = Session::getFlash('new_kiosk_secret');
        $newKioskName = Session::getFlash('new_kiosk_name');
        return $this->view('organization.kiosks', [
            'title' => 'QR Kiosks',
            'kiosks' => $kiosks,
            'locations' => $locations,
            'newSecret' => $newSecret,
            'newKioskName' => $newKioskName,
        ]);
    }

    public function store(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'name' => 'required|max:150',
            'device_identifier' => 'required|max:100|regex:/^[a-z0-9][a-z0-9\-_]{2,99}$/',
            'location_id' => 'exists:organization_locations,id,organization_id,' . $orgId,
            'allowed_location_id' => 'exists:organization_locations,id,organization_id,' . $orgId,
        ], ['name' => 'Kiosk name', 'device_identifier' => 'Device ID']);

        if (Database::selectOne('SELECT id FROM attendance_kiosks WHERE organization_id = ? AND device_identifier = ?', [$orgId, $data['device_identifier']]) !== null) {
            throw new BusinessRuleException('This device ID is already registered in your organization.');
        }

        $secret = 'tpk_' . bin2hex(random_bytes(20));
        $id = Database::insert('attendance_kiosks', [
            'organization_id' => $orgId,
            'location_id' => $data['location_id'] ?: null,
            'name' => $data['name'],
            'device_identifier' => $data['device_identifier'],
            'secret_hash' => password_hash($secret, PASSWORD_ARGON2ID),
            'allowed_location_id' => $data['allowed_location_id'] ?: null,
            'status' => 'active',
            'registered_by' => \App\Core\Auth::id(),
        ]);

        Session::flash('new_kiosk_secret', $secret);
        Session::flash('new_kiosk_name', $data['name']);
        Audit::crud('create', 'attendance', 'attendance_kiosk', $id, ['name' => $data['name'], 'device_identifier' => $data['device_identifier']]);
        return $this->withSuccess('Kiosk registered. The device secret is shown once — store it securely.', '/organization/kiosks');
    }

    public function revoke(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $kiosk = $this->fetchKiosk($orgId, $id);
        if ($kiosk['status'] !== 'active') {
            throw new BusinessRuleException('Kiosk is already revoked.');
        }
        Database::update('attendance_kiosks', ['status' => 'revoked'], 'id = ?', [$id]);
        // Terminate the kiosk's active session.
        \App\Core\Session::start();
        // Kiosk sessions live in PHP sessions; revocation is enforced on each request.
        Audit::record('kiosk_revoked', 'attendance', 'attendance_kiosk', $id, ['status' => 'active'], ['status' => 'revoked']);
        return $this->withSuccess('Kiosk revoked. It can no longer authenticate.', '/organization/kiosks');
    }

    public function reactivate(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $kiosk = $this->fetchKiosk($orgId, $id);
        Database::update('attendance_kiosks', ['status' => 'active'], 'id = ?', [$id]);
        Audit::record('kiosk_reactivated', 'attendance', 'attendance_kiosk', $id);
        return $this->withSuccess('Kiosk re-activated.', '/organization/kiosks');
    }

    public function regenerateSecret(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $kiosk = $this->fetchKiosk($orgId, $id);
        $secret = 'tpk_' . bin2hex(random_bytes(20));
        Database::update('attendance_kiosks', ['secret_hash' => password_hash($secret, PASSWORD_ARGON2ID)], 'id = ?', [$id]);
        Session::flash('new_kiosk_secret', $secret);
        Session::flash('new_kiosk_name', $kiosk['name']);
        Audit::record('kiosk_secret_regenerated', 'attendance', 'attendance_kiosk', $id);
        return $this->withSuccess('New device secret generated. The old secret no longer works.', '/organization/kiosks');
    }

    private function fetchKiosk(int $orgId, int $id): array
    {
        $kiosk = Database::selectOne('SELECT * FROM attendance_kiosks WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($kiosk === null) {
            throw new NotFoundException('Kiosk not found.');
        }
        return $kiosk;
    }
}
