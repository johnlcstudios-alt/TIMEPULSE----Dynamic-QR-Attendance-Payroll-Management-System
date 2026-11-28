<?php

declare(strict_types=1);

namespace App\Modules\Organization\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

/**
 * Organization settings.
 */
final class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $org = Database::selectOne('SELECT * FROM organizations WHERE id = ?', [$orgId]);
        $settings = Database::selectOne('SELECT * FROM organization_settings WHERE organization_id = ?', [$orgId]);
        $locations = Database::select('SELECT * FROM organization_locations WHERE organization_id = ? ORDER BY name', [$orgId]);
        return $this->view('organization.settings', [
            'title' => 'Organization Settings',
            'org' => $org,
            'settings' => $settings,
            'locations' => $locations,
        ]);
    }

    public function save(Request $request): Response
    {
        $orgId = $this->orgId();
        $data = $this->validate($request, [
            'contact_email' => 'required|email|max:190',
            'contact_phone' => 'max:50',
            'address' => 'max:255',
            'city' => 'max:120',
            'country' => 'max:100',
            'timezone' => 'required|max:64',
            'currency' => 'required|max:8',
            'qr_refresh_seconds' => 'required|integer|gte:10',
            'qr_ttl_seconds' => 'required|integer|gte:15',
            'late_grace_minutes' => 'required|integer|gte:0',
            'undertime_grace_minutes' => 'required|integer|gte:0',
            'night_diff_start_time' => 'required|max:8',
            'night_diff_end_time' => 'required|max:8',
            'ot_requires_approval' => 'in:0,1',
        ], [
            'contact_email' => 'Contact email', 'timezone' => 'Timezone', 'currency' => 'Currency',
            'qr_refresh_seconds' => 'QR refresh interval', 'qr_ttl_seconds' => 'QR validity',
            'late_grace_minutes' => 'Late grace', 'undertime_grace_minutes' => 'Undertime grace',
            'night_diff_start_time' => 'Night differential start', 'night_diff_end_time' => 'Night differential end',
        ]);

        // Safe QR bounds.
        $ttl = max(15, min(120, $data['qr_ttl_seconds']));
        $refresh = max(10, min(60, $data['qr_refresh_seconds']));
        if ($refresh >= $ttl) {
            $refresh = max(10, $ttl - 5);
        }

        Database::transaction(function () use ($orgId, $data, $ttl, $refresh) {
            Database::update('organizations', [
                'contact_email' => $data['contact_email'],
                'contact_phone' => $data['contact_phone'] ?: null,
                'address' => $data['address'] ?: null,
                'city' => $data['city'] ?: null,
                'country' => $data['country'],
                'timezone' => $data['timezone'],
                'currency' => $data['currency'],
            ], 'id = ?', [$orgId]);

            $exists = Database::selectOne('SELECT organization_id FROM organization_settings WHERE organization_id = ?', [$orgId]);
            $payload = [
                'qr_refresh_seconds' => $refresh,
                'qr_ttl_seconds' => $ttl,
                'late_grace_minutes' => $data['late_grace_minutes'],
                'undertime_grace_minutes' => $data['undertime_grace_minutes'],
                'night_diff_start_time' => $data['night_diff_start_time'],
                'night_diff_end_time' => $data['night_diff_end_time'],
                'ot_requires_approval' => (int)($data['ot_requires_approval'] ?? 0) === 1 ? 1 : 0,
            ];
            if ($exists === null) {
                Database::insert('organization_settings', array_merge($payload, ['organization_id' => $orgId]));
            } else {
                Database::update('organization_settings', $payload, 'organization_id = ?', [$orgId]);
            }
        });

        Audit::record('org_settings_updated', 'organization', 'organization', $orgId, null, $data);
        return $this->withSuccess('Organization settings saved.', '/organization/settings');
    }
}
