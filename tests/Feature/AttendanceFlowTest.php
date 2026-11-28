<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Database;
use App\Services\Attendance\AttendanceScanService;
use App\Services\Attendance\DailyAttendanceProcessor;
use App\Services\DynamicQR\QrCredentialService;
use Tests\TestCase;

/**
 * End-to-end attendance flows through the real scan service.
 */
final class AttendanceFlowTest extends TestCase
{
    private AttendanceScanService $scan;
    private QrCredentialService $qr;
    private int $kioskId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scan = new AttendanceScanService();
        $this->qr = new QrCredentialService();
    }

    private function seedKiosk(int $orgId): int
    {
        $this->kioskId = Database::insert('attendance_kiosks', [
            'organization_id' => $orgId, 'name' => 'K1', 'device_identifier' => 'k1',
            'secret_hash' => password_hash('s', PASSWORD_ARGON2ID), 'status' => 'active',
        ]);
        return $this->kioskId;
    }

    public function testFullDayCycleThroughKiosk(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);

        $r1 = $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token']);
        $this->assertTrue($r1['accepted']);
        $this->assertSame('TIME_IN', $r1['event_type']);
        usleep(1100000); // ensure measurable worked time

        $r2 = $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token'], 'BREAK_OUT');
        $this->assertTrue($r2['accepted'], $r2['message']);
        usleep(1100000);

        $r3 = $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token'], 'BREAK_IN');
        $this->assertTrue($r3['accepted'], $r3['message']);
        usleep(1100000);

        $r4 = $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token'], 'TIME_OUT');
        $this->assertTrue($r4['accepted'], $r4['message']);

        $today = gmdate('Y-m-d');

        // Backdate the recorded events to a realistic full-day pattern, then
        // recompute (the processor is the same code path kiosk scans use).
        $events = Database::select(
            'SELECT * FROM attendance_events WHERE employee_id = ? AND work_date = ? ORDER BY id',
            [$tenants['empA']['id'], $today]
        );
        $this->assertCount(4, $events);
        $offsets = ['-8 hours', '-6 hours', '-5 hours', 'now'];
        foreach ($events as $i => $event) {
            $ts = strtotime($offsets[$i]);
            Database::update('attendance_events', [
                'event_at_utc' => gmdate('Y-m-d H:i:s', $ts),
                'event_at_local' => gmdate('Y-m-d H:i:s', $ts + 8 * 3600),
            ], 'id = ?', [$event['id']]);
        }
        (new DailyAttendanceProcessor())->recompute($tenants['orgA'], $tenants['empA']['id'], $today, 'test_backdate');

        $daily = Database::selectOne(
            'SELECT * FROM daily_attendance WHERE employee_id = ? AND work_date = ?',
            [$tenants['empA']['id'], $today]
        );
        $this->assertNotNull($daily, 'daily attendance row computed');
        $this->assertContains($daily['status'], ['PRESENT', 'LATE'], 'completed day is present or late depending on scan time');
        $this->assertGreaterThan(0, (int)$daily['worked_minutes']);

        $events = Database::select(
            'SELECT event_type FROM attendance_events WHERE employee_id = ? AND work_date = ? AND status = "valid" ORDER BY id',
            [$tenants['empA']['id'], $today]
        );
        $this->assertSame(['TIME_IN', 'BREAK_OUT', 'BREAK_IN', 'TIME_OUT'], array_column($events, 'event_type'));
    }

    public function testInvalidTransitionRejected(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);
        $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token']);

        // TIME_IN again while WORKING must be rejected.
        $r = $this->scan->processScan($this->kioskId, $this->qr->issue($tenants['orgA'], $tenants['empA']['id'], '127.0.0.1')['token'], 'TIME_IN');
        $this->assertFalse($r['accepted']);
        $this->assertStringContainsString('Cannot record time in', $r['message']);

        // No invalid event may be recorded.
        $count = (int)Database::scalar(
            'SELECT COUNT(*) FROM attendance_events WHERE employee_id = ? AND event_type = "TIME_IN"',
            [$tenants['empA']['id']]
        );
        $this->assertSame(1, $count);
    }

    public function testMalformedCredentialRejected(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);
        $r = $this->scan->processScan($this->kioskId, 'short');
        $this->assertFalse($r['accepted']);
        $this->assertSame('Invalid QR code format.', $r['message']);

        $r2 = $this->scan->processScan($this->kioskId, json_encode(['type' => 'payment', 'credential' => str_repeat('a', 40)]));
        $this->assertFalse($r2['accepted']);
        $this->assertSame('This QR code is not an attendance credential.', $r2['message']);
    }

    public function testUnrecognizedCredentialRejected(): void
    {
        $tenants = $this->seedTwoTenants();
        $this->seedKiosk($tenants['orgA']);
        $r = $this->scan->processScan($this->kioskId, str_repeat('ab', 32));
        $this->assertFalse($r['accepted']);
        $this->assertSame('Unrecognized QR credential.', $r['message']);
    }

    public function testOvernightShiftEventsAttachToCorrectWorkDate(): void
    {
        $tenants = $this->seedTwoTenants();
        // Night schedule 22:00 -> 06:00 Mon-Fri for empA.
        Database::run('DELETE FROM work_schedule_days WHERE schedule_id IN (SELECT id FROM work_schedules WHERE organization_id = ?)', [$tenants['orgA']]);
        Database::run('DELETE FROM work_schedules WHERE organization_id = ?', [$tenants['orgA']]);
        Database::run('DELETE FROM employee_schedule_assignments WHERE employee_id = ?', [$tenants['empA']['id']]);
        $scheduleId = Database::insert('work_schedules', [
            'organization_id' => $tenants['orgA'], 'name' => 'Night', 'schedule_type' => 'night', 'grace_minutes' => 10,
        ]);
        for ($day = 0; $day <= 6; $day++) {
            Database::insert('work_schedule_days', [
                'schedule_id' => $scheduleId, 'day_of_week' => $day, 'is_working_day' => ($day >= 1 && $day <= 5) ? 1 : 0,
                'shift_start' => ($day >= 1 && $day <= 5) ? '22:00:00' : null,
                'shift_end' => ($day >= 1 && $day <= 5) ? '06:00:00' : null,
                'break_minutes' => 45,
            ]);
        }
        Database::insert('employee_schedule_assignments', [
            'organization_id' => $tenants['orgA'], 'employee_id' => $tenants['empA']['id'],
            'schedule_id' => $scheduleId, 'effective_from' => '2026-01-01', 'is_current' => 1,
        ]);

        // Simulate: time-in yesterday 22:00, break pair, time-out today 05:00.
        $processor = new DailyAttendanceProcessor();
        $resolver = new \App\Services\Attendance\ScheduleResolver();
        $tz = 'Asia/Manila';
        $yesterdayLocal = gmdate('Y-m-d', time() - 86400) . ' 22:00:00';
        $todayEarly = gmdate('Y-m-d') . ' 05:00:00';

        // Directly insert events as the kiosk would for an overnight shift.
        Database::insert('attendance_events', [
            'organization_id' => $tenants['orgA'], 'employee_id' => $tenants['empA']['id'],
            'event_type' => 'TIME_IN', 'event_at_utc' => \App\Helpers\org_to_utc($yesterdayLocal, $tz),
            'event_at_local' => $yesterdayLocal, 'work_date' => gmdate('Y-m-d', time() - 86400),
            'source' => 'qr', 'status' => 'valid', 'created_at' => now_utc(),
        ]);
        Database::insert('attendance_events', [
            'organization_id' => $tenants['orgA'], 'employee_id' => $tenants['empA']['id'],
            'event_type' => 'TIME_OUT', 'event_at_utc' => \App\Helpers\org_to_utc($todayEarly, $tz),
            'event_at_local' => $todayEarly, 'work_date' => gmdate('Y-m-d', time() - 86400),
            'source' => 'qr', 'status' => 'valid', 'created_at' => now_utc(),
        ]);
        $daily = $processor->recompute($tenants['orgA'], $tenants['empA']['id'], gmdate('Y-m-d', time() - 86400), 'test');

        $this->assertSame('PRESENT', $daily['status'], 'overnight shift completed');
        $this->assertSame(1, (int)$daily['is_overnight']);
        // Worked = 22:00 -> 06:00 minus break = ~450 min; night diff covers 22:00-06:00 fully.
        $this->assertGreaterThan(400, (int)$daily['worked_minutes']);
        $this->assertGreaterThan(400, (int)$daily['night_diff_minutes'], 'overnight hours count as night differential');
    }

    public function testHolidayStatusWithoutEvents(): void
    {
        $tenants = $this->seedTwoTenants();
        $today = gmdate('Y-m-d');
        Database::insert('holidays', [
            'organization_id' => $tenants['orgA'], 'holiday_date' => $today, 'name' => 'Test Holiday', 'holiday_type' => 'regular',
        ]);
        $daily = (new DailyAttendanceProcessor())->recompute($tenants['orgA'], $tenants['empA']['id'], $today, 'test');
        $this->assertSame('HOLIDAY', $daily['status']);
    }

    public function testApprovedLeaveReflectsInDailyStatus(): void
    {
        $tenants = $this->seedTwoTenants();
        $typeId = Database::insert('leave_types', [
            'organization_id' => $tenants['orgA'], 'name' => 'Vacation', 'code' => 'VL', 'is_paid' => 1, 'annual_entitlement_days' => 15,
        ]);
        $today = gmdate('Y-m-d');
        Database::insert('leave_requests', [
            'organization_id' => $tenants['orgA'], 'employee_id' => $tenants['empA']['id'], 'leave_type_id' => $typeId,
            'start_date' => $today, 'end_date' => $today, 'days' => 1, 'is_paid' => 1, 'status' => 'approved', 'submitted_by' => 1, 'decided_by' => 1, 'decided_at' => now_utc(),
        ]);
        $daily = (new DailyAttendanceProcessor())->recompute($tenants['orgA'], $tenants['empA']['id'], $today, 'test');
        $this->assertSame('ON_LEAVE', $daily['status']);
    }
}
