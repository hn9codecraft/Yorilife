<?php

declare(strict_types=1);

namespace App\Services;

use App\Utils\Env;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Today's date in India time, for product rates and month locks.
 *
 * Two separate locks (single source of truth, both here):
 * - Rate lock (isRateLocked): a month is rate-open while it is the current month
 *   or later. Every earlier month is complete and its rates never change, and a
 *   new rate can only start in the current or a later month.
 * - Entry lock (isEntryLocked): figures for a month are normally typed in the
 *   NEXT month. A month stays open for entries until ENTRY_CUTOFF_DAY of the
 *   next month (inclusive), then it is locked for everyone, Super Admin too.
 *
 * Tests can fix "today" with the X-Test-Today: YYYY-MM-DD request header. The
 * header is honoured only when APP_ENV is "testing"; production ignores it.
 */
final class MonthClock
{
    /** Day of the next month through which a month's entries stay open (inclusive). */
    public const ENTRY_CUTOFF_DAY = 15;

    /** In-process test hook ("Y-m-d"), never set in production. */
    public static ?string $fixedToday = null;

    public static function today(): DateTimeImmutable
    {
        $zone = new DateTimeZone(UtcTime::INDIA);
        $fixed = self::$fixedToday ?? self::testHeader();
        if ($fixed !== null) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fixed, $zone);
            if ($date !== false) {
                return $date;
            }
        }

        return new DateTimeImmutable('today', $zone);
    }

    /** First day of the current month, "Y-m-01". */
    public static function currentMonth(): string
    {
        return self::today()->format('Y-m-01');
    }

    /**
     * Calendar years a new rate may start in: this year and the next $ahead years.
     * Always computed from today() (India time, or the test clock). Never a fixed list.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function rateYears(int $ahead = 2): array
    {
        $year = (int) self::today()->format('Y');
        $years = [];
        for ($i = 0; $i <= $ahead; $i++) {
            $value = (string) ($year + $i);
            $years[] = ['value' => $value, 'label' => $value];
        }

        return $years;
    }

    /** First day of a Bonus Calc month (financial year "2026-27", month 1–12). */
    public static function monthStart(string $financialYear, int $month): string
    {
        $start = (int) substr($financialYear, 0, 4);

        return sprintf('%04d-%02d-01', $month >= 4 ? $start : $start + 1, $month);
    }

    /** First day of the month $count months after (negative: before) a month start. */
    public static function addMonths(string $monthStart, int $count): string
    {
        return (new DateTimeImmutable(substr($monthStart, 0, 10)))->modify(($count >= 0 ? '+' : '') . $count . ' month')->format('Y-m-01');
    }

    /** Rates: a month before the current month is complete and its rates never change. */
    public static function isRateLocked(string $financialYear, int $month): bool
    {
        return self::monthStart($financialYear, $month) < self::currentMonth();
    }

    /** Last day ("Y-m-d") a month's entries can be added or edited: the cutoff day of the next month. */
    public static function entryDeadline(string $financialYear, int $month): string
    {
        $next = self::addMonths(self::monthStart($financialYear, $month), 1);

        return substr($next, 0, 8) . sprintf('%02d', self::ENTRY_CUTOFF_DAY);
    }

    /** Entries: locked for everyone from the day after the deadline (the 16th of the next month). */
    public static function isEntryLocked(string $financialYear, int $month): bool
    {
        return self::today()->format('Y-m-d') > self::entryDeadline($financialYear, $month);
    }

    /** "2026-12-15" → "15 Dec 2026". */
    public static function dateLabel(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));

        return $parsed === false ? $date : $parsed->format('j M Y');
    }

    /** "2026-04-01" → "Apr 2026". */
    public static function label(string $monthStart): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($monthStart, 0, 10));

        return $date === false ? $monthStart : $date->format('M Y');
    }

    /** "2026-04-01" → "2026-04". */
    public static function key(string $monthStart): string
    {
        return substr($monthStart, 0, 7);
    }

    /** First day of the month before. */
    public static function previous(string $monthStart): string
    {
        return (new DateTimeImmutable(substr($monthStart, 0, 10)))->modify('-1 month')->format('Y-m-01');
    }

    /** Financial year ("2026-27") that holds a calendar month. */
    public static function financialYear(string $monthStart): string
    {
        $year = (int) substr($monthStart, 0, 4);
        $month = (int) substr($monthStart, 5, 2);
        $start = $month >= 4 ? $year : $year - 1;

        return sprintf('%04d-%02d', $start, ($start + 1) % 100);
    }

    private static function testHeader(): ?string
    {
        if (Env::get('APP_ENV', 'production') !== 'testing') {
            return null;
        }
        $value = $_SERVER['HTTP_X_TEST_TODAY'] ?? null;

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
