<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * In-app notification service.
 */
final class NotificationService
{
    public const TYPES = [
        'attendance_recorded', 'attendance_rejected', 'correction_submitted', 'correction_approved', 'correction_rejected',
        'leave_submitted', 'leave_approved', 'leave_rejected', 'schedule_changed', 'timesheet_awaiting_approval',
        'payroll_awaiting_approval', 'payroll_approved', 'payslip_published', 'password_changed', 'security_alert',
        'account_activated', 'org_status_changed', 'loan_recorded',
    ];

    public static function send(int $userId, string $type, string $title, ?string $body = null, ?string $link = null, ?int $organizationId = null): void
    {
        Database::insert('notifications', [
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'type' => substr($type, 0, 60),
            'title' => substr($title, 0, 190),
            'body' => $body !== null ? substr($body, 0, 500) : null,
            'link' => $link !== null ? substr($link, 0, 255) : null,
            'created_at' => now_utc(),
        ]);
    }

    public static function sendToUsers(array $userIds, string $type, string $title, ?string $body = null, ?string $link = null, ?int $organizationId = null): void
    {
        foreach (array_unique($userIds) as $userId) {
            self::send((int)$userId, $type, $title, $body, $link, $organizationId);
        }
    }

    public static function unreadCount(int $userId): int
    {
        return (int)Database::scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    public static function latestFor(int $userId, int $limit = 15): array
    {
        return Database::select(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . max(1, min(100, $limit)),
            [$userId]
        );
    }

    public static function markRead(int $userId, ?int $notificationId = null): void
    {
        if ($notificationId !== null) {
            Database::update('notifications', ['is_read' => 1, 'read_at' => now_utc()], 'id = ? AND user_id = ?', [$notificationId, $userId]);
        } else {
            Database::update('notifications', ['is_read' => 1, 'read_at' => now_utc()], 'user_id = ? AND is_read = 0', [$userId]);
        }
    }
}
