<?php

declare(strict_types=1);

namespace App\Repositories;

final class AppEntryRepository extends Repository
{
    private const COLUMNS = 'e.id, e.financial_year, e.month, e.sales_employee_id, e.stockist_id, e.product_id,
        e.sec_qty, e.closing_stock, e.status, e.submitted_at, e.submitted_by, e.approved_at, e.approved_by,
        e.rejected_at, e.rejected_by, e.reject_reason, e.resubmit_until, e.is_late, e.is_escalated, e.escalated_at,
        e.office_edited_at, e.office_edited_by, e.created_at, e.updated_at';

    public function find(int $id): ?array
    {
        return $this->one('SELECT ' . self::COLUMNS . ' FROM app_month_entries e WHERE e.id = ?', [$id]);
    }

    /** Lock one entry for the rest of the current transaction. */
    public function findForUpdate(int $id): ?array
    {
        return $this->one('SELECT ' . self::COLUMNS . ' FROM app_month_entries e WHERE e.id = ? FOR UPDATE', [$id]);
    }

    public function findSlot(string $year, int $employeeId, int $month, int $stockistId, int $productId): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM app_month_entries e
             WHERE e.financial_year = ? AND e.sales_employee_id = ? AND e.month = ? AND e.stockist_id = ? AND e.product_id = ?',
            [$year, $employeeId, $month, $stockistId, $productId],
        );
    }

    /**
     * Lock the slot row for the rest of the current transaction.
     * A missing row still takes the unique-key gap lock, so two submits cannot both insert.
     */
    public function findSlotForUpdate(string $year, int $employeeId, int $month, int $stockistId, int $productId): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM app_month_entries e
             WHERE e.financial_year = ? AND e.sales_employee_id = ? AND e.month = ? AND e.stockist_id = ? AND e.product_id = ?
             FOR UPDATE',
            [$year, $employeeId, $month, $stockistId, $productId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function forEmployeeMonth(string $year, int $employeeId, int $month, ?int $stockistId = null): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM app_month_entries e
                WHERE e.financial_year = ? AND e.sales_employee_id = ? AND e.month = ?';
        $params = [$year, $employeeId, $month];
        if ($stockistId !== null) {
            $sql .= ' AND e.stockist_id = ?';
            $params[] = $stockistId;
        }
        $sql .= ' ORDER BY e.stockist_id, e.product_id';

        return $this->many($sql, $params);
    }

    /** @param array<string, mixed> $fields */
    public function insert(array $fields): int
    {
        return $this->insertRow('app_month_entries', $fields);
    }

    /** @param array<string, mixed> $fields */
    public function update(int $id, array $fields): void
    {
        $this->updateRow('app_month_entries', $id, $fields);
    }

    public function stockistLabel(int $stockistId): string
    {
        $row = $this->one('SELECT name FROM stockists WHERE id = ?', [$stockistId]);

        return isset($row['name']) ? trim((string) $row['name']) : '';
    }

    public function productLabel(int $productId): string
    {
        $row = $this->one('SELECT name FROM products WHERE id = ?', [$productId]);
        $name = isset($row['name']) ? trim((string) $row['name']) : '';

        return $name;
    }

    /** @return list<array<string, mixed>> */
    public function assignedStockists(int $employeeId): array
    {
        return $this->many(
            'SELECT s.id, s.name, s.code, s.location_headquarters_id, h.name AS location_headquarters_name
             FROM stockists s
             LEFT JOIN location_headquarters h ON h.id = s.location_headquarters_id
             WHERE s.assigned_employee_id = ? AND s.deleted_at IS NULL
             ORDER BY s.name, s.id',
            [$employeeId],
        );
    }

    public function countForEmployee(int $employeeId): int
    {
        $row = $this->one('SELECT COUNT(*) AS total FROM app_month_entries WHERE sales_employee_id = ?', [$employeeId]);

        return (int) ($row['total'] ?? 0);
    }

    /** @param list<int> $employeeIds */
    public function countStockistsForEmployees(array $employeeIds): int
    {
        $employeeIds = array_values(array_filter(array_map('intval', $employeeIds), static fn (int $id): bool => $id > 0));
        if ($employeeIds === []) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $row = $this->one(
            "SELECT COUNT(*) AS total FROM stockists WHERE assigned_employee_id IN ($marks) AND deleted_at IS NULL",
            $employeeIds,
        );

        return (int) ($row['total'] ?? 0);
    }

    public function stockistAssignedTo(int $stockistId, int $employeeId): bool
    {
        return $this->exists(
            'SELECT 1 FROM stockists WHERE id = ? AND assigned_employee_id = ? AND deleted_at IS NULL',
            [$stockistId, $employeeId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function activeProductsForMonth(string $monthStart): array
    {
        return $this->many(
            'SELECT id, name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, deleted_at
             FROM products
             WHERE deleted_at IS NULL AND introduced_from <= ?
             ORDER BY name, id',
            [$monthStart],
        );
    }

    public function product(int $id): ?array
    {
        return $this->one(
            'SELECT id, name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, deleted_at
             FROM products WHERE id = ?',
            [$id],
        );
    }
}
