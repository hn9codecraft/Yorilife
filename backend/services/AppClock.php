<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * App month windows in India time. The open app month is always the previous
 * calendar month, including after the 15th lock: the app still shows that
 * month, but it is read-only. Figures are editable only in the day-1–5
 * submit window, or in a rejected product's 2-day resubmit window (capped
 * by the 15th). Managers approve on days 6–10; ERP edits stay open until
 * the existing 15th lock (MonthClock::ENTRY_CUTOFF_DAY).
 */
final class AppClock
{
    public const SUBMIT_DEADLINE_DAY = 5;
    public const APPROVE_DEADLINE_DAY = 10;
    public const RESUBMIT_DAYS = 2;

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(UtcTime::INDIA);
    }

    /** "Now" in India time (honours MonthClock's test today at start-of-day). */
    public static function now(): DateTimeImmutable
    {
        $today = MonthClock::today();
        if (MonthClock::$fixedToday !== null || self::testingTodayHeader() !== null) {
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

    /** Inclusive IST calendar date the employee must submit by. */
    public static function submitDeadlineDate(string $monthStart): string
    {
        return substr(self::followingMonthStart($monthStart), 0, 8) . sprintf('%02d', self::SUBMIT_DEADLINE_DAY);
    }

    /** Inclusive IST calendar date the manager must approve by. */
    public static function approveDeadlineDate(string $monthStart): string
    {
        return substr(self::followingMonthStart($monthStart), 0, 8) . sprintf('%02d', self::APPROVE_DEADLINE_DAY);
    }

    public static function reminderDay3Date(string $monthStart): string
    {
        return substr(self::followingMonthStart($monthStart), 0, 8) . '03';
    }

    /** Last IST date the employee may resubmit a rejected product (2 days, inclusive). */
    public static function resubmitUntilDate(string $rejectedOnIst, string $monthStart): string
    {
        $zone = self::zone();
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', substr($rejectedOnIst, 0, 10), $zone);
        if ($from === false) {
            $from = MonthClock::today();
        }
        $until = $from->modify('+' . self::RESUBMIT_DAYS . ' day')->format('Y-m-d');
        $lock = MonthClock::entryDeadline(MonthClock::financialYear($monthStart), (int) substr($monthStart, 5, 2));

        return $until < $lock ? $until : $lock;
    }

    public static function canEmployeeSubmit(string $monthStart, ?string $resubmitUntil = null): bool
    {
        if (MonthClock::isEntryLocked(MonthClock::financialYear($monthStart), (int) substr($monthStart, 5, 2))) {
            return false;
        }
        $today = MonthClock::today()->format('Y-m-d');
        if ($resubmitUntil !== null && $resubmitUntil !== '') {
            return $today <= substr($resubmitUntil, 0, 10);
        }

        return $today <= self::submitDeadlineDate($monthStart);
    }

    public static function canManagerApprove(string $monthStart, bool $escalated = false): bool
    {
        if (MonthClock::isEntryLocked(MonthClock::financialYear($monthStart), (int) substr($monthStart, 5, 2))) {
            return false;
        }
        $today = MonthClock::today()->format('Y-m-d');
        if ($escalated || $today > self::approveDeadlineDate($monthStart)) {
            // Super Admin (or office) may still act until the 15th lock.
            return $today >= self::followingMonthStart($monthStart);
        }

        return $today > self::submitDeadlineDate($monthStart) && $today <= self::approveDeadlineDate($monthStart);
    }

    public static function shouldEscalate(string $monthStart): bool
    {
        if (MonthClock::isEntryLocked(MonthClock::financialYear($monthStart), (int) substr($monthStart, 5, 2))) {
            return false;
        }
        $today = MonthClock::today()->format('Y-m-d');
        $day11 = (new DateTimeImmutable(self::approveDeadlineDate($monthStart), self::zone()))->modify('+1 day')->format('Y-m-d');

        return $today >= $day11;
    }

    public static function isOpenMonth(string $financialYear, int $month): bool
    {
        $open = self::openMonth();

        return $open['financialYear'] === $financialYear && $open['month'] === $month;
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
        $start = $open['monthStart'];
        $today = MonthClock::today()->format('Y-m-d');
        $locked = MonthClock::isEntryLocked($open['financialYear'], $open['month']);

        $canSubmit = self::canEmployeeSubmit($start);

        return $open + [
            'today' => $today,
            'submitDeadline' => self::submitDeadlineDate($start),
            'approveDeadline' => self::approveDeadlineDate($start),
            'entryLockDate' => MonthClock::entryDeadline($open['financialYear'], $open['month']),
            'deadlines' => [
                'submitDay' => self::SUBMIT_DEADLINE_DAY,
                'approveDay' => self::APPROVE_DEADLINE_DAY,
                'officeCloseDay' => MonthClock::ENTRY_CUTOFF_DAY,
            ],
            'locked' => $locked,
            'readOnly' => $locked || !$canSubmit,
            'canSubmit' => $canSubmit,
            'canApprove' => self::canManagerApprove($start),
            'escalationOpen' => self::shouldEscalate($start),
            'windows' => [
                'submit' => 'days_1_5',
                'approve' => 'days_6_10',
                'officeEditUntil' => 'day_15',
            ],
        ];
    }

    private static function testingTodayHeader(): ?string
    {
        // Delegated to MonthClock::today(); this exists so now() stays aligned.
        return MonthClock::$fixedToday;
    }
}
