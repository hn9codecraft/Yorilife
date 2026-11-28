<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProductRateRepository;

/**
 * The rate history of products, loaded once and resolved in memory.
 *
 * The rate for a month is the row with the latest effective_from on or before
 * that month; among rows of the same month the newest (highest id) wins and
 * the older ones are "replaced". A product with no rows yet uses its own
 * product columns.
 */
final class ProductRateBook
{
    public const FIELDS = ['mrp' => 'MRP', 'ptr' => 'PTR', 'pts' => 'PTS', 'scheme' => 'Scheme', 'net_rate' => 'Net rate'];

    /** @var array<int, list<array<string, mixed>>> rows by product id, oldest first */
    private array $rows = [];

    /** @param list<array<string, mixed>> $rows */
    public function __construct(array $rows)
    {
        foreach ($rows as $row) {
            $this->rows[(int) $row['product_id']][] = $row;
        }
        foreach ($this->rows as &$list) {
            usort($list, static fn (array $a, array $b): int => [(string) $a['effective_from'], (int) $a['id']] <=> [(string) $b['effective_from'], (int) $b['id']]);
        }
        unset($list);
    }

    /** @param list<int>|null $productIds null loads every product */
    public static function load(?array $productIds = null): self
    {
        return new self((new ProductRateRepository())->forProducts($productIds === null ? null : array_values(array_unique($productIds))));
    }

    public function has(int $productId): bool
    {
        return isset($this->rows[$productId]);
    }

    /** @return list<array<string, mixed>> every row of a product, oldest first (replaced rows included) */
    public function rows(int $productId): array
    {
        return $this->rows[$productId] ?? [];
    }

    /** @return array<string, mixed>|null the rate row in force in a month ("Y-m-01") */
    public function rateFor(int $productId, string $monthStart): ?array
    {
        $found = null;
        foreach ($this->rows[$productId] ?? [] as $row) {
            if ((string) $row['effective_from'] > $monthStart) {
                break;
            }
            $found = $row;
        }

        return $found;
    }

    /** @return list<array<string, mixed>> rows that take effect (one per month, replaced rows left out), oldest first */
    public function effective(int $productId): array
    {
        $byMonth = [];
        foreach ($this->rows[$productId] ?? [] as $row) {
            $byMonth[(string) $row['effective_from']] = $row;
        }

        return array_values($byMonth);
    }

    /** Row ids that a later row of the same month replaced. @return array<int, int> replaced id => replacing id */
    public function replaced(int $productId): array
    {
        $latest = [];
        foreach ($this->rows[$productId] ?? [] as $row) {
            $latest[(string) $row['effective_from']] = (int) $row['id'];
        }
        $replaced = [];
        foreach ($this->rows[$productId] ?? [] as $row) {
            $winner = $latest[(string) $row['effective_from']];
            if ($winner !== (int) $row['id']) {
                $replaced[(int) $row['id']] = $winner;
            }
        }

        return $replaced;
    }

    /**
     * A product row with the rates in force in a month laid over it (rate_id and
     * rate_from tell which rate was used). Products without history keep their own rates.
     *
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    public function apply(array $product, string $monthStart): array
    {
        $rate = $this->rateFor((int) $product['id'], $monthStart);
        if ($rate === null) {
            return $product + ['rate_id' => null, 'rate_from' => null];
        }
        foreach (array_keys(self::FIELDS) as $column) {
            $product[$column] = $rate[$column];
        }
        $product['rate_id'] = (int) $rate['id'];
        $product['rate_from'] = (string) $rate['effective_from'];

        return $product;
    }

    /**
     * Normalised rate values (money as "0.00" strings, scheme text) for comparison.
     *
     * @param array<string, mixed> $row
     * @return array{mrp: ?string, ptr: ?string, pts: ?string, scheme: ?string, net_rate: ?string}
     */
    public static function values(array $row): array
    {
        $money = static fn (mixed $value): ?string => $value === null || $value === '' ? null : number_format((float) $value, 2, '.', '');
        $scheme = $row['scheme'] ?? null;

        return [
            'mrp' => $money($row['mrp'] ?? null),
            'ptr' => $money($row['ptr'] ?? null),
            'pts' => $money($row['pts'] ?? null),
            'scheme' => $scheme === null || $scheme === '' ? null : (string) $scheme,
            'net_rate' => $money($row['net_rate'] ?? null),
        ];
    }

    /**
     * Labels of the fields that differ between two rate rows.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return list<string>
     */
    public static function changedFields(?array $before, array $after): array
    {
        if ($before === null) {
            return [];
        }
        $from = self::values($before);
        $to = self::values($after);
        $fields = [];
        foreach (self::FIELDS as $column => $label) {
            if ($from[$column] !== $to[$column]) {
                $fields[] = $label;
            }
        }

        return $fields;
    }

    /**
     * Months of a financial year where any product's rate differs from the month
     * before, with the products that changed. April is never listed (it is the
     * start of the year).
     *
     * @param array<int, string> $productNames product id => name (products to consider)
     * @return list<array{monthStart: string, products: list<array{productId: int, productName: string, fields: list<string>}>}>
     */
    public function yearChanges(string $financialYear, array $productNames): array
    {
        $changes = [];
        foreach ([5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3] as $month) {
            $start = MonthClock::monthStart($financialYear, $month);
            $before = MonthClock::previous($start);
            $products = [];
            foreach ($productNames as $productId => $name) {
                $now = $this->rateFor((int) $productId, $start);
                $was = $this->rateFor((int) $productId, $before);
                if ($now === null || $was === null) {
                    continue;
                }
                $fields = self::changedFields($was, $now);
                if ($fields !== []) {
                    $products[] = ['productId' => (int) $productId, 'productName' => $name, 'fields' => $fields];
                }
            }
            if ($products !== []) {
                $changes[] = ['monthStart' => $start, 'products' => $products];
            }
        }

        return $changes;
    }

    /**
     * Rate periods of a financial year: "Apr–Oct 2026 rate", "From Nov 2026 rate".
     *
     * @param list<array{monthStart: string}> $changes from yearChanges()
     * @return list<array{from: string, to: string, fromMonth: int, toMonth: int, label: string}>
     */
    public static function yearPeriods(string $financialYear, array $changes): array
    {
        $starts = [MonthClock::monthStart($financialYear, 4)];
        foreach ($changes as $change) {
            $starts[] = $change['monthStart'];
        }
        $yearEnd = MonthClock::monthStart($financialYear, 3);
        $periods = [];
        foreach ($starts as $index => $from) {
            $to = isset($starts[$index + 1]) ? MonthClock::previous($starts[$index + 1]) : $yearEnd;
            $periods[] = [
                'from' => MonthClock::key($from),
                'to' => MonthClock::key($to),
                'fromMonth' => (int) substr($from, 5, 2),
                'toMonth' => (int) substr($to, 5, 2),
                'label' => self::periodLabel($from, $to, $index === 0, !isset($starts[$index + 1])),
            ];
        }

        return $periods;
    }

    /** "Apr–Oct 2026 rate", "From Nov 2026 rate", "Apr 2026–Mar 2027 rate". */
    public static function periodLabel(string $from, string $to, bool $first, bool $last): string
    {
        if ($first && $last) {
            return MonthClock::label($from) . '–' . MonthClock::label($to) . ' rate';
        }
        if ($last) {
            return 'From ' . MonthClock::label($from) . ' rate';
        }
        if ($from === $to) {
            return MonthClock::label($from) . ' rate';
        }
        $fromYear = substr($from, 0, 4);
        $toYear = substr($to, 0, 4);
        $fromLabel = $fromYear === $toYear ? substr(MonthClock::label($from), 0, 3) : MonthClock::label($from);

        return $fromLabel . '–' . MonthClock::label($to) . ' rate';
    }
}
