<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Icon glyphs (emoji-based for zero dependencies; visually consistent).
 */
final class Icons
{
    private const MAP = [
        'dash' => '📊',
        'building' => '🏢',
        'hourglass' => '⏳',
        'users' => '👥',
        'pulse' => '📈',
        'shield' => '🛡️',
        'list' => '📋',
        'gear' => '⚙️',
        'calendar' => '📅',
        'alert' => '⚠️',
        'qr' => '🔳',
        'clock' => '🕘',
        'star' => '⭐',
        'sheet' => '🗂️',
        'plane' => '🌴',
        'plus' => '➕',
        'wallet' => '💼',
        'rows' => '🧾',
        'doc' => '📄',
        'scale' => '⚖️',
        'chart' => '📊',
        'key' => '🔑',
        'edit' => '✏️',
        'megaphone' => '📣',
        'badge' => '🏷️',
    ];

    public static function glyph(string $key): string
    {
        return self::MAP[$key] ?? '▪';
    }
}
