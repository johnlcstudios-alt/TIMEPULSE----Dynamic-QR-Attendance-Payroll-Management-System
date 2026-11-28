<?php

declare(strict_types=1);

namespace App\Services\Attendance;

/**
 * Server-controlled attendance state machine.
 *
 * NOT_CLOCKED_IN → TIME_IN → WORKING
 * WORKING        → BREAK_OUT → ON_BREAK
 * ON_BREAK       → BREAK_IN  → WORKING
 * WORKING        → TIME_OUT  → COMPLETED
 *
 * The client (kiosk or portal) never chooses the event type freely; the
 * backend determines the valid next event from stored state.
 */
final class AttendanceStateMachine
{
    public const EVENTS = ['TIME_IN', 'BREAK_OUT', 'BREAK_IN', 'TIME_OUT'];

    /**
     * Determine the deterministic next event given the last event of the work
     * day (used when the kiosk scan carries no explicit intent).
     * Returns ['event' => string|null, 'state' => string, 'reason' => ?string]
     * event === null means no automatic transition is allowed right now.
     *
     * @param array|null $lastEvent Row from attendance_events (event_type) or null.
     */
    public static function nextEvent(?array $lastEvent, bool $hasOpenBreak = false): array
    {
        if ($lastEvent === null) {
            return ['event' => 'TIME_IN', 'state' => 'NOT_CLOCKED_IN', 'reason' => null];
        }
        return match ($lastEvent['event_type']) {
            'TIME_IN' => $hasOpenBreak
                ? ['event' => 'BREAK_IN', 'state' => 'ON_BREAK', 'reason' => null]
                : ['event' => 'BREAK_OUT', 'state' => 'WORKING', 'reason' => null],
            'BREAK_OUT' => ['event' => 'BREAK_IN', 'state' => 'ON_BREAK', 'reason' => null],
            'BREAK_IN' => ['event' => 'TIME_OUT', 'state' => 'WORKING', 'reason' => null],
            'TIME_OUT' => ['event' => null, 'state' => 'COMPLETED', 'reason' => 'Attendance for this work day is already complete.'],
            default => ['event' => null, 'state' => 'UNKNOWN', 'reason' => 'Attendance state could not be determined.'],
        };
    }

    /**
     * All events the state machine accepts right now. An explicit event type
     * sent by a kiosk (employee intent) is validated against this set —
     * invalid choices are always rejected server-side.
     */
    public static function acceptableEvents(?array $lastEvent, bool $hasOpenBreak = false): array
    {
        if ($lastEvent === null) {
            return ['TIME_IN'];
        }
        return match ($lastEvent['event_type']) {
            'TIME_IN' => $hasOpenBreak ? ['BREAK_IN'] : ['BREAK_OUT', 'TIME_OUT'],
            'BREAK_OUT' => ['BREAK_IN', 'TIME_OUT'],
            'BREAK_IN' => ['BREAK_OUT', 'TIME_OUT'],
            'TIME_OUT' => [],
            default => [],
        };
    }

    /**
     * Whether the proposed transition is valid.
     */
    public static function isTransitionValid(?array $lastEvent, string $proposedEvent, bool $hasOpenBreak = false): bool
    {
        return in_array($proposedEvent, self::acceptableEvents($lastEvent, $hasOpenBreak), true);
    }
}
