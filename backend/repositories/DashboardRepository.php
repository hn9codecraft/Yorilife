<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Read-only figures for the Dashboard. Every query runs against the live
 * module tables on each request; nothing is copied, cached or snapshotted.
 *
 * Sales figures come from Bonus Calc (bonus_calc_lines) and use the same
 * scope as the Bonus Calc page: only employees still on that financial year
 * (bonus_calc_rows.deleted_at IS NULL). On top of that, lines for a
 * soft-deleted employee or a soft-deleted product are left out, so a record
 * deleted anywhere in the app disappears from the Dashboard straight away.
 * Stockists have no soft delete (a delete removes the row), so every stockist
 * row is live.
 */
final class DashboardRepository extends Repository
{
    /** Same display-name rule as BonusCalcRepository / the Employee List. */
    private const EMPLOYEE_NAME = "COALESCE(
        NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(e.first_name), ''), NULLIF(TRIM(e.last_name), ''))), ''),
        NULLIF(TRIM(e.name), '')
    )";

    /** Live sales scope shared by every sales query (see the class comment). */
    private const SALES_FROM = 'FROM bonus_calc_lines l
        JOIN bonus_calc_rows r
          ON r.financial_year = l.financial_year AND r.sales_employee_id = l.sales_employee_id AND r.deleted_at IS NULL
        JOIN sales_employees e ON e.id = l.sales_employee_id AND e.deleted_at IS NULL
        JOIN products p ON p.id = l.product_id AND p.deleted_at IS NULL
        JOIN stockists s ON s.id = l.stockist_id
        LEFT JOIN location_headquarters lh ON lh.id = s.location_headquarters_id';

    private const SALES_SUMS = 'COALESCE(SUM(l.product_sales_qty), 0) AS sales_qty,
        COALESCE(SUM(l.bonus_amount), 0) AS bonus,
        COALESCE(SUM(ROUND(l.product_sales_qty * COALESCE(l.mrp, 0), 2)), 0) AS sales_value,
        COALESCE(SUM(l.opening_qty + l.new_purchase_qty), 0) AS opening_purchase,
        COUNT(*) AS line_count';

    /**
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return array{0: string, 1: list<mixed>}
     */
    private function salesWhere(string $year, ?int $month, array $filters): array
    {
        $where = ['l.financial_year = ?'];
        $params = [$year];
        if ($month !== null) {
            $where[] = 'l.month = ?';
            $params[] = $month;
        }
        if ($filters['stateId'] !== null) {
            $where[] = 'lh.location_id = ?';
            $params[] = $filters['stateId'];
        }
        if ($filters['headquartersId'] !== null) {
            $where[] = 's.location_headquarters_id = ?';
            $params[] = $filters['headquartersId'];
        }
        if ($filters['employeeId'] !== null) {
            $where[] = 'l.sales_employee_id = ?';
            $params[] = $filters['employeeId'];
        }

        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * Totals for one financial year, optionally one calendar month.
     *
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * Sales value = product sales × the MRP copied onto the line when it was
     * saved (the same "rate frozen at save" rule Bonus Calc uses for net rate),
     * rounded half up per line. Active stockists = distinct stockists with
     * product sales above zero in the period.
     *
     * @return array{sales_qty: string, bonus: string, sales_value: string, opening_purchase: string, active_stockists: int, line_count: int}
     */
    public function salesTotals(string $year, ?int $month, array $filters): array
    {
        [$where, $params] = $this->salesWhere($year, $month, $filters);
        $row = $this->one(
            'SELECT ' . self::SALES_SUMS . ',
                COUNT(DISTINCT CASE WHEN l.product_sales_qty > 0 THEN l.stockist_id END) AS active_stockists
             ' . self::SALES_FROM . $where,
            $params
        ) ?? [];

        return [
            'sales_qty' => (string) ($row['sales_qty'] ?? '0'),
            'bonus' => (string) ($row['bonus'] ?? '0'),
            'sales_value' => (string) ($row['sales_value'] ?? '0'),
            'opening_purchase' => (string) ($row['opening_purchase'] ?? '0'),
            'active_stockists' => (int) ($row['active_stockists'] ?? 0),
            'line_count' => (int) ($row['line_count'] ?? 0),
        ];
    }

    /**
     * Totals per calendar month of the financial year.
     *
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return array<int, array<string, mixed>> month => sums
     */
    public function monthlyTotals(string $year, array $filters): array
    {
        [$where, $params] = $this->salesWhere($year, null, $filters);
        $rows = $this->many(
            'SELECT l.month, ' . self::SALES_SUMS . ' ' . self::SALES_FROM . $where . ' GROUP BY l.month',
            $params
        );
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[(int) $row['month']] = $row;
        }

        return $byMonth;
    }

    /**
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return list<array<string, mixed>>
     */
    public function topEmployees(string $year, ?int $month, array $filters, int $limit): array
    {
        [$where, $params] = $this->salesWhere($year, $month, $filters);

        return $this->many(
            'SELECT e.id, e.employee_code, ' . self::EMPLOYEE_NAME . ' AS name, ' . self::SALES_SUMS . ' '
            . self::SALES_FROM . $where
            . ' GROUP BY e.id, e.employee_code, name
                ORDER BY sales_qty DESC, bonus DESC, name, e.id
                LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return list<array<string, mixed>>
     */
    public function topStockists(string $year, ?int $month, array $filters, int $limit): array
    {
        [$where, $params] = $this->salesWhere($year, $month, $filters);

        return $this->many(
            'SELECT s.id, s.name, s.code, lh.name AS headquarters_name, ' . self::SALES_SUMS . ' '
            . self::SALES_FROM . $where
            . ' GROUP BY s.id, s.name, s.code, lh.name
                ORDER BY sales_qty DESC, bonus DESC, s.name, s.id
                LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * Products by their current name on the Product List.
     *
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return list<array<string, mixed>>
     */
    public function topProducts(string $year, ?int $month, array $filters, int $limit): array
    {
        [$where, $params] = $this->salesWhere($year, $month, $filters);

        return $this->many(
            'SELECT p.id, p.name, p.code, p.packaging_unit, ' . self::SALES_SUMS . ' '
            . self::SALES_FROM . $where
            . ' GROUP BY p.id, p.name, p.code, p.packaging_unit
                ORDER BY sales_qty DESC, bonus DESC, p.name, p.id
                LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * Headquarters ranked by sales quantity. A line belongs to the headquarters
     * of its stockist (the same link the Headquarters filter uses); lines of a
     * stockist with no headquarters are left out of this table.
     *
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     * @return list<array<string, mixed>>
     */
    public function topHeadquarters(string $year, ?int $month, array $filters, int $limit): array
    {
        [$where, $params] = $this->salesWhere($year, $month, $filters);

        return $this->many(
            'SELECT lh.id, lh.name, lh.code, loc.name AS state_name, ' . self::SALES_SUMS . ' '
            . self::SALES_FROM . ' LEFT JOIN locations loc ON loc.id = lh.location_id'
            . $where . ' AND lh.id IS NOT NULL
                GROUP BY lh.id, lh.name, lh.code, loc.name
                ORDER BY sales_qty DESC, bonus DESC, lh.name, lh.id
                LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * Employees on the Bonus Calc list of the financial year who are still active
     * (not deleted, and not removed from that year). The Employee filter applies;
     * State and Headquarters apply to the employee's own place on the Employee List.
     *
     * @param array{stateId: ?int, headquartersId: ?int, employeeId: ?int} $filters
     */
    public function activeEmployeeCount(string $year, array $filters): int
    {
        $where = ['r.financial_year = ?', 'r.deleted_at IS NULL', 'e.deleted_at IS NULL'];
        $params = [$year];
        if ($filters['employeeId'] !== null) {
            $where[] = 'e.id = ?';
            $params[] = $filters['employeeId'];
        }
        if ($filters['stateId'] !== null) {
            $where[] = 'e.location_id = ?';
            $params[] = $filters['stateId'];
        }
        if ($filters['headquartersId'] !== null) {
            $where[] = 'e.location_headquarters_id = ?';
            $params[] = $filters['headquartersId'];
        }
        $row = $this->one(
            'SELECT COUNT(DISTINCT e.id) AS total
             FROM bonus_calc_rows r
             JOIN sales_employees e ON e.id = r.sales_employee_id
             WHERE ' . implode(' AND ', $where),
            $params
        );

        return (int) ($row['total'] ?? 0);
    }

    /** Products that are not deleted and were introduced on or before the given month start. */
    public function productsIntroducedBy(string $monthStart): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS total FROM products WHERE deleted_at IS NULL AND introduced_from <= ?', [$monthStart])['total'] ?? 0);
    }

    /** Products that are not deleted and were introduced from one month start to another (both included). */
    public function productsIntroducedBetween(string $from, string $to): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS total FROM products WHERE deleted_at IS NULL AND introduced_from BETWEEN ? AND ?', [$from, $to])['total'] ?? 0);
    }

    /** Products that are not deleted. */
    public function productCount(): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS total FROM products WHERE deleted_at IS NULL')['total'] ?? 0);
    }

    /** States (Sales Office locations). They have no status or delete flag, so every row counts. */
    public function stateCount(): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS total FROM locations')['total'] ?? 0);
    }

    /** Financial years that have employees on Bonus Calc. @return list<string> */    public function bonusYears(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['financial_year'],
            $this->many('SELECT DISTINCT financial_year FROM bonus_calc_rows WHERE deleted_at IS NULL ORDER BY financial_year')
        );
    }
}
