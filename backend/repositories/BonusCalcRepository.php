<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Bonus Calc rows (who is on a financial year) and month lines
 * (quantities and the rates copied at save time).
 */
final class BonusCalcRepository extends Repository
{
    private const EMPLOYEE_NAME = "COALESCE(
        NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(e.first_name), ''), NULLIF(TRIM(e.last_name), ''))), ''),
        NULLIF(TRIM(e.name), '')
    )";

    /** @return list<array<string, mixed>> */
    public function rowsForYear(string $year): array
    {
        return $this->many(
            'SELECT r.id, r.financial_year, r.sales_employee_id, r.deleted_at, e.employee_code, e.deleted_at AS employee_deleted_at, '
            . self::EMPLOYEE_NAME . ' AS employee_name
             FROM bonus_calc_rows r
             JOIN sales_employees e ON e.id = r.sales_employee_id
             WHERE r.deleted_at IS NULL AND r.financial_year = ?
             ORDER BY employee_name, e.employee_code, r.id',
            [$year]
        );
    }

    /** @return array<string, mixed>|null */
    public function findRow(int $id): ?array
    {
        return $this->one(
            'SELECT r.id, r.financial_year, r.sales_employee_id, r.deleted_at, e.employee_code, '
            . self::EMPLOYEE_NAME . ' AS employee_name
             FROM bonus_calc_rows r
             JOIN sales_employees e ON e.id = r.sales_employee_id
             WHERE r.id = ?',
            [$id]
        );
    }

    /** @return array<string, mixed>|null */
    public function activeRowForEmployee(string $year, int $employeeId): ?array
    {
        return $this->one(
            'SELECT id, financial_year, sales_employee_id, deleted_at
             FROM bonus_calc_rows
             WHERE deleted_at IS NULL AND financial_year = ? AND sales_employee_id = ?',
            [$year, $employeeId]
        );
    }

    public function insertRowFor(string $year, int $employeeId): int
    {
        return (int) $this->run(
            fn (): int => $this->insertRow('bonus_calc_rows', [
                'financial_year' => $year,
                'sales_employee_id' => $employeeId,
            ]),
            ['bonus_calc_rows_active_employee_year_unique' => ['employeeIds' => 'That employee is already in this financial year.']]
        );
    }

    public function reassign(int $id, int $employeeId): void
    {
        $this->run(
            fn () => $this->pdo()->prepare(
                'UPDATE bonus_calc_rows SET sales_employee_id = ? WHERE id = ? AND deleted_at IS NULL'
            )->execute([$employeeId, $id]),
            ['bonus_calc_rows_active_employee_year_unique' => ['employeeId' => 'That employee is already in this financial year.']]
        );
    }

    public function moveLines(string $year, int $fromEmployeeId, int $toEmployeeId): void
    {
        $this->pdo()->prepare(
            'UPDATE bonus_calc_lines SET sales_employee_id = ? WHERE financial_year = ? AND sales_employee_id = ?'
        )->execute([$toEmployeeId, $year, $fromEmployeeId]);
    }

    public function employeeHasLines(string $year, int $employeeId): bool
    {
        return $this->exists(
            'SELECT 1 FROM bonus_calc_lines WHERE financial_year = ? AND sales_employee_id = ? LIMIT 1',
            [$year, $employeeId]
        );
    }

    public function softDelete(int $id): void
    {
        $this->pdo()->prepare(
            'UPDATE bonus_calc_rows SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL'
        )->execute([$id]);
    }

    /**
     * Saved lines (Sec. Qty, Extra Qty, scheme, PTS) of the employees on one financial year, for the Sec. Sales Value totals of the list.
     *
     * @param list<int> $employeeIds
     * @return array<int, array<int, list<array<string, mixed>>>> saved lines by employee id, then month
     */
    public function sheetLinesForYear(string $year, array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($employeeIds), '?'));
        $rows = $this->many(
            "SELECT sales_employee_id, month, sec_qty, extra_qty, scheme, pts
             FROM bonus_calc_lines
             WHERE financial_year = ? AND sales_employee_id IN ({$marks})",
            [$year, ...$employeeIds]
        );
        $lines = [];
        foreach ($rows as $row) {
            $lines[(int) $row['sales_employee_id']][(int) $row['month']][] = $row;
        }

        return $lines;
    }

    /**
     * Sec. Qty and Closing Stock summed per employee and calendar month across
     * every stockist and product of the financial year. NULL counts as 0. Values
     * are whole hundredths (cents-style integers) so adding them stays exact.
     *
     * @param list<int> $employeeIds
     * @return array<int, array<int, array{sec: int, closing: int}>> employee id => calendar month => totals
     */
    public function monthlyQtyTotals(string $year, array $employeeIds): array
    {
        $employeeIds = array_values(array_filter(array_map('intval', $employeeIds), static fn (int $id): bool => $id > 0));
        if ($employeeIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $rows = $this->many(
            "SELECT sales_employee_id, month,
                    COALESCE(SUM(sec_qty), 0) AS sec_qty,
                    COALESCE(SUM(closing_stock), 0) AS closing_stock
             FROM bonus_calc_lines
             WHERE financial_year = ? AND sales_employee_id IN ($marks)
             GROUP BY sales_employee_id, month",
            [$year, ...$employeeIds],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['sales_employee_id']][(int) $row['month']] = [
                'sec' => (int) round((float) $row['sec_qty'] * 100),
                'closing' => (int) round((float) $row['closing_stock'] * 100),
            ];
        }

        return $out;
    }

    /**
     * Which of these employees have at least one Bonus Calc line in the year.
     *
     * @param list<int> $employeeIds
     * @return list<int>
     */
    public function employeeIdsWithLines(string $year, array $employeeIds): array
    {
        $employeeIds = array_values(array_filter(array_map('intval', $employeeIds), static fn (int $id): bool => $id > 0));
        if ($employeeIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $rows = $this->many(
            "SELECT DISTINCT sales_employee_id FROM bonus_calc_lines WHERE financial_year = ? AND sales_employee_id IN ($marks)",
            [$year, ...$employeeIds],
        );

        return array_map(static fn (array $row): int => (int) $row['sales_employee_id'], $rows);
    }

    /** Active Sales Office employees for the picker. @return list<array<string, mixed>> */
    public function activeEmployees(): array
    {
        return $this->many(
            'SELECT e.id, e.employee_code, ' . self::EMPLOYEE_NAME . ' AS employee_name
             FROM sales_employees e
             WHERE e.deleted_at IS NULL
             ORDER BY employee_name, e.employee_code, e.id'
        );
    }

    /** @return array<string, mixed>|null */
    public function findEmployee(int $id): ?array
    {
        return $this->one(
            'SELECT e.id, e.employee_code, e.deleted_at, ' . self::EMPLOYEE_NAME . ' AS employee_name
             FROM sales_employees e WHERE e.id = ?',
            [$id]
        );
    }

    private const STOCKIST_SELECT = 's.id, s.name, s.code, s.assigned_employee_id, lh.name AS headquarters_name, lh.code AS headquarters_code';

    /** @return list<array<string, mixed>> */
    public function stockistsForEmployee(int $employeeId): array
    {
        return $this->many(
            'SELECT ' . self::STOCKIST_SELECT . '
             FROM stockists s
             LEFT JOIN location_headquarters lh ON lh.id = s.location_headquarters_id
             WHERE s.assigned_employee_id = ? AND s.deleted_at IS NULL
             ORDER BY s.name, s.code, s.id',
            [$employeeId]
        );
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function stockistsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->many(
            'SELECT ' . self::STOCKIST_SELECT . "
             FROM stockists s
             LEFT JOIN location_headquarters lh ON lh.id = s.location_headquarters_id
             WHERE s.id IN ({$marks})",
            $ids
        );
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    /** Every product (deleted ones too), id => name. @return array<int, string> */
    public function productNames(): array
    {
        $names = [];
        foreach ($this->many('SELECT id, name FROM products ORDER BY name, id') as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /** @param list<int> $months */
    public function employeeHasLinesInMonths(string $year, int $employeeId, array $months): bool
    {
        if ($months === []) {
            return false;
        }
        $marks = implode(', ', array_fill(0, count($months), '?'));

        return $this->exists(
            "SELECT 1 FROM bonus_calc_lines WHERE financial_year = ? AND sales_employee_id = ? AND month IN ({$marks}) LIMIT 1",
            [$year, $employeeId, ...$months]
        );
    }

    /** @return list<array<string, mixed>> */
    public function activeProducts(): array
    {
        return $this->many(
            'SELECT id, name, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, deleted_at
             FROM products
             WHERE deleted_at IS NULL
             ORDER BY name, id'
        );
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function productsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->many(
            "SELECT id, name, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, deleted_at
             FROM products WHERE id IN ({$marks})",
            $ids
        );
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        return $byId;
    }

    /** @return list<array<string, mixed>> */
    public function linesForMonth(string $year, int $employeeId, int $month): array
    {
        return $this->linesForMonthQuery($year, $employeeId, $month, false);
    }

    /** Same rows as linesForMonth, locked until the current transaction commits. */
    public function linesForMonthForUpdate(string $year, int $employeeId, int $month): array
    {
        return $this->linesForMonthQuery($year, $employeeId, $month, true);
    }

    private function linesForMonthQuery(string $year, int $employeeId, int $month, bool $lock): array
    {
        $sql = 'SELECT id, financial_year, sales_employee_id, month, stockist_id, product_id,
                    product_name, packaging_unit, mrp, ptr, pts, scheme, net_rate,
                    sec_qty, extra_qty, closing_stock
             FROM bonus_calc_lines
             WHERE financial_year = ? AND sales_employee_id = ? AND month = ?';
        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        return $this->many($sql, [$year, $employeeId, $month]);
    }

    /** @param array<string, mixed> $fields */
    public function insertLine(array $fields): int
    {
        return $this->insertRow('bonus_calc_lines', $fields);
    }

    /** @param array<string, mixed> $fields */
    public function updateLineQuantities(int $id, array $fields): void
    {
        $this->updateRow('bonus_calc_lines', $id, $fields);
    }

    public function deleteLine(int $id): void
    {
        $this->pdo()->prepare('DELETE FROM bonus_calc_lines WHERE id = ?')->execute([$id]);
    }

    public function stockistLineCount(int $stockistId): int
    {
        $statement = $this->pdo()->prepare('SELECT COUNT(*) FROM bonus_calc_lines WHERE stockist_id = ?');
        $statement->execute([$stockistId]);

        return (int) $statement->fetchColumn();
    }
}
