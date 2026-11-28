<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Exceptions\BusinessRuleException;
use App\Core\Exceptions\NotFoundException;
use App\Core\TenantContext;
use App\Core\Request;
use App\Core\Response;
use App\Services\Attendance\DailyAttendanceProcessor;

/**
 * Attendance correction request workflow.
 * Original events are preserved; approved corrections record adjustments.
 */
final class CorrectionsController extends Controller
{
    public function index(Request $request): Response
    {
        $orgId = $this->orgId();
        $status = (string)$request->input('status', 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'cancelled', 'applied'], true)) {
            $status = 'pending';
        }
        $corrections = Database::select(
            "SELECT aa.*, e.first_name, e.last_name, e.employee_number,
                    requester.name AS requester_name,
                    reviewer.name AS reviewer_name
             FROM attendance_adjustments aa
             JOIN employees e ON e.id = aa.employee_id
             LEFT JOIN users requester ON requester.id = aa.requested_by
             LEFT JOIN users reviewer ON reviewer.id = aa.reviewed_by
             WHERE aa.organization_id = ? AND aa.status = ?
             ORDER BY aa.created_at DESC LIMIT 200",
            [$orgId, $status]
        );
        return $this->view('organization.attendance.corrections', [
            'title' => 'Attendance Corrections',
            'corrections' => $corrections,
            'status' => $status,
        ]);
    }

    public function approve(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $correction = $this->fetchCorrection($orgId, $id);
        if ($correction['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending corrections can be approved.');
        }

        $reviewNotes = trim((string)$request->input('notes', ''));

        Database::transaction(function () use ($orgId, $correction, $id, $reviewNotes, $request) {
            $afterSnapshot = [
                'request_type' => $correction['request_type'],
                'proposed_time' => $correction['proposed_time'],
                'proposed_event_type' => $correction['proposed_event_type'],
                'approved_by' => Auth::id(),
            ];

            // Overtime authorization: store the approved minutes so the
            // timesheet engine can transfer them from pending to payable.
            if ($correction['request_type'] === 'overtime') {
                $approvedMinutes = max(0, min(480, (int)$request->input('approved_minutes', 0)));
                if ($approvedMinutes <= 0) {
                    throw new BusinessRuleException('Enter the number of overtime minutes being approved.');
                }
                $afterSnapshot['approved_minutes'] = $approvedMinutes;
            }

            // Apply the correction: insert the proposed event when applicable.
            if ($correction['request_type'] !== 'void_event' && $correction['proposed_time'] !== null && $correction['proposed_event_type'] !== null) {
                // State-machine check against the target day.
                $lastEvent = Database::selectOne(
                    "SELECT * FROM attendance_events WHERE employee_id = ? AND work_date = ? AND status = 'valid' ORDER BY event_at_utc DESC, id DESC LIMIT 1",
                    [$correction['employee_id'], $correction['work_date']]
                );
                $hasOpenBreak = $lastEvent !== null && $lastEvent['event_type'] === 'BREAK_OUT';
                if (\App\Services\Attendance\AttendanceStateMachine::isTransitionValid($lastEvent, $correction['proposed_event_type'], $hasOpenBreak)) {
                    Database::insert('attendance_events', [
                        'organization_id' => $orgId,
                        'employee_id' => $correction['employee_id'],
                        'event_type' => $correction['proposed_event_type'],
                        'event_at_utc' => \App\Helpers\org_to_utc($correction['proposed_time'], TenantContext::timezone()),
                        'event_at_local' => $correction['proposed_time'],
                        'work_date' => $correction['work_date'],
                        'source' => 'correction',
                        'status' => 'valid',
                        'device_info' => 'correction:' . $id,
                        'created_at' => now_utc(),
                    ]);
                    $afterSnapshot['event_inserted'] = true;
                } else {
                    $afterSnapshot['event_inserted'] = false;
                    $afterSnapshot['insert_note'] = 'Proposed event rejected by the state machine; correction recorded without event.';
                }
            }

            // Void an original event while preserving it in place.
            if ($correction['request_type'] === 'void_event' && $correction['attendance_event_id'] !== null) {
                Database::update('attendance_events', [
                    'status' => 'voided',
                    'voided_reason' => 'Correction #' . $id . ': ' . substr($correction['reason'], 0, 150),
                    'voided_by' => Auth::id(),
                ], 'id = ?', [$correction['attendance_event_id']]);
                $afterSnapshot['event_voided'] = $correction['attendance_event_id'];
            }

            Database::update('attendance_adjustments', [
                'status' => 'applied',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now_utc(),
                'review_notes' => $reviewNotes ?: null,
                'after_snapshot' => json_encode($afterSnapshot, JSON_UNESCAPED_SLASHES),
                'applied_at' => now_utc(),
            ], 'id = ?', [$id]);
        });

        (new DailyAttendanceProcessor())->recompute($orgId, (int)$correction['employee_id'], $correction['work_date'], 'correction_applied');

        Audit::record('attendance_correction_approved', 'attendance', 'attendance_adjustment', $id, null, ['notes' => $reviewNotes]);

        $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$correction['employee_id']]);
        if ($userId !== null) {
            \App\Services\NotificationService::send((int)$userId, 'correction_approved', 'Attendance correction approved', 'Your correction for ' . \App\Helpers\fmt_date($correction['work_date']) . ' was approved and applied.', '/employee/attendance', $orgId);
        }
        return $this->withSuccess('Correction approved and applied.', '/organization/attendance/corrections');
    }

    public function reject(Request $request): Response
    {
        $orgId = $this->orgId();
        $id = (int)$request->route['id'];
        $correction = $this->fetchCorrection($orgId, $id);
        if ($correction['status'] !== 'pending') {
            throw new BusinessRuleException('Only pending corrections can be rejected.');
        }
        $reviewNotes = trim((string)$request->input('notes', ''));
        Database::update('attendance_adjustments', [
            'status' => 'rejected',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now_utc(),
            'review_notes' => $reviewNotes ?: null,
        ], 'id = ?', [$id]);

        Audit::record('attendance_correction_rejected', 'attendance', 'attendance_adjustment', $id, null, ['notes' => $reviewNotes]);

        $userId = Database::scalar('SELECT user_id FROM employees WHERE id = ?', [$correction['employee_id']]);
        if ($userId !== null) {
            \App\Services\NotificationService::send((int)$userId, 'correction_rejected', 'Attendance correction rejected', 'Your correction for ' . \App\Helpers\fmt_date($correction['work_date']) . ' was rejected.' . ($reviewNotes !== '' ? ' Note: ' . $reviewNotes : ''), '/employee/corrections', $orgId);
        }
        return $this->withSuccess('Correction rejected.', '/organization/attendance/corrections');
    }

    private function fetchCorrection(int $orgId, int $id): array
    {
        $row = Database::selectOne('SELECT * FROM attendance_adjustments WHERE id = ? AND organization_id = ?', [$id, $orgId]);
        if ($row === null) {
            throw new NotFoundException('Correction request not found.');
        }
        return $row;
    }
}
