<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Attendance\AttendanceStateMachine;
use Tests\TestCase;

final class AttendanceStateMachineTest extends TestCase
{
    public function testFreshDayAcceptsTimeIn(): void
    {
        $next = AttendanceStateMachine::nextEvent(null);
        $this->assertSame('TIME_IN', $next['event']);
        $this->assertSame(['TIME_IN'], AttendanceStateMachine::acceptableEvents(null));
    }

    public function testWorkingStateAcceptsBreakOutOrTimeOut(): void
    {
        $last = ['event_type' => 'TIME_IN'];
        $this->assertSame(['BREAK_OUT', 'TIME_OUT'], AttendanceStateMachine::acceptableEvents($last));
        $this->assertTrue(AttendanceStateMachine::isTransitionValid($last, 'BREAK_OUT'));
        $this->assertTrue(AttendanceStateMachine::isTransitionValid($last, 'TIME_OUT'));
        $this->assertFalse(AttendanceStateMachine::isTransitionValid($last, 'TIME_IN'));
        $this->assertFalse(AttendanceStateMachine::isTransitionValid($last, 'BREAK_IN'));
    }

    public function testOnBreakRequiresBreakIn(): void
    {
        $last = ['event_type' => 'BREAK_OUT'];
        $this->assertSame(['BREAK_IN', 'TIME_OUT'], AttendanceStateMachine::acceptableEvents($last));
        $this->assertFalse(AttendanceStateMachine::isTransitionValid($last, 'TIME_IN'));
        $this->assertTrue(AttendanceStateMachine::isTransitionValid($last, 'BREAK_IN'));
    }

    public function testCompletedDayRejectsEverything(): void
    {
        $last = ['event_type' => 'TIME_OUT'];
        $this->assertSame([], AttendanceStateMachine::acceptableEvents($last));
        foreach (AttendanceStateMachine::EVENTS as $event) {
            $this->assertFalse(AttendanceStateMachine::isTransitionValid($last, $event));
        }
    }

    public function testDeterministicCycle(): void
    {
        $this->assertSame('TIME_IN', AttendanceStateMachine::nextEvent(null)['event']);
        $this->assertSame('BREAK_OUT', AttendanceStateMachine::nextEvent(['event_type' => 'TIME_IN'])['event']);
        $this->assertSame('BREAK_IN', AttendanceStateMachine::nextEvent(['event_type' => 'BREAK_OUT'])['event']);
        $this->assertSame('TIME_OUT', AttendanceStateMachine::nextEvent(['event_type' => 'BREAK_IN'])['event']);
        $this->assertNull(AttendanceStateMachine::nextEvent(['event_type' => 'TIME_OUT'])['event']);
    }

    public function testOpenBreakForcesBreakIn(): void
    {
        $last = ['event_type' => 'TIME_IN'];
        $this->assertSame(['BREAK_IN'], AttendanceStateMachine::acceptableEvents($last, true));
        $this->assertSame('BREAK_IN', AttendanceStateMachine::nextEvent($last, true)['event']);
    }
}
