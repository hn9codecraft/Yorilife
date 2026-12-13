<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Import & Export (data transfers): the data_transfers history table, the
 * export queries for the 9 modules and the look-ups the CSV rows need
 * (codes and names to ids). Passwords and password hashes are never selected.
 */
final class DataTransferRepository extends Repository
{
    /** Tables a before/after snapshot may read (never from the request). */
    private const SNAPSHOT_TABLES = [
        'locations', 'location_headquarters', 'sales_employees', 'stockists', 'product_types',
        'product_groups', 'products', 'bonus_calc_lines', 'employees', 'users',
    ];

    /** @param array<string, mixed> $fields */
    public function insert(array $fields): int
    {
        return $this->insertRow('data_transfers', $fields);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one(
            'SELECT t.*, u.name AS performer_name FROM data_transfers t LEFT JOIN users u ON u.id = t.performed_by WHERE t.id = ?',
            [$id]
        );
    }

    /**
     * @param array{direction: ?string, module: ?string, search: ?string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function history(array $filters, int $limit, int $offset): array
    {
        $where = [];
        $params = [];
        if ($filters['direction'] !== null) {
            $where[] = 't.direction = ?';
            $params[] = $filters['direction'];
        }
        if ($filters['module'] !== null) {
            $where[] = 't.module = ?';
            $params[] = $filters['module'];
        }
        if ($filters['search'] !== null) {
            $like = '%' . addcslashes($filters['search'], '%_\\') . '%';
            $where[] = '(t.file_name LIKE ? OR t.module LIKE ? OR t.status LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $sqlWhere = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $total = (int) ($this->one("SELECT COUNT(*) AS c FROM data_transfers t LEFT JOIN users u ON u.id = t.performed_by {$sqlWhere}", $params)['c'] ?? 0);
        $rows = $this->many(
            "SELECT t.*, u.name AS performer_name FROM data_transfers t LEFT JOIN users u ON u.id = t.performed_by {$sqlWhere}
             ORDER BY t.created_at DESC, t.id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** Raw row without timestamps (to tell created / updated / unchanged apart). @return array<string, mixed>|null */
    public function snapshot(string $table, int $id): ?array
    {
        if (!in_array($table, self::SNAPSHOT_TABLES, true)) {
            throw new \InvalidArgumentException('Unknown snapshot table.');
        }
        $row = $this->one("SELECT * FROM {$table} WHERE id = ?", [$id]);
        if ($row === null) {
            return null;
        }
        unset($row['created_at'], $row['updated_at'], $row['password_hash'], $row['auth_epoch'], $row['last_login_at']);
        if ($table === 'sales_employees') {
            $row['_states'] = array_column($this->many('SELECT location_id FROM sales_employee_states WHERE employee_id = ? ORDER BY location_id', [$id]), 'location_id');
            $row['_headquarters'] = array_column($this->many('SELECT location_headquarters_id FROM sales_employee_headquarters WHERE employee_id = ? ORDER BY location_headquarters_id', [$id]), 'location_headquarters_id');
            $row['_managers'] = $this->many('SELECT manager_designation, manager_employee_id FROM sales_employee_managers WHERE employee_id = ? ORDER BY manager_designation', [$id]);
        }

        return $row;
    }

    // ---- look-ups -------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function locationByCodeOrName(string $value): ?array
    {
        return $this->one('SELECT id, name, code FROM locations WHERE UPPER(code) = UPPER(?) LIMIT 1', [$value])
            ?? $this->one('SELECT id, name, code FROM locations WHERE LOWER(name) = LOWER(?) LIMIT 1', [$value]);
    }

    /** @return array<string, mixed>|null */
    public function locationByCode(string $code): ?array
    {
        return $this->one('SELECT id, name, code FROM locations WHERE UPPER(code) = UPPER(?) LIMIT 1', [$code]);
    }

    /** @return array<string, mixed>|null */
    public function locationByName(string $name): ?array
    {
        return $this->one('SELECT id, name, code FROM locations WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name]);
    }

    /** @return array<string, mixed>|null */
    public function locationHeadquartersByCode(string $code): ?array
    {
        return $this->one('SELECT id, location_id, name, code FROM location_headquarters WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code]);
    }

    /** @return array<string, mixed>|null */
    public function locationHeadquartersByName(int $locationId, string $name): ?array
    {
        return $this->one('SELECT id, location_id, name, code FROM location_headquarters WHERE location_id = ? AND LOWER(name) = LOWER(?) LIMIT 1', [$locationId, $name]);
    }

    /**
     * Headquarter (Headquarter List) by code, or by name when that name is unique
     * (within $locationIds when given).
     *
     * @param list<int> $locationIds
     * @return array<string, mixed>|null|false null = not found, false = name is ambiguous
     */
    public function locationHeadquartersByCodeOrName(string $value, array $locationIds = []): array|null|false
    {
        $byCode = $this->locationHeadquartersByCode($value);
        if ($byCode !== null) {
            return $byCode;
        }
        $rows = $this->many('SELECT id, location_id, name, code FROM location_headquarters WHERE LOWER(name) = LOWER(?) ORDER BY id', [$value]);
        if ($locationIds !== [] && count($rows) > 1) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => in_array((int) $r['location_id'], $locationIds, true)));
        }
        if ($rows === []) {
            return null;
        }

        return count($rows) === 1 ? $rows[0] : false;
    }

    /** Headquarters office (headquarters table, used by Announcements > Employees) by code or name. @return array<string, mixed>|null */
    public function officeByCodeOrName(string $value): ?array
    {
        return $this->one('SELECT id, location_id, name, code FROM headquarters WHERE LOWER(code) = LOWER(?) LIMIT 1', [$value])
            ?? $this->one('SELECT id, location_id, name, code FROM headquarters WHERE LOWER(name) = LOWER(?) ORDER BY id LIMIT 1', [$value]);
    }

    /** @return array<string, mixed>|null */
    public function activeSalesEmployeeByCode(string $code): ?array
    {
        return $this->one('SELECT id, employee_code, email, designation FROM sales_employees WHERE deleted_at IS NULL AND employee_code = ? LIMIT 1', [$code]);
    }

    /** @return array<string, mixed>|null */
    public function activeSalesEmployeeByEmail(string $email): ?array
    {
        return $this->one('SELECT id, employee_code, email, designation FROM sales_employees WHERE deleted_at IS NULL AND LOWER(TRIM(email)) = LOWER(TRIM(?)) LIMIT 1', [$email]);
    }

    public function salesEmployeeHasLogin(int $employeeId): bool
    {
        return $this->exists('SELECT 1 FROM users WHERE sales_employee_id = ?', [$employeeId]);
    }

    /** @return list<int> */
    public function salesEmployeeStateIds(int $employeeId): array
    {
        return array_map('intval', array_column($this->many('SELECT location_id FROM sales_employee_states WHERE employee_id = ?', [$employeeId]), 'location_id'));
    }

    /** @return array<string, mixed>|null */
    public function stockistByCode(string $code): ?array
    {
        return $this->one('SELECT id, code, name, assigned_employee_id FROM stockists WHERE deleted_at IS NULL AND LOWER(TRIM(code)) = LOWER(TRIM(?)) LIMIT 1', [$code]);
    }

    /** @return array<string, mixed>|null */
    public function activeCategoryByName(string $kind, string $name): ?array
    {
        $table = $kind === 'group' ? 'product_groups' : 'product_types';

        return $this->one("SELECT id, name FROM {$table} WHERE deleted_at IS NULL AND LOWER(name) = LOWER(?) LIMIT 1", [$name]);
    }

    /** @return array<string, mixed>|null */
    public function activeProductBySku(string $sku): ?array
    {
        return $this->one('SELECT id, code, name, introduced_from, deleted_at FROM products WHERE deleted_at IS NULL AND LOWER(code) = LOWER(?) LIMIT 1', [$sku]);
    }

    /** @return array<string, mixed>|null */
    public function bonusLine(string $year, int $employeeId, int $month, int $stockistId, int $productId): ?array
    {
        return $this->one(
            'SELECT id, sec_qty, extra_qty, closing_stock FROM bonus_calc_lines
             WHERE financial_year = ? AND sales_employee_id = ? AND month = ? AND stockist_id = ? AND product_id = ?',
            [$year, $employeeId, $month, $stockistId, $productId]
        );
    }

    public function stockistHasLinesInMonth(string $year, int $employeeId, int $month, int $stockistId): bool
    {
        return $this->exists(
            'SELECT 1 FROM bonus_calc_lines WHERE financial_year = ? AND sales_employee_id = ? AND month = ? AND stockist_id = ? LIMIT 1',
            [$year, $employeeId, $month, $stockistId]
        );
    }

    /** @return array<string, mixed>|null */
    public function announcementEmployeeByEmail(string $email): ?array
    {
        return $this->one('SELECT * FROM employees WHERE deleted_at IS NULL AND LOWER(email) = LOWER(?) LIMIT 1', [$email]);
    }

    /** @return list<array<string, mixed>> */
    public function announcementEmployeesByName(string $name): array
    {
        return $this->many('SELECT * FROM employees WHERE deleted_at IS NULL AND LOWER(name) = LOWER(?) ORDER BY id', [$name]);
    }

    /** @return array<string, mixed>|null user without password hash */
    public function userByEmail(string $email): ?array
    {
        return $this->one(
            'SELECT u.id, u.name, u.email, u.status, r.slug AS role_slug, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id WHERE LOWER(u.email) = LOWER(?) LIMIT 1',
            [$email]
        );
    }

    // ---- exports (rows in CSV column order) -----------------------------------

    /** @return list<list<mixed>> */
    public function exportStates(): array
    {
        return $this->rows('SELECT name, code FROM locations ORDER BY name, id');
    }

    /** @return list<list<mixed>> */
    public function exportHeadquarters(): array
    {
        return $this->rows(
            'SELECT l.code, l.name, lh.name, lh.code, lh.address, lh.pincode, lh.phone, lh.email
             FROM location_headquarters lh JOIN locations l ON l.id = lh.location_id
             ORDER BY l.name, lh.position, lh.id'
        );
    }

    /** @return list<list<mixed>> */
    public function exportEmployees(): array
    {
        return $this->rows(
            "SELECT e.employee_code, e.first_name, e.last_name, e.designation, e.email, e.phone,
                    (SELECT GROUP_CONCAT(COALESCE(NULLIF(l.code, ''), l.name) ORDER BY l.name SEPARATOR '; ')
                       FROM sales_employee_states s JOIN locations l ON l.id = s.location_id WHERE s.employee_id = e.id),
                    (SELECT GROUP_CONCAT(COALESCE(NULLIF(lh.code, ''), lh.name) ORDER BY lh.name SEPARATOR '; ')
                       FROM sales_employee_headquarters h JOIN location_headquarters lh ON lh.id = h.location_headquarters_id WHERE h.employee_id = e.id),
                    (SELECT GROUP_CONCAT(COALESCE(NULLIF(m.employee_code, ''), m.email) ORDER BY m.designation SEPARATOR '; ')
                       FROM sales_employee_managers sm JOIN sales_employees m ON m.id = sm.manager_employee_id AND m.deleted_at IS NULL
                       WHERE sm.employee_id = e.id AND m.designation = sm.manager_designation)
             FROM sales_employees e
             WHERE e.deleted_at IS NULL
             ORDER BY e.employee_code IS NULL, e.employee_code, e.id"
        );
    }

    /** @return list<list<mixed>> */
    public function exportStockists(): array
    {
        return $this->rows(
            "SELECT s.code, s.name, COALESCE(NULLIF(lh.code, ''), lh.name), COALESCE(NULLIF(e.employee_code, ''), e.email),
                    s.address, s.email, s.phone, s.pincode,
                    s.drug_licence_no, s.drug_licence_valid_upto, s.drug_licence_20b_no, s.drug_licence_20b_valid_upto,
                    s.drug_licence_21b_no, s.drug_licence_21b_valid_upto, s.food_licence_no, s.food_licence_valid_upto,
                    s.fssai_licence_no, s.fssai_licence_valid_upto
             FROM stockists s
             LEFT JOIN location_headquarters lh ON lh.id = s.location_headquarters_id
             LEFT JOIN sales_employees e ON e.id = s.assigned_employee_id AND e.deleted_at IS NULL
             WHERE s.deleted_at IS NULL
             ORDER BY s.code IS NULL, s.code, s.id"
        );
    }

    /** @return list<list<mixed>> */
    public function exportProductCategories(): array
    {
        return $this->rows(
            "SELECT 'type', name FROM product_types WHERE deleted_at IS NULL
             UNION ALL
             SELECT 'group', name FROM product_groups WHERE deleted_at IS NULL
             ORDER BY 1 DESC, 2"
        );
    }

    /** @return list<list<mixed>> */
    public function exportProducts(): array
    {
        return $this->rows(
            "SELECT p.code, p.name, DATE_FORMAT(p.introduced_from, '%Y-%m'), pt.name, p.packaging_unit, pg.name,
                    p.mrp, p.ptr, p.pts, p.scheme, p.net_rate
             FROM products p
             LEFT JOIN product_types pt ON pt.id = p.product_type_id
             LEFT JOIN product_groups pg ON pg.id = p.product_group_id
             WHERE p.deleted_at IS NULL
             ORDER BY p.name, p.id"
        );
    }

    /** @return list<list<mixed>> */
    public function exportBonusCalc(string $year, ?int $month, ?int $employeeId, ?int $stockistId): array
    {
        $where = ['b.financial_year = ?'];
        $params = [$year];
        foreach ([['b.month', $month], ['b.sales_employee_id', $employeeId], ['b.stockist_id', $stockistId]] as [$column, $value]) {
            if ($value !== null) {
                $where[] = "{$column} = ?";
                $params[] = $value;
            }
        }

        return $this->rows(
            'SELECT b.financial_year, b.month, e.employee_code, s.code, p.code, b.sec_qty, b.extra_qty, b.closing_stock,
                    e.name, s.name, b.product_name, b.net_rate
             FROM bonus_calc_lines b
             JOIN sales_employees e ON e.id = b.sales_employee_id
             JOIN stockists s ON s.id = b.stockist_id
             JOIN products p ON p.id = b.product_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY (b.month + 8) % 12, e.employee_code, s.code, b.product_name, b.id',
            $params
        );
    }

    /** @return list<list<mixed>> */
    public function exportAnnouncementEmployees(): array
    {
        return $this->rows(
            "SELECT e.name, e.email, e.phone, e.role, COALESCE(NULLIF(l.code, ''), l.name), COALESCE(NULLIF(h.code, ''), h.name), e.status
             FROM employees e
             LEFT JOIN locations l ON l.id = e.location_id
             LEFT JOIN headquarters h ON h.id = e.headquarters_id
             WHERE e.deleted_at IS NULL
             ORDER BY e.name, e.id"
        );
    }

    /** Users without any password column. @return list<list<mixed>> */
    public function exportUsers(): array
    {
        return $this->rows(
            'SELECT u.name, u.email, r.name, u.status FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.name, u.id'
        );
    }

    /** @return list<list<mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_NUM);
    }
}
