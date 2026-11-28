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
use App\Services\Attendance\AttendanceScanService;

/**
 * Kiosk self-service portal (device login + scanner).
 * The kiosk identity is heavily restricted: scanner UI, scan submission,
 * heartbeats - nothing else.
 */
final class KioskPortalController extends Controller
{
    public function showLogin(Request $request): Response
    {
        if (Session::get('kiosk_id') !== null) {
            return $this->redirect('/kiosk/scan');
        }
        return $this->view('kiosk.login', ['title' => 'Kiosk sign-in'], 'layouts.kiosk');
    }

    public function login(Request $request): Response
    {
        $data = $this->validate($request, [
            'device_identifier' => 'required|max:100',
            'secret' => 'required|max:200',
        ], ['device_identifier' => 'Device ID', 'secret' => 'Device secret']);

        $kiosk = Database::selectOne(
            'SELECT * FROM attendance_kiosks WHERE device_identifier = ?',
            [trim($data['device_identifier'])]
        );
        $genericError = 'Invalid device credentials.';

        if ($kiosk === null || !password_verify($data['secret'], $kiosk['secret_hash'])) {
            Audit::record('kiosk_login_failed', 'attendance', 'attendance_kiosk', $kiosk['id'] ?? null, null, ['device' => $data['device_identifier']]);
            throw new BusinessRuleException($genericError);
        }
        if ($kiosk['status'] !== 'active') {
            throw new BusinessRuleException('This kiosk has been revoked. Please contact your administrator.');
        }

        // Kiosk sessions are separate from user sessions.
        Session::regenerate();
        Session::set('kiosk_id', (int)$kiosk['id']);
        Session::set('kiosk_organization_id', (int)$kiosk['organization_id']);

        Database::update('attendance_kiosks', [
            'last_seen_at' => now_utc(),
            'last_ip' => $request->ip(),
        ], 'id = ?', [$kiosk['id']]);

        Audit::record('kiosk_login', 'attendance', 'attendance_kiosk', $kiosk['id'], null, null, (int)$kiosk['organization_id']);
        return $this->redirect('/kiosk/scan');
    }

    public function logout(Request $request): Response
    {
        $kioskId = Session::get('kiosk_id');
        Audit::record('kiosk_logout', 'attendance', 'attendance_kiosk', $kioskId);
        Session::forget('kiosk_id');
        Session::forget('kiosk_organization_id');
        return $this->redirect('/kiosk/login');
    }

    public function scan(Request $request): Response
    {
        $kioskId = (int)Session::get('kiosk_id');
        $kiosk = Database::selectOne(
            'SELECT k.*, o.name AS org_name, o.timezone AS org_timezone, l.name AS location_name, o.logo_path
             FROM attendance_kiosks k
             JOIN organizations o ON o.id = k.organization_id
             LEFT JOIN organization_locations l ON l.id = k.location_id
             WHERE k.id = ? AND k.status = "active"',
            [$kioskId]
        );
        if ($kiosk === null) {
            Session::forget('kiosk_id');
            return $this->redirect('/kiosk/login');
        }
        return $this->view('kiosk.scan', [
            'title' => 'Attendance Kiosk',
            'kiosk' => $kiosk,
        ], 'layouts.kiosk');
    }

    public function apiScan(Request $request): Response
    {
        $kioskId = (int)Session::get('kiosk_id');
        $payload = $request->json();
        $credential = trim((string)($payload['credential'] ?? $request->input('credential', '')));
        $requested = strtoupper(trim((string)($payload['event_type'] ?? $request->input('event_type', ''))));
        if ($requested === '') {
            $requested = null;
        }

        $result = (new AttendanceScanService())->processScan($kioskId, $credential, $requested);

        return Response::json([
            'accepted' => $result['accepted'],
            'event_type' => $result['event_type'],
            'work_date' => $result['work_date'],
            'time_local' => $result['time'],
            'employee_label' => $result['employee_label'],
            'message' => $result['message'],
            'state' => $result['state'],
            'server_time' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function heartbeat(Request $request): Response
    {
        $kioskId = (int)Session::get('kiosk_id');
        Database::update('attendance_kiosks', [
            'last_seen_at' => now_utc(),
            'last_ip' => $request->ip(),
        ], 'id = ?', [$kioskId]);
        return Response::json(['ok' => true, 'server_time' => gmdate('Y-m-d H:i:s')]);
    }
}
