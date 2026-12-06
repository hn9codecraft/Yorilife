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
        AppClock::$settingsOverride = null;
        parent::tearDown();
    }

    public function testShippedConfigHasTheDeadlineSwitchOff(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/app_entries.php';
        self::assertFalse($config['submit_deadline_enabled']);
        self::assertIsInt($config['submit_deadline_day']);
        self::assertSame(['submitDeadlineEnabled' => false, 'submitDeadlineDay' => $config['submit_deadline_day']], AppClock::settings());
    }

    public function testOpenMonthIsAlwaysThePreviousCalendarMonthWithNoWindowOrLock(): void
    {
        AppClock::$settingsOverride = ['submit_deadline_enabled' => false, 'submit_deadline_day' => 3];
        MonthClock::$fixedToday = '2026-12-08';
        $open = AppClock::openMonth();
        self::assertSame('2026-11-01', $open['monthStart']);
        self::assertSame('2026-27', $open['financialYear']);
        self::assertSame(11, $open['month']);
        self::assertNull(AppClock::submitDeadlineDate($open['monthStart']));
        self::assertTrue(AppClock::canEmployeeSubmit($open['monthStart']));

        foreach (['2026-12-01', '2026-12-06', '2026-12-11', '2026-12-16', '2026-12-31'] as $day) {
            MonthClock::$fixedToday = $day;
            $payload = AppClock::monthPayload();
            self::assertSame('2026-11-01', $payload['monthStart'], $day);
            self::assertTrue($payload['canSubmit'], $day);
            self::assertFalse($payload['readOnly'], $day);
            self::assertNull($payload['submitDeadline'], $day);
            self::assertSame(['enabled' => false, 'day' => 3], $payload['deadline']);
            foreach (['locked', 'approveDeadline', 'entryLockDate', 'canApprove', 'escalationOpen', 'windows', 'deadlines'] as $gone) {
                self::assertArrayNotHasKey($gone, $payload, $gone);
            }
        }
    }

    public function testDeadlineSwitchOnClosesSubmitAfterTheConfiguredDay(): void
    {
        AppClock::$settingsOverride = ['submit_deadline_enabled' => true, 'submit_deadline_day' => 7];
        MonthClock::$fixedToday = '2026-12-07';
        self::assertSame('2026-12-07', AppClock::submitDeadlineDate('2026-11-01'));
        self::assertTrue(AppClock::canEmployeeSubmit('2026-11-01'));
        $payload = AppClock::monthPayload();
        self::assertSame('2026-12-07', $payload['submitDeadline']);
        self::assertSame(['enabled' => true, 'day' => 7], $payload['deadline']);

        MonthClock::$fixedToday = '2026-12-08';
        self::assertFalse(AppClock::canEmployeeSubmit('2026-11-01'));
        self::assertTrue(AppClock::monthPayload()['readOnly']);

        AppClock::$settingsOverride = ['submit_deadline_enabled' => true, 'submit_deadline_day' => 99];
        self::assertSame(28, AppClock::settings()['submitDeadlineDay'], 'the day is clamped to 1-28');
    }

    public function testFutureMonthCanNeverBeSubmitted(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        self::assertFalse(AppClock::canEmployeeSubmit('2027-01-01'));
        self::assertTrue(AppClock::canEmployeeSubmit('2026-12-01'));
        self::assertTrue(AppClock::canEmployeeSubmit('2026-10-01'));
    }
}
