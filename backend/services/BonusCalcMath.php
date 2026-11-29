<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Bonus Calc figures. Quantities and money stay decimal strings (two places)
 * so the stored amount does not depend on binary floats.
 *
 * The Bonus Calc list and Dashboard use Sec. Sales Value (secSalesCents / sumSignedCents).
 * Closing Stock Value is Closing Stock × PTS, half up to two places.
 */
final class BonusCalcMath
{
    public const DEFAULT_YEAR = '2026-27';

    /** @var array<int, string> */
    public const MONTHS = [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ];

    /** @var array<int, string> */
    public const MONTH_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    ];

    /** April–March label such as 2026-27. */
    public static function financialYear(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})$/', trim($value), $match) !== 1) {
            return null;
        }
        $start = (int) $match[1];
        $end = (int) $match[2];
        if ($start < 2000 || $start > 2100 || $end !== ($start + 1) % 100) {
            return null;
        }

        return sprintf('%04d-%02d', $start, $end);
    }

    /** Calendar month 1–12. */
    public static function month(mixed $value): ?int
    {
        if (is_int($value) && $value >= 1 && $value <= 12) {
            return $value;
        }
        if (is_string($value) && preg_match('/^(?:[1-9]|1[0-2])$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Non-negative quantity with at most two decimal places.
     * Blank becomes "0.00".
     *
     * @return array{0: ?string, 1: ?string} [value, error]
     */
    public static function quantity(mixed $value, string $label): array
    {
        if ($value === null || $value === '') {
            return ['0.00', null];
        }
        if (is_int($value)) {
            if ($value < 0) {
                return [null, "{$label} cannot be negative."];
            }
            $cents = (string) $value . '00';

            return self::tooLarge($cents) ? [null, "{$label} is too large."] : [self::fromCents($cents), null];
        }
        if (is_float($value)) {
            if ($value < 0) {
                return [null, "{$label} cannot be negative."];
            }
            $cents = (int) round($value * 100);
            if (abs($value * 100 - $cents) > 0.000001) {
                return [null, "{$label} must be a number with at most two decimal places."];
            }

            return self::tooLarge((string) $cents) ? [null, "{$label} is too large."] : [self::fromCents((string) $cents), null];
        }
        if (!is_string($value)) {
            return [null, "{$label} must be a number with at most two decimal places."];
        }
        $text = trim($value);
        if ($text === '') {
            return ['0.00', null];
        }
        if (str_starts_with($text, '-')) {
            return [null, "{$label} cannot be negative."];
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/', $text) !== 1) {
            return [null, "{$label} must be a number with at most two decimal places."];
        }
        $cents = self::cents($text);

        return self::tooLarge($cents) ? [null, "{$label} is too large."] : [self::fromCents($cents), null];
    }

    /**
     * Quantity × PTS, half up, in unsigned cents, or null when either is blank.
     * Same rule as Extra Value and Closing Stock Value on the month sheet.
     */
    public static function quantityTimesPtsCents(?string $quantity, ?string $pts): ?string
    {
        if (trim((string) $quantity) === '' || trim((string) $pts) === '') {
            return null;
        }

        return self::roundDiv100(self::stringMul(self::cents(trim((string) $quantity)), self::cents(trim((string) $pts))));
    }

    /** Compare two money texts such as "12.50" or "-1.00". */
    public static function compareMoney(string $left, string $right): int
    {
        $leftNeg = str_starts_with($left, '-');
        $rightNeg = str_starts_with($right, '-');
        if ($leftNeg !== $rightNeg) {
            return $leftNeg ? -1 : 1;
        }
        $cmp = self::compareDigits(self::cents(ltrim($left, '-')), self::cents(ltrim($right, '-')));

        return $leftNeg ? -$cmp : $cmp;
    }

    /**
     * Dashboard totals for a set of Bonus Calc lines (same decimal rules as the month sheet).
     * sales_qty is the sum of Sec. Qty (blank counts as zero).
     * sales_value is the sum of Sec. Sales Value (a line with no value adds nothing).
     * bonus is the sum of Closing Stock Value (Closing Stock × PTS).
     * active_stockists are distinct stockists with Sec. Qty above zero.
     * An empty set is "0.00" / 0, not a dash.
     *
     * @param list<array<string, mixed>> $lines
     * @return array{sales_qty: string, bonus: string, sales_value: string, active_stockists: int, line_count: int}
     */
    public static function dashboardSums(array $lines): array
    {
        $qty = '0';
        $sales = [];
        $closing = [];
        $stockists = [];
        foreach ($lines as $line) {
            $sec = $line['sec_qty'] ?? null;
            $secText = $sec === null ? '' : trim((string) $sec);
            if ($secText !== '') {
                $qty = self::stringAdd($qty, self::cents($secText));
                if (self::compareDigits(self::cents($secText), '0') > 0 && isset($line['stockist_id'])) {
                    $stockists[(int) $line['stockist_id']] = true;
                }
            }
            $sales[] = self::secSalesCents(
                $sec === null ? null : (string) $sec,
                $line['scheme'] === null ? null : (string) $line['scheme'],
                $line['pts'] === null ? null : (string) $line['pts'],
                $line['extra_qty'] === null ? null : (string) $line['extra_qty'],
            );
            $close = self::quantityTimesPtsCents(
                $line['closing_stock'] === null ? null : (string) $line['closing_stock'],
                $line['pts'] === null ? null : (string) $line['pts'],
            );
            if ($close !== null) {
                $closing[] = $close;
            }
        }
        $closingTotal = '0';
        foreach ($closing as $cents) {
            $closingTotal = self::stringAdd($closingTotal, $cents);
        }

        return [
            'sales_qty' => self::fromCents($qty),
            'bonus' => self::fromCents($closingTotal),
            'sales_value' => self::sumSignedCents($sales) ?? '0.00',
            'active_stockists' => count($stockists),
            'line_count' => count($lines),
        ];
    }

    /**
     * Sec. Sales Value of one saved line, in signed cents (a leading "-" when negative), or null
     * when the line has no value: Sec. Qty or PTS blank, or a scheme that is not "paid+free".
     * Same rules as frontend/src/utils/bonus.js:
     *   Sec. Total Value = (Sec. Qty / (paid + free)) x paid x PTS, half up to two places
     *   Extra Value = Extra Qty x PTS, half up to two places (a blank Extra Qty counts as 0)
     *   Sec. Sales Value = Sec. Total Value - Extra Value
     * Plain digit-string arithmetic, no floats and no extension.
     */
    public static function secSalesCents(?string $secQty, ?string $scheme, ?string $pts, ?string $extraQty): ?string
    {
        if (trim((string) $secQty) === '' || trim((string) $pts) === '') {
            return null;
        }
        if (preg_match('/^(\d+)\s*\+\s*(\d+)$/', trim((string) $scheme), $match) !== 1) {
            return null;
        }
        $paid = ltrim($match[1], '0') ?: '0';
        $parts = self::stringAdd($match[1], $match[2]);
        if ($parts === '0' || strlen($parts) > 17) {
            return null;
        }
        $rate = self::cents(trim((string) $pts));
        $product = self::stringMul(self::stringMul(self::cents(trim((string) $secQty)), $paid), $rate);
        // floor((qty x paid x rate + 50 x parts) / (100 x parts)) is the half-up value in cents.
        $total = self::dropTwoDigits(self::divideBySmall(self::stringAdd($product, self::stringMul('50', $parts)), $parts));
        $extra = trim((string) $extraQty) === ''
            ? '0'
            : self::roundDiv100(self::stringMul(self::cents(trim((string) $extraQty)), $rate));
        $order = self::compareDigits($total, $extra);

        return $order >= 0 ? self::stringSub($total, $extra) : '-' . self::stringSub($extra, $total);
    }

    /**
     * Sum of signed cent strings (see secSalesCents) as money text such as "1316.40" or "-12.50".
     * Null when no line has a value, so an empty month shows a dash.
     *
     * @param list<?string> $signedCents
     */
    public static function sumSignedCents(array $signedCents): ?string
    {
        $positive = '0';
        $negative = '0';
        $any = false;
        foreach ($signedCents as $cents) {
            if ($cents === null) {
                continue;
            }
            $any = true;
            if (str_starts_with($cents, '-')) {
                $negative = self::stringAdd($negative, substr($cents, 1));
            } else {
                $positive = self::stringAdd($positive, $cents);
            }
        }
        if (!$any) {
            return null;
        }
        if (self::compareDigits($positive, $negative) >= 0) {
            return self::fromCents(self::stringSub($positive, $negative));
        }

        return '-' . self::fromCents(self::stringSub($negative, $positive));
    }

    private static function dropTwoDigits(string $number): string
    {
        return strlen($number) <= 2 ? '0' : (ltrim(substr($number, 0, -2), '0') ?: '0');
    }

    /** Whole-number division (rounded down) of a digit string by a divisor of at most 17 digits. */
    private static function divideBySmall(string $number, string $divisor): string
    {
        $by = (int) $divisor;
        $rest = 0;
        $out = '';
        foreach (str_split($number) as $digit) {
            $rest = $rest * 10 + (int) $digit;
            $out .= (string) intdiv($rest, $by);
            $rest %= $by;
        }

        return ltrim($out, '0') ?: '0';
    }

    /** -1, 0 or 1 for two non-negative digit strings. */
    private static function compareDigits(string $left, string $right): int
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';

        return strlen($left) <=> strlen($right) ?: strcmp($left, $right) <=> 0;
    }

    /** left - right for non-negative digit strings with left >= right. */
    private static function stringSub(string $left, string $right): string
    {
        $left = ltrim($left, '0') ?: '0';
        $right = str_pad(ltrim($right, '0') ?: '0', strlen($left), '0', STR_PAD_LEFT);
        $borrow = 0;
        $out = '';
        for ($i = strlen($left) - 1; $i >= 0; $i--) {
            $digit = (int) $left[$i] - (int) $right[$i] - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $out = (string) ($digit + ($borrow * 10)) . $out;
        }

        return ltrim($out, '0') ?: '0';
    }
    /** @param list<?string> $amounts */
    public static function sum(array $amounts): string
    {
        $total = '0';
        foreach ($amounts as $amount) {
            $total = self::stringAdd($total, self::cents(self::moneyString($amount)));
        }

        return self::fromCents($total);
    }

    /** Normalise a stored or summed decimal to two places. */
    public static function moneyString(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (is_int($value)) {
            return self::fromCents($value . '00');
        }
        $text = trim((string) $value);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $text) === 1) {
            return self::fromCents(self::cents($text));
        }
        if (preg_match('/^(\d+)\.(\d+)$/', $text, $match) === 1) {
            $keep = substr(str_pad($match[2], 2, '0'), 0, 2);
            $roundUp = isset($match[2][2]) && $match[2][2] >= '5';
            $cents = self::stringAdd($match[1] . $keep, $roundUp ? '1' : '0');

            return self::fromCents($cents);
        }

        return '0.00';
    }

    public static function cents(string $amount): string
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $match) !== 1) {
            return '0';
        }
        $frac = str_pad($match[2] ?? '', 2, '0');

        return ltrim($match[1] . $frac, '0') ?: '0';
    }

    public static function fromCents(string $cents): string
    {
        $digits = ltrim($cents, '0');
        if ($digits === '') {
            return '0.00';
        }
        if (strlen($digits) <= 2) {
            return '0.' . str_pad($digits, 2, '0', STR_PAD_LEFT);
        }

        return substr($digits, 0, -2) . '.' . substr($digits, -2);
    }

    /** DECIMAL(12,2) ceiling: 12 digits of cents. */
    private static function tooLarge(string $cents): bool
    {
        return self::exceeds($cents, 12);
    }

    private static function exceeds(string $cents, int $digits): bool
    {
        return strlen(ltrim($cents, '0') ?: '0') > $digits;
    }

    /** Half-up division by 100 of an integer string (the product of two cent values). */
    private static function roundDiv100(string $number): string
    {
        $adjusted = self::stringAdd($number, '50');
        if (strlen($adjusted) <= 2) {
            return '0';
        }

        return ltrim(substr($adjusted, 0, -2), '0') ?: '0';
    }

    private static function stringAdd(string $left, string $right): string
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        $carry = 0;
        $i = strlen($left) - 1;
        $j = strlen($right) - 1;
        $out = '';
        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $sum = $carry;
            if ($i >= 0) {
                $sum += (int) $left[$i];
                $i--;
            }
            if ($j >= 0) {
                $sum += (int) $right[$j];
                $j--;
            }
            $out = (string) ($sum % 10) . $out;
            $carry = intdiv($sum, 10);
        }

        return ltrim($out, '0') ?: '0';
    }

    private static function stringMul(string $left, string $right): string
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        if ($left === '0' || $right === '0') {
            return '0';
        }
        $width = strlen($left) + strlen($right);
        $result = array_fill(0, $width, 0);
        for ($i = strlen($left) - 1; $i >= 0; $i--) {
            for ($j = strlen($right) - 1; $j >= 0; $j--) {
                $result[$i + $j + 1] += (int) $left[$i] * (int) $right[$j];
            }
        }
        for ($k = $width - 1; $k > 0; $k--) {
            $result[$k - 1] += intdiv($result[$k], 10);
            $result[$k] %= 10;
        }

        return ltrim(implode('', $result), '0') ?: '0';
    }
}
