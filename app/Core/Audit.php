<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Audit trail writer. Every sensitive action should call Audit::record().
 */
final class Audit
{
    public static function record(
        string $action,
        string $module,
        ?string $entityType = null,
        mixed $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?int $organizationId = null
    ): void {
        try {
            if (!Database::tableExists('audit_logs')) {
                return;
            }
            $user = Auth::user();
            $kioskId = Session::get('kiosk_id');
            Database::insert('audit_logs', [
                'organization_id' => $organizationId ?? ($kioskId !== null ? Session::get('kiosk_organization_id') : Auth::organizationId()),
                'user_id' => $kioskId === null ? Auth::id() : null,
                'kiosk_id' => $kioskId,
                'actor_type' => $kioskId !== null ? 'kiosk' : ($user === null ? 'guest' : ((int)($user['is_platform_admin'] ?? 0) === 1 ? 'platform_admin' : 'org_user')),
                'action' => substr($action, 0, 100),
                'module' => substr($module, 0, 50),
                'entity_type' => $entityType,
                'entity_id' => $entityId !== null ? (string)$entityId : null,
                'before_json' => $before !== null ? json_encode($before, JSON_UNESCAPED_SLASHES) : null,
                'after_json' => $after !== null ? json_encode($after, JSON_UNESCAPED_SLASHES) : null,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'created_at' => now_utc(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Audit write failed: ' . $e->getMessage());
        }
    }

    /** Convenience wrapper for create/update/delete events. */
    public static function crud(string $verb, string $module, string $entityType, mixed $entityId, ?array $data = null): void
    {
        self::record("{$verb}_{$entityType}", $module, $entityType, $entityId, null, $data);
    }
}
