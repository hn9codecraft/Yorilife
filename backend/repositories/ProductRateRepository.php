<?php

declare(strict_types=1);

namespace App\Repositories;

final class ProductRateRepository extends Repository
{
    private const COLUMNS = 'r.id, r.product_id, r.effective_from, r.mrp, r.ptr, r.pts, r.scheme, r.scheme_buy_qty, r.scheme_free_qty,
                             r.net_rate, r.reason, r.is_opening, r.changed_by, r.created_at, u.name AS changed_by_name';

    /** Every rate row of one product, oldest first. @return list<array<string, mixed>> */
    public function forProduct(int $productId): array
    {
        return $this->many(
            'SELECT ' . self::COLUMNS . '
             FROM product_rates r
             LEFT JOIN users u ON u.id = r.changed_by
             WHERE r.product_id = ?
             ORDER BY r.effective_from, r.id',
            [$productId]
        );
    }

    /**
     * Rate rows for many products (all products when $productIds is null), oldest first.
     *
     * @param list<int>|null $productIds
     * @return list<array<string, mixed>>
     */
    public function forProducts(?array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        if ($productIds === null) {
            return $this->many(
                'SELECT ' . self::COLUMNS . '
                 FROM product_rates r
                 LEFT JOIN users u ON u.id = r.changed_by
                 ORDER BY r.product_id, r.effective_from, r.id'
            );
        }
        $marks = implode(', ', array_fill(0, count($productIds), '?'));

        return $this->many(
            'SELECT ' . self::COLUMNS . "
             FROM product_rates r
             LEFT JOIN users u ON u.id = r.changed_by
             WHERE r.product_id IN ({$marks})
             ORDER BY r.product_id, r.effective_from, r.id",
            array_values($productIds)
        );
    }

    /**
     * Every rate row with its product, oldest first per product.
     *
     * @return list<array<string, mixed>>
     */
    public function allWithProducts(): array
    {
        return $this->many(
            'SELECT ' . self::COLUMNS . ',
                    p.name AS product_name,
                    p.packaging_unit,
                    p.deleted_at AS product_deleted_at
             FROM product_rates r
             INNER JOIN products p ON p.id = r.product_id
             LEFT JOIN users u ON u.id = r.changed_by
             ORDER BY r.product_id, r.effective_from, r.id'
        );
    }

    /** Opening row of a product starts in another month (the product's introduction month). */
    public function moveOpening(int $productId, string $month): void
    {
        $this->pdo()->prepare('UPDATE product_rates SET effective_from = ? WHERE product_id = ? AND is_opening = 1')->execute([$month, $productId]);
    }

    /** @param array<string, mixed> $fields */
    public function insert(array $fields): int
    {
        return $this->insertRow('product_rates', $fields);
    }

    /**
     * Saved Bonus Calc lines of one product in open months (on or after $fromMonth).
     *
     * @return list<array<string, mixed>>
     */
    public function openLines(int $productId, string $fromMonth): array
    {
        return $this->many(
            "SELECT id, financial_year, month, sales_employee_id, product_name, mrp, ptr, pts, scheme, net_rate,
                    product_sales_qty, bonus_amount
             FROM bonus_calc_lines
             WHERE product_id = ?
               AND STR_TO_DATE(CONCAT(IF(month >= 4, LEFT(financial_year, 4), LEFT(financial_year, 4) + 1), '-', LPAD(month, 2, '0'), '-01'), '%Y-%m-%d') >= ?
             ORDER BY financial_year, month, id",
            [$productId, $fromMonth]
        );
    }

    /** @param array<string, mixed> $fields */
    public function updateLineRates(int $lineId, array $fields): void
    {
        $this->updateRow('bonus_calc_lines', $lineId, $fields);
    }

    /** Products' own rate columns follow the rate in force this month. @param array<string, mixed> $fields */
    public function updateProductRates(int $productId, array $fields): void
    {
        $this->updateRow('products', $productId, $fields);
    }
}
