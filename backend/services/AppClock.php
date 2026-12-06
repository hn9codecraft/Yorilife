<?php

declare(strict_types=1);

namespace App\Services;

use App\Utils\Env;
use DateTimeImmutable;
use DateTimeZone;

/**
 * App month in India time. The open app month is always the previous calendar
 * month. There is no approval window, escalation or 15th lock in the app.
 *
 * One switch in config/app_entries.php controls a submit deadline:
 * - off (default): no deadline, no lock; the employee may submit and
 *   re-submit any month that is not in the future.
 * - on: submit and re-submit only through submit_deadline_day of the
 *   following month (inclusive).
 */
final class AppClock
{
    /**
     * In-process test hook that replaces config/app_entries.php. Never set in production.
     *
     * @var array{submit_deadline_enabled?: bool, submit_deadline_day?: int}|null
     */
    public static ?array $settingsOverride = null;

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(UtcTime::INDIA);
    }

    /** "Now" in India time (honours MonthClock's test today at start-of-day). */
    public static function now(): DateTimeImmutable
    {
        $today = MonthClock::today();
        if (MonthClock::$fixedToday !== null) {
            return $today->setTime(12, 0, 0);
        }

        return new DateTimeImmutable('now', self::zone());
    }

    /** @return array{financialYear: string, month: int, monthStart: string, calendarYear: int, label: string} */
    public static function openMonth(): array
    {
        $start = MonthClock::previous(MonthClock::currentMonth());

        return self::describe($start);
    }

    /** @return array{financialYear: string, month: int, monthStart: string, calendarYear: int, label: string} */
    public static function describe(string $monthStart): array
    {
        $monthStart = substr($monthStart, 0, 10);
        $month = (int) substr($monthStart, 5, 2);

        return [
            'financialYear' => MonthClock::financialYear($monthStart),
            'month' => $month,
            'monthStart' => $monthStart,
            'calendarYear' => (int) substr($monthStart, 0, 4),
            'label' => MonthClock::label($monthStart),
        ];
    }

    public static function followingMonthStart(string $monthStart): string
    {
        return MonthClock::addMonths($monthStart, 1);
    }

    /** @return array{submitDeadlineEnabled: bool, submitDeadlineDay: int} */
    public static function settings(): array
    {
        $config = self::$settingsOverride ?? self::testingSettingsHeader() ?? (require dirname(__DIR__) . '/config/app_entries.php');
        $day = isset($config['submit_deadline_day']) && is_numeric($config['submit_deadline_day']) ? (int) $config['submit_deadline_day'] : 3;

        return [
            'submitDeadlineEnabled' => ($config['submit_deadline_enabled'] ?? false) === true,
            'submitDeadlineDay' => max(1, min(28, $day)),
        ];
    }

    /** Inclusive India date the employee must submit by, or null when the deadline switch is off. */
    public static function submitDeadlineDate(string $monthStart): ?string
    {
        $settings = self::settings();
        if (!$settings['submitDeadlineEnabled']) {
            return null;
        }

        return substr(self::followingMonthStart($monthStart), 0, 8) . sprintf('%02d', $settings['submitDeadlineDay']);
    }

    /** Submit and re-submit are allowed for any month that is not in the future, until the deadline (if switched on). */
    public static function canEmployeeSubmit(string $monthStart): bool
    {
        $start = substr($monthStart, 0, 10);
        if ($start > MonthClock::currentMonth()) {
            return false;
        }
        $deadline = self::submitDeadlineDate($start);

        return $deadline === null || MonthClock::today()->format('Y-m-d') <= $deadline;
    }

    /** Payload of dates and flags the app needs for the open month. */
    public static function monthPayload(): array
    {
        return self::monthPayloadFor(self::openMonth()['monthStart']);
    }

    /** Payload of dates and flags for a specific calendar month start (Y-m-01). */
    public static function monthPayloadFor(string $monthStart): array
    {
        $open = self::describe($monthStart);
        $settings = self::settings();
        $canSubmit = self::canEmployeeSubmit($open['monthStart']);

        return $open + [
            'today' => MonthClock::today()->format('Y-m-d'),
            'submitDeadline' => self::submitDeadlineDate($open['monthStart']),
            'deadline' => [
                'enabled' => $settings['submitDeadlineEnabled'],
                'day' => $settings['submitDeadlineDay'],
            ],
            'readOnly' => !$canSubmit,
            'canSubmit' => $canSubmit,
        ];
    }

    /**
     * Feature-test hook (X-Test-Submit-Deadline), honoured only when APP_ENV is testing.
     * "off" turns the switch off; a day number 1-28 turns it on for that day.
     *
     * @return array{submit_deadline_enabled: bool, submit_deadline_day: int}|null
     */
    private static function testingSettingsHeader(): ?array
    {
        if (Env::get('APP_ENV', 'production') !== 'testing') {
            return null;
        }
        $value = $_SERVER['HTTP_X_TEST_SUBMIT_DEADLINE'] ?? null;
        if (!is_string($value) || $value === '') {
            return null;
        }
        if (strcasecmp($value, 'off') === 0) {
            return ['submit_deadline_enabled' => false, 'submit_deadline_day' => 3];
        }
        if (preg_match('/^\d{1,2}$/', $value)) {
            return ['submit_deadline_enabled' => true, 'submit_deadline_day' => (int) $value];
        }

        return null;
    }
}
