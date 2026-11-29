<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AppClock;
use App\Services\MonthClock;
use PHPUnit\Framework\TestCase;

final class AppClockTest extends TestCase
{
    protected function tearDown(): void
    {
        MonthClock::$fixedToday = null;
        parent::tearDown();
    }

    public function testOpenMonthIsAlwaysThePreviousCalendarMonth(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        $open = AppClock::openMonth();
        self::assertSame('2026-11-01', $open['monthStart']);
        self::assertSame('2026-27', $open['financialYear']);
        self::assertSame(11, $open['month']);
        self::assertSame('2026-12-05', AppClock::submitDeadlineDate($open['monthStart']));
        self::assertSame('2026-12-10', AppClock::approveDeadlineDate($open['monthStart']));
        // 8 Dec is after the day-5 submit deadline and inside the approve window.
        self::assertFalse(AppClock::canEmployeeSubmit($open['monthStart']));
        self::assertTrue(AppClock::canManagerApprove($open['monthStart']));

        MonthClock::$fixedToday = '2026-12-16';
        $open = AppClock::openMonth();
        self::assertSame('2026-11-01', $open['monthStart']);
        self::assertTrue(MonthClock::isEntryLocked('2026-27', 11));
        self::assertFalse(AppClock::canEmployeeSubmit($open['monthStart']));
        $payload = AppClock::monthPayload();
        self::assertSame('2026-11-01', $payload['monthStart']);
        self::assertTrue($payload['locked']);
        self::assertTrue($payload['readOnly']);
        self::assertFalse($payload['canSubmit']);
        self::assertFalse($payload['canApprove']);
    }

    public function testMonthIsReadOnlyOutsideTheSubmitWindowButStillThePreviousMonth(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $payload = AppClock::monthPayload();
        self::assertSame('2026-11-01', $payload['monthStart']);
        self::assertFalse($payload['locked']);
        self::assertFalse($payload['readOnly']);
        self::assertTrue($payload['canSubmit']);

        MonthClock::$fixedToday = '2026-12-08';
        $payload = AppClock::monthPayload();
        self::assertSame('2026-11-01', $payload['monthStart']);
        self::assertFalse($payload['locked']);
        self::assertTrue($payload['readOnly']);
        self::assertFalse($payload['canSubmit']);
    }

    public function testSubmitWindowClosesAfterDay5AndApproveWindowIsDays6To10(): void
    {
        MonthClock::$fixedToday = '2026-12-05';
        self::assertTrue(AppClock::canEmployeeSubmit('2026-11-01'));
        MonthClock::$fixedToday = '2026-12-06';
        self::assertFalse(AppClock::canEmployeeSubmit('2026-11-01'));
        self::assertTrue(AppClock::canManagerApprove('2026-11-01'));
        MonthClock::$fixedToday = '2026-12-10';
        self::assertTrue(AppClock::canManagerApprove('2026-11-01'));
        MonthClock::$fixedToday = '2026-12-11';
        self::assertTrue(AppClock::shouldEscalate('2026-11-01'));
        self::assertTrue(AppClock::canManagerApprove('2026-11-01', true));
    }

    public function testRejectedProductGetsTwoDayResubmitWindowCappedByThe15thLock(): void
    {
        MonthClock::$fixedToday = '2026-12-09';
        self::assertSame('2026-12-11', AppClock::resubmitUntilDate('2026-12-09', '2026-11-01'));
        self::assertTrue(AppClock::canEmployeeSubmit('2026-11-01', '2026-12-11'));
        MonthClock::$fixedToday = '2026-12-12';
        self::assertFalse(AppClock::canEmployeeSubmit('2026-11-01', '2026-12-11'));

        // Rejection on the 14th cannot extend past the 15th lock date.
        self::assertSame('2026-12-15', AppClock::resubmitUntilDate('2026-12-14', '2026-11-01'));
    }
}
