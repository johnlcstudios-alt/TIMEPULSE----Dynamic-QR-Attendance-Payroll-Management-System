<?php

declare(strict_types=1);

namespace App\Helpers;

if (!function_exists('fmt_dt')) {
    /** Format a stored UTC datetime for display in the organization timezone. */
    function fmt_dt(?string $utc, string $timezone = 'Asia/Manila', string $format = 'M j, Y g:i A'): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        try {
            $dt = new \DateTime($utc, new \DateTimeZone('UTC'));
            $dt->setTimezone(new \DateTimeZone($timezone));
            return $dt->format($format);
        } catch (\Throwable) {
            return $utc;
        }
    }
}

if (!function_exists('fmt_date')) {
    function fmt_date(?string $date, string $format = 'M j, Y'): string
    {
        if ($date === null || $date === '') {
            return '—';
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        if ($dt === false) {
            $dt = new \DateTime($date);
        }
        return $dt->format($format);
    }
}

if (!function_exists('fmt_minutes')) {
    /** 540 -> "9h 00m" */
    function fmt_minutes(?int $minutes): string
    {
        $minutes = max(0, (int)$minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return sprintf('%dh %02dm', $h, $m);
    }
}

if (!function_exists('relative_time')) {
    /** "3 minutes ago" style relative label for a UTC timestamp. */
    function relative_time(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        $ts = strtotime($utc . ' UTC');
        if ($ts === false) {
            return $utc;
        }
        $diff = time() - $ts;
        if ($diff < 45) {
            return 'just now';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' min ago';
        }
        if ($diff < 86400) {
            $h = floor($diff / 3600);
            return $h . ' hour' . ($h > 1 ? 's' : '') . ' ago';
        }
        if ($diff < 86400 * 7) {
            $d = floor($diff / 86400);
            return $d . ' day' . ($d > 1 ? 's' : '') . ' ago';
        }
        return date('M j, Y', $ts);
    }
}

if (!function_exists('attendance_status_badge')) {
    function attendance_status_badge(string $status): string
    {
        $map = [
            'PRESENT' => 'green', 'LATE' => 'amber', 'ABSENT' => 'red', 'ON_LEAVE' => 'blue',
            'REST_DAY' => 'slate', 'HOLIDAY' => 'violet', 'INCOMPLETE' => 'amber', 'FOR_REVIEW' => 'indigo',
        ];
        $color = $map[$status] ?? 'slate';
        $label = str_replace('_', ' ', $status);
        return '<span class="badge badge-' . $color . '"><span class="dot"></span>' . e($label) . '</span>';
    }
}

if (!function_exists('workflow_status_badge')) {
    function workflow_status_badge(string $status): string
    {
        $map = [
            'draft' => 'slate', 'pending' => 'amber', 'processing' => 'blue', 'for_review' => 'blue',
            'for_approval' => 'amber', 'for_acceptance' => 'amber', 'approved' => 'green', 'locked' => 'violet',
            'published' => 'green', 'cancelled' => 'red', 'rejected' => 'red', 'open' => 'blue',
            'active' => 'green', 'revoked' => 'red', 'suspended' => 'red', 'archived' => 'slate',
            'consumed' => 'slate', 'expired' => 'slate', 'applied' => 'green', 'resolved' => 'green',
            'dismissed' => 'slate', 'closed' => 'slate', 'generating' => 'blue', 'sent' => 'green', 'queued' => 'amber',
            'failed' => 'red', 'valid' => 'green', 'voided' => 'red', 'pending_review' => 'amber', 'withdrawn' => 'slate',
            'ended' => 'slate', 'retired' => 'slate', 'completed' => 'green', 'invited' => 'amber',
        ];
        $color = $map[$status] ?? 'slate';
        return '<span class="badge badge-' . $color . '">' . e(str_replace('_', ' ', $status)) . '</span>';
    }
}
