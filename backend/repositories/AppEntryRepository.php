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

    /** @return list<array<string, mixed>> */
    public function submittedForMonth(string $year, int $month, bool $unapprovedOnly = true): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM app_month_entries e
                WHERE e.financial_year = ? AND e.month = ?';
        if ($unapprovedOnly) {
            $sql .= " AND e.status IN ('submitted','rejected')";
        }
        $sql .= ' ORDER BY e.sales_employee_id, e.stockist_id, e.product_id';

        return $this->many($sql, [$year, $month]);
    }

    /** @return list<array<string, mixed>> */
    public function incompleteEmployees(string $year, int $month, array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));

        return $this->many(
            "SELECT sales_employee_id, COUNT(*) AS submitted_count
             FROM app_month_entries
             WHERE financial_year = ? AND month = ? AND status IN ('submitted','approved')
               AND sales_employee_id IN ({$marks})
             GROUP BY sales_employee_id",
            [$year, $month, ...$employeeIds],
        );
    }

    public function productLabel(int $productId): string
    {
        $row = $this->one('SELECT name FROM products WHERE id = ?', [$productId]);
        $name = isset($row['name']) ? trim((string) $row['name']) : '';

        return $name;
    }

    public function addComment(int $entryId, int $authorId, string $body, string $now): int
    {
        return $this->insertRow('app_entry_comments', [
            'entry_id' => $entryId,
            'author_user_id' => $authorId,
            'body' => $body,
            'created_at' => $now,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function comments(int $entryId): array
    {
        return $this->many(
            'SELECT c.id, c.entry_id, c.author_user_id, c.body, c.created_at, u.name AS author_name
             FROM app_entry_comments c
             JOIN users u ON u.id = c.author_user_id
             WHERE c.entry_id = ?
             ORDER BY c.id',
            [$entryId],
        );
    }

    /**
     * One dated history row (submitted, approved or rejected) for a product entry.
     * actorRole is the role at that moment: employee, manager or super_admin.
     */
    public function recordEvent(int $entryId, string $event, ?int $actorUserId, ?string $actorRole, ?string $note, string $at): int
    {
        return $this->insertRow('app_entry_events', [
            'entry_id' => $entryId,
            'event' => $event,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actorRole,
            'note' => $note,
            'occurred_at' => $at,
            'created_at' => $at,
        ]);
    }

    /**
     * @param list<int> $entryIds
     * @return list<array<string, mixed>>
     */
    public function eventsForEntries(array $entryIds): array
    {
        $entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds), static fn (int $id): bool => $id > 0)));
        if ($entryIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($entryIds), '?'));

        return $this->many(
            "SELECT v.id, v.entry_id, v.event, v.actor_user_id, v.actor_role, v.note, v.occurred_at, u.name AS actor_name
             FROM app_entry_events v
             LEFT JOIN users u ON u.id = v.actor_user_id
             WHERE v.entry_id IN ({$marks})
             ORDER BY v.occurred_at, v.id",
            $entryIds,
        );
    }

    /**
     * Comments for many entries, each with the author's role toward that entry
     * (employee = the entry's own employee, super_admin, otherwise manager).
     *
     * @param list<int> $entryIds
     * @return list<array<string, mixed>>
     */
    public function commentsForEntries(array $entryIds): array
    {
        $entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds), static fn (int $id): bool => $id > 0)));
        if ($entryIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($entryIds), '?'));

        return $this->many(
            "SELECT c.id, c.entry_id, c.author_user_id, c.body, c.created_at, u.name AS author_name,
                    CASE WHEN u.sales_employee_id = e.sales_employee_id THEN 'employee'
                         WHEN r.slug = 'super_admin' THEN 'super_admin'
                         ELSE 'manager' END AS author_role
             FROM app_entry_comments c
             JOIN app_month_entries e ON e.id = c.entry_id
             JOIN users u ON u.id = c.author_user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE c.entry_id IN ({$marks})
             ORDER BY c.created_at, c.id",
            $entryIds,
        );
    }

    public function recordedDeadlineEvent(string $kind, string $year, int $month, ?int $employeeId, ?int $entryId): bool
    {
        return $this->exists(
            'SELECT 1 FROM app_deadline_events
             WHERE kind = ? AND financial_year = ? AND month = ?
               AND (sales_employee_id <=> ?) AND (entry_id <=> ?)',
            [$kind, $year, $month, $employeeId, $entryId],
        );
    }

    public function recordDeadlineEvent(string $kind, string $year, int $month, ?int $employeeId, ?int $entryId, string $now): void
    {
        if ($this->recordedDeadlineEvent($kind, $year, $month, $employeeId, $entryId)) {
            return;
        }
        $this->insertRow('app_deadline_events', [
            'kind' => $kind,
            'financial_year' => $year,
            'month' => $month,
            'sales_employee_id' => $employeeId,
            'entry_id' => $entryId,
            'created_at' => $now,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function activeEmployeesWithEmail(): array
    {
        return $this->many(
            'SELECT e.id, e.first_name, e.last_name, e.name, e.employee_code, e.email, e.designation, u.id AS user_id
             FROM sales_employees e
             JOIN users u ON u.sales_employee_id = e.id AND u.status = \'active\'
             WHERE e.deleted_at IS NULL AND e.email IS NOT NULL AND TRIM(e.email) <> \'\'
             ORDER BY e.id',
        );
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
