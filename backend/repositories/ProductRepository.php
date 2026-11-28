<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\MonthClock;
use App\Services\ProductRateBook;

final class ProductRepository extends Repository
{
    private const COLUMNS = 'id, name, code, category_id, product_type_id, product_group_id, packaging_unit, strip, pack, mrp, ptr, pts, net_rate, scheme, scheme_buy_qty, scheme_free_qty, introduced_from, deleted_at, created_at, updated_at';

    /**
     * Products with the rates in force this month (from Rate History).
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->withCurrentRates($this->many('SELECT ' . self::COLUMNS . ' FROM products ORDER BY name, id'));
    }

    /** @return array<string, mixed>|null the product with the rates in force this month */
    public function find(int $id): ?array
    {
        $row = $this->one('SELECT ' . self::COLUMNS . ' FROM products WHERE id = ?', [$id]);

        return $row === null ? null : $this->withCurrentRates([$row])[0];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withCurrentRates(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $book = ProductRateBook::load(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $month = MonthClock::currentMonth();
        foreach ($rows as &$row) {
            $rate = $book->rateFor((int) $row['id'], $month);
            if ($rate === null) {
                continue;
            }
            foreach (['mrp', 'ptr', 'pts', 'scheme', 'scheme_buy_qty', 'scheme_free_qty', 'net_rate'] as $column) {
                $row[$column] = $rate[$column];
            }
        }
        unset($row);

        return $rows;
    }

    /** @return array<int, array{tag: list<int>, badge: list<int>}> */
    public function linksByProduct(): array
    {
        $rows = $this->many(
            'SELECT pt.product_id, pt.term_id, t.kind
             FROM product_terms pt
             JOIN catalogue_terms t ON t.id = pt.term_id'
        );
        $grouped = [];
        foreach ($rows as $row) {
            $productId = (int) $row['product_id'];
            $kind = $row['kind'] === 'tag' ? 'tag' : 'badge';
            $grouped[$productId][$kind][] = (int) $row['term_id'];
        }

        return $grouped;
    }

    /** @return list<array<string, mixed>> */
    public function changes(): array
    {
        return $this->many(
            'SELECT c.id, c.product_id, c.product_name, c.action, c.changes, c.changed_at, u.name AS changed_by_name
             FROM product_changes c
             LEFT JOIN users u ON u.id = c.changed_by
             ORDER BY c.changed_at, c.id'
        );
    }

    /** @param array<string, mixed> $fields */
    public function insert(array $fields): int
    {
        // A product is introduced in the current month unless the caller says otherwise.
        $fields += ['introduced_from' => MonthClock::currentMonth()];

        return (int) $this->run(
            fn (): int => $this->insertRow('products', $fields),
            ['products_active_code_unique' => ['code' => 'An active product already uses this code.', 'sku' => 'An active product already uses this SKU.']]
        );
    }

    /** @param array<string, mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $this->run(
            fn () => $this->updateRow('products', $id, $fields),
            ['products_active_code_unique' => ['code' => 'An active product already uses this code.', 'sku' => 'An active product already uses this SKU.']]
        );
    }

    /** First month ("Y-m-01") with a saved Bonus Calc line for the product, or null. */
    public function firstSavedMonth(int $productId): ?string
    {
        $first = null;
        $rows = $this->many('SELECT financial_year, month FROM bonus_calc_lines WHERE product_id = ? GROUP BY financial_year, month', [$productId]);
        foreach ($rows as $row) {
            $start = MonthClock::monthStart((string) $row['financial_year'], (int) $row['month']);
            if ($first === null || $start < $first) {
                $first = $start;
            }
        }

        return $first;
    }

    /** Is this code/SKU used by another product that is not deleted? (case-insensitive collation) */
    public function activeCodeTaken(string $code, ?int $exceptId): bool
    {
        return $this->exists(
            'SELECT 1 FROM products WHERE active_code = ? AND id <> ?',
            [$code, $exceptId ?? 0]
        );
    }

    public function setDeleted(int $id, bool $deleted): void
    {
        $this->run(
            fn () => $this->pdo()->prepare('UPDATE products SET deleted_at = ' . ($deleted ? 'UTC_TIMESTAMP()' : 'NULL') . ' WHERE id = ?')->execute([$id]),
            ['products_active_code_unique' => ['code' => 'An active product already uses this code. Change that code before restoring this product.']]
        );
    }

    /** @param list<int> $termIds */
    public function replaceTerms(int $productId, array $termIds): void
    {
        $this->pdo()->prepare('DELETE FROM product_terms WHERE product_id = ?')->execute([$productId]);
        $insert = $this->pdo()->prepare('INSERT INTO product_terms (product_id, term_id) VALUES (?, ?)');
        foreach ($termIds as $termId) {
            $insert->execute([$productId, $termId]);
        }
    }

    /** @param list<array{field: string, from: ?string, to: ?string}> $changes */
    public function addChange(int $productId, string $productName, string $action, array $changes, int $userId): void
    {
        $this->insertRow('product_changes', [
            'product_id' => $productId,
            'product_name' => $productName,
            'action' => $action,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'changed_by' => $userId,
        ]);
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function termsById(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->many("SELECT id, kind, parent_id, name, deleted_at FROM catalogue_terms WHERE id IN ({$marks})", $ids);
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(int) $row['id']] = $row;
        }

        return $indexed;
    }
}
