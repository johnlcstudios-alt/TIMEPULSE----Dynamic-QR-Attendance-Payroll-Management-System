<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\RateLimiter;
use App\Services\DynamicQR\QrCredentialService;

/**
 * Kiosk scan orchestration: validates a scanned QR credential atomically,
 * runs the attendance state machine, records the event and recomputes the
 * daily attendance summary - all inside one database transaction.
 */
final class AttendanceScanService
{
    public function __construct(
        private readonly QrCredentialService $credentials = new QrCredentialService(),
        private readonly ScheduleResolver $resolver = new ScheduleResolver(),
        private readonly DailyAttendanceProcessor $processor = new DailyAttendanceProcessor(),
    ) {
    }

    /**
     * Process a scan from an authenticated kiosk.
     *
     * @param int $kioskId Authenticated, active kiosk id.
     * @param string $credential The opaque credential string from the QR payload.
     * @param string|null $requestedEvent Optional employee intent selected on
     *   the kiosk (TIME_IN/BREAK_OUT/BREAK_IN/TIME_OUT). Validated strictly
     *   against the state machine; never trusted blindly.
     * @return array{
     *   accepted: bool, event_type: ?string, work_date: ?string, time: ?string,
     *   employee_label: string, message: string, state: ?string
     * }
     */
    public function processScan(int $kioskId, string $credential, ?string $requestedEvent = null): array
    {
        $fail = static fn(string $message): array => [
            'accepted' => false, 'event_type' => null, 'work_date' => null, 'time' => null,
            'employee_label' => '', 'message' => $message, 'state' => null,
        ];

        $credential = trim($credential);
        if ($credential === '' || strlen($credential) < 16 || strlen($credential) > 256) {
            return $fail('Invalid QR code format.');
        }

        // Kiosk info + rate limit.
        $kiosk = Database::selectOne(
            'SELECT k.*, o.timezone AS org_timezone FROM attendance_kiosks k
             JOIN organizations o ON o.id = k.organization_id
             WHERE k.id = ? AND k.status = "active"',
            [$kioskId]
        );
        if ($kiosk === null) {
            return $fail('This kiosk is not authorized.');
        }
        if (!RateLimiter::hit("kiosk:{$kioskId}", (int)(env('KIOSK_SCAN_RATE_PER_MINUTE', '30') ?? 30))) {
            return $fail('Scan rate limit reached. Please try again shortly.');
        }

        $tokenHash = hash('sha256', $credential);

        // Reject obvious malformed payloads early.
        $decoded = json_decode($credential, true);
        if (is_array($decoded)) {
            if (($decoded['type'] ?? null) !== 'attendance') {
                return $fail('This QR code is not an attendance credential.');
            }
            $credential = (string)($decoded['credential'] ?? '');
            if ($credential === '') {
                return $fail('Invalid QR code payload.');
            }
            $tokenHash = hash('sha256', $credential);
        }

        $tz = $kiosk['org_timezone'] ?? 'Asia/Manila';
        $nowLocal = (new \DateTime('now', new \DateTimeZone($tz)))->format('Y-m-d H:i:s');

        try {
            return Database::transaction(function () use ($kiosk, $tokenHash, $tz, $nowLocal, $fail, $requestedEvent) {
                $orgId = (int)$kiosk['organization_id'];

                // Lock the credential row to serialize concurrent scans of the same token.
                $credentialRow = Database::selectOne(
                    'SELECT * FROM qr_credentials WHERE token_hash = ? FOR UPDATE',
                    [$tokenHash]
                );
                if ($credentialRow === null) {
                    return $fail('Unrecognized QR credential.');
                }
                if ((int)$credentialRow['organization_id'] !== $orgId) {
                    return $fail('This QR code belongs to a different organization.');
                }
                if (strtotime($credentialRow['expires_at']) <= time()) {
                    Database::run("UPDATE qr_credentials SET status = 'expired' WHERE id = ? AND status = 'active'", [$credentialRow['id']]);
                    return $fail('This QR code has expired. Please generate a new one.');
                }

                $employee = Database::selectOne(
                    'SELECT * FROM employees WHERE id = ? AND organization_id = ?',
                    [(int)$credentialRow['employee_id'], $orgId]
                );
                if ($employee === null) {
                    return $fail('Employee not found for this credential.');
                }
                if ($employee['status'] !== 'active') {
                    return $fail('This employee account is not active.');
                }

                // Location restriction (kiosk assigned to a specific location).
                if ($kiosk['allowed_location_id'] !== null) {
                    $employment = Database::selectOne(
                        'SELECT location_id FROM employment_records WHERE employee_id = ? AND is_current = 1',
                        [$employee['id']]
                    );
                    if ($employment !== null && $employment['location_id'] !== null
                        && (int)$employment['location_id'] !== (int)$kiosk['allowed_location_id']) {
                        return $fail('This kiosk is not authorized for this employee\'s work location.');
                    }
                }

                // Atomic consumption (prevents double-scan races even across kiosks).
                $consumed = $this->credentials->consumeAtomically($tokenHash, (int)$kiosk['id']);
                if ($consumed === null) {
                    return $fail('This QR code has already been used or is no longer valid.');
                }

                // State machine: determine the valid next event.
                // 1) An open (unfinished) shift within the last 2 days continues
                //    its own work_date (overnight shifts cross midnight).
                $openShift = Database::selectOne(
                    "SELECT work_date FROM daily_attendance
                     WHERE employee_id = ? AND actual_time_in IS NOT NULL AND actual_time_out IS NULL
                       AND work_date >= ?
                     ORDER BY work_date DESC LIMIT 1",
                    [$employee['id'], gmdate('Y-m-d', time() - 86400 * 2)]
                );
                if ($openShift !== null) {
                    $stateWorkDate = (string)$openShift['work_date'];
                } else {
                    // 2) Otherwise the candidate work_date for a fresh TIME_IN
                    //    (handles early-morning time-in for overnight shifts).
                    $stateWorkDate = $this->resolver->resolveWorkDate($orgId, (int)$employee['id'], $nowLocal, 'TIME_IN');
                }
                $lastEvent = Database::selectOne(
                    "SELECT * FROM attendance_events
                     WHERE employee_id = ? AND status = 'valid' AND work_date = ?
                     ORDER BY event_at_utc DESC, id DESC LIMIT 1",
                    [$employee['id'], $stateWorkDate]
                );
                $hasOpenBreak = $lastEvent !== null && $lastEvent['event_type'] === 'BREAK_OUT';

                $next = AttendanceStateMachine::nextEvent($lastEvent, $hasOpenBreak);
                $acceptable = AttendanceStateMachine::acceptableEvents($lastEvent, $hasOpenBreak);

                // Explicit kiosk intent is validated against the state machine;
                // invalid intents can never be forced through.
                if ($requestedEvent !== null) {
                    if (!in_array($requestedEvent, AttendanceStateMachine::EVENTS, true)) {
                        return $fail('Invalid attendance event requested.');
                    }
                    if (!in_array($requestedEvent, $acceptable, true)) {
                        $this->raiseScanException($orgId, (int)$employee['id'], $stateWorkDate, 'state_conflict', 'Requested ' . $requestedEvent . ' rejected in state ' . $next['state'] . '.');
                        return [
                            'accepted' => false, 'event_type' => null, 'work_date' => $stateWorkDate, 'time' => null,
                            'employee_label' => $this->maskName($employee),
                            'message' => 'Cannot record ' . strtolower(str_replace('_', ' ', $requestedEvent)) . ' right now. ' . ($next['reason'] ?? 'Current state: ' . $next['state'] . '.'),
                            'state' => $next['state'],
                        ];
                    }
                    $eventType = $requestedEvent;
                } else {
                    if ($next['event'] === null) {
                        $this->raiseScanException($orgId, (int)$employee['id'], $stateWorkDate, 'state_conflict', $next['reason'] ?? 'Invalid transition rejected.');
                        return [
                            'accepted' => false, 'event_type' => null, 'work_date' => $stateWorkDate, 'time' => null,
                            'employee_label' => $this->maskName($employee), 'message' => $next['reason'] ?? 'Invalid attendance transition.', 'state' => $next['state'],
                        ];
                    }
                    $eventType = $next['event'];
                }

                $workDate = $this->resolver->resolveWorkDate($orgId, (int)$employee['id'], $nowLocal, $eventType);

                // Duplicate scan guard: same event type within 60 seconds on the same day.
                $dupe = Database::selectOne(
                    "SELECT id FROM attendance_events
                     WHERE employee_id = ? AND work_date = ? AND event_type = ? AND event_at_utc > ?
                       AND status = 'valid'",
                    [$employee['id'], $workDate, $next['event'], gmdate('Y-m-d H:i:s', time() - 60)]
                );
                if ($dupe !== null) {
                    return $fail('A similar scan was recorded moments ago. Please wait before scanning again.');
                }

                // Record the event.
                $eventId = Database::insert('attendance_events', [
                    'organization_id' => $orgId,
                    'employee_id' => $employee['id'],
                    'kiosk_id' => $kiosk['id'],
                    'qr_credential_id' => $consumed['id'],
                    'event_type' => $eventType,
                    'event_at_utc' => gmdate('Y-m-d H:i:s'),
                    'event_at_local' => $nowLocal,
                    'work_date' => $workDate,
                    'source' => 'qr',
                    'status' => 'valid',
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    'device_info' => substr('kiosk:' . $kiosk['device_identifier'], 0, 190),
                    'created_at' => now_utc(),
                ]);

                // Recompute the daily summary.
                $daily = $this->processor->recompute($orgId, (int)$employee['id'], $workDate, 'qr_scan');

                \App\Core\Audit::record('attendance_scan', 'attendance', 'attendance_event', $eventId, null, [
                    'employee_id' => $employee['id'],
                    'event_type' => $eventType,
                    'work_date' => $workDate,
                    'kiosk_id' => $kiosk['id'],
                ], $orgId);

                // Notify the employee's linked account.
                $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$employee['id']]);
                if ($userId !== null) {
                    \App\Services\NotificationService::send(
                        (int)$userId,
                        'attendance_recorded',
                        'Attendance recorded: ' . str_replace('_', ' ', $next['event']),
                        'Recorded at ' . \App\Helpers\fmt_dt($nowLocal, $tz, 'g:i A') . ' via ' . $kiosk['name'] . '.',
                        '/employee/attendance',
                        $orgId
                    );
                }

                return [
                    'accepted' => true,
                    'event_type' => $eventType,
                    'work_date' => $workDate,
                    'time' => $nowLocal,
                    'employee_label' => $this->maskName($employee),
                    'message' => $this->successMessage($next['event'], $daily),
                    'state' => $daily['status'] ?? null,
                ];
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Scan processing failed', ['error' => $e->getMessage(), 'kiosk_id' => $kioskId]);
            return $fail('The scan could not be processed. Please try again.');
        }
    }

    private function maskName(array $employee): string
    {
        return $employee['first_name'] . ' ' . strtoupper(substr($employee['last_name'], 0, 1)) . '.';
    }

    private function successMessage(string $eventType, ?array $daily): string
    {
        return match ($eventType) {
            'TIME_IN' => 'Time In recorded successfully.',
            'BREAK_OUT' => 'Break started. Enjoy your break!',
            'BREAK_IN' => 'Welcome back from break.',
            'TIME_OUT' => 'Time Out recorded. Total worked: ' . \App\Helpers\fmt_minutes((int)($daily['worked_minutes'] ?? 0)) . '.',
            default => 'Attendance recorded.',
        };
    }

    private function raiseScanException(int $orgId, int $employeeId, ?string $workDate, string $type, string $details): void
    {
        if ($workDate === null) {
            return;
        }
        $existing = Database::selectOne(
            "SELECT id FROM attendance_exceptions WHERE organization_id = ? AND employee_id = ? AND work_date = ? AND exception_type = ? AND status = 'open'",
            [$orgId, $employeeId, $workDate, $type]
        );
        if ($existing === null) {
            Database::insert('attendance_exceptions', [
                'organization_id' => $orgId,
                'employee_id' => $employeeId,
                'work_date' => $workDate,
                'exception_type' => $type,
                'details' => $details,
                'created_at' => now_utc(),
            ]);
        }
    }
}
