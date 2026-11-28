<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Extra category tables added on the Products > Category page, their
 * user-defined text columns, their items (one text value per column; the first
 * column's value is cached in product_category_items.name as the item's label),
 * and the item each product picks from each table.
 */
final class CustomCategoryRepository extends Repository
{
    private const TABLE_COLUMNS = 'id, name, sort_order, deleted_at, created_at, updated_at';
    private const DUPLICATE_TABLE = ['product_category_tables_active_name_unique' => ['name' => 'A category table with this name already exists.']];
    private const ITEM_COLUMNS = 'id, table_id, name, deleted_at, created_at, updated_at';
    private const COLUMN_COLUMNS = 'id, table_id, name, sort_order, deleted_at, created_at, updated_at';
    private const DUPLICATE_COLUMN = ['product_category_columns_active_name_unique' => ['columns' => 'Two columns of this table have the same name.']];

    /** Tables that are not deleted. @return list<array<string, mixed>> */
    public function tables(): array
    {
        return $this->many('SELECT ' . self::TABLE_COLUMNS . ' FROM product_category_tables WHERE deleted_at IS NULL ORDER BY sort_order, id');
    }

    /** A table that is not deleted. @return array<string, mixed>|null */
    public function findTable(int $id): ?array
    {
        return $this->one('SELECT ' . self::TABLE_COLUMNS . ' FROM product_category_tables WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /** Hide a table. Its columns, items and values stay for history. */
    public function markTableDeleted(int $id): void
    {
        $this->pdo()->prepare('UPDATE product_category_tables SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);
    }

    /** Products (not deleted) that use any item of this table. */
    public function tableProductCount(int $id): int
    {
        $statement = $this->pdo()->prepare(
            'SELECT COUNT(DISTINCT v.product_id) FROM product_category_values v JOIN products p ON p.id = v.product_id
             WHERE v.table_id = ? AND p.deleted_at IS NULL'
        );
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    public function insertTable(string $name): int
    {
        return (int) $this->run(
            function () use ($name): int {
                $next = (int) $this->pdo()->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_category_tables')->fetchColumn();

                return $this->insertRow('product_category_tables', ['name' => $name, 'sort_order' => $next]);
            },
            self::DUPLICATE_TABLE
        );
    }

    public function renameTable(int $id, string $name): void
    {
        $this->run(
            fn () => $this->updateRow('product_category_tables', $id, ['name' => $name]),
            self::DUPLICATE_TABLE
        );
    }

    /** Items that are not deleted, every table, by name. @return list<array<string, mixed>> */
    public function activeItems(): array
    {
        return $this->many('SELECT ' . self::ITEM_COLUMNS . ' FROM product_category_items WHERE deleted_at IS NULL ORDER BY name, id');
    }

    /** @return array<string, mixed>|null */
    public function findItem(int $id): ?array
    {
        return $this->one('SELECT ' . self::ITEM_COLUMNS . ' FROM product_category_items WHERE id = ?', [$id]);
    }

    /** @param list<int> $ids @return array<int, array<string, mixed>> */
    public function itemsById(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $indexed = [];
        foreach ($this->many('SELECT ' . self::ITEM_COLUMNS . " FROM product_category_items WHERE id IN ({$marks})", array_values($ids)) as $row) {
            $indexed[(int) $row['id']] = $row;
        }

        return $indexed;
    }

    /** $field is the form field a duplicate label is reported on. */
    public function insertItem(int $tableId, string $name, string $field = 'name'): int
    {
        return (int) $this->run(
            fn (): int => $this->insertRow('product_category_items', ['table_id' => $tableId, 'name' => $name]),
            ['product_category_items_active_name_unique' => [$field => 'This item already exists in this table.']]
        );
    }

    public function renameItem(int $id, string $name, string $field = 'name'): void
    {
        $this->run(
            fn () => $this->updateRow('product_category_items', $id, ['name' => $name]),
            ['product_category_items_active_name_unique' => [$field => 'This item already exists in this table.']]
        );
    }

    /** Active items of one table. @return list<array<string, mixed>> */
    public function activeItemsOf(int $tableId): array
    {
        return $this->many('SELECT ' . self::ITEM_COLUMNS . ' FROM product_category_items WHERE table_id = ? AND deleted_at IS NULL ORDER BY id', [$tableId]);
    }

    /**
     * Columns that are not removed, in their order.
     *
     * @return list<array<string, mixed>>
     */
    public function activeColumns(?int $tableId = null): array
    {
        return $tableId === null
            ? $this->many('SELECT ' . self::COLUMN_COLUMNS . ' FROM product_category_columns WHERE deleted_at IS NULL ORDER BY table_id, sort_order, id')
            : $this->many('SELECT ' . self::COLUMN_COLUMNS . ' FROM product_category_columns WHERE table_id = ? AND deleted_at IS NULL ORDER BY sort_order, id', [$tableId]);
    }

    public function insertColumn(int $tableId, string $name, int $sortOrder): int
    {
        return (int) $this->run(
            fn (): int => $this->insertRow('product_category_columns', ['table_id' => $tableId, 'name' => $name, 'sort_order' => $sortOrder]),
            self::DUPLICATE_COLUMN
        );
    }

    /** @param array<string, mixed> $fields name and / or sort_order */
    public function updateColumn(int $id, array $fields): void
    {
        $this->run(fn () => $this->updateRow('product_category_columns', $id, $fields), self::DUPLICATE_COLUMN);
    }

    /** Hide a column. Its values stay for history. */
    public function markColumnDeleted(int $id): void
    {
        $this->pdo()->prepare('UPDATE product_category_columns SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);
    }

    /**
     * Stored values: item id => [column id => value].
     *
     * @param list<int>|null $itemIds null for every item
     * @return array<int, array<int, string>>
     */
    public function itemValues(?array $itemIds = null): array
    {
        if ($itemIds === []) {
            return [];
        }
        if ($itemIds === null) {
            $rows = $this->many('SELECT item_id, column_id, value FROM product_category_item_values');
        } else {
            $marks = implode(', ', array_fill(0, count($itemIds), '?'));
            $rows = $this->many("SELECT item_id, column_id, value FROM product_category_item_values WHERE item_id IN ({$marks})", array_values($itemIds));
        }
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['item_id']][(int) $row['column_id']] = (string) $row['value'];
        }

        return $grouped;
    }

    /** Set an item's values. @param array<int, ?string> $values column id => value (null clears it). */
    public function setItemValues(int $itemId, array $values): void
    {
        $upsert = $this->pdo()->prepare(
            'INSERT INTO product_category_item_values (item_id, column_id, value) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        $clear = $this->pdo()->prepare('DELETE FROM product_category_item_values WHERE item_id = ? AND column_id = ?');
        foreach ($values as $columnId => $value) {
            if ($value === null || $value === '') {
                $clear->execute([$itemId, $columnId]);
            } else {
                $upsert->execute([$itemId, $columnId, $value]);
            }
        }
    }

    /**
     * The first column changed: every active item of the table takes its label
     * from $columnId. Two steps, so labels that swap between items do not hit
     * the unique key half way.
     */
    public function relabelItems(int $tableId, int $columnId): void
    {
        $this->pdo()->prepare(
            "UPDATE product_category_items SET name = CONCAT('#relabel#', id) WHERE table_id = ? AND deleted_at IS NULL"
        )->execute([$tableId]);
        $this->run(
            fn () => $this->pdo()->prepare(
                'UPDATE product_category_items i
                 JOIN product_category_item_values v ON v.item_id = i.id AND v.column_id = ?
                 SET i.name = v.value
                 WHERE i.table_id = ? AND i.deleted_at IS NULL'
            )->execute([$columnId, $tableId]),
            ['product_category_items_active_name_unique' => ['columns' => 'The new first column has the same value for two items.']]
        );
    }

    public function markItemDeleted(int $id): void
    {
        $this->pdo()->prepare('UPDATE product_category_items SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL')->execute([$id]);
    }

    /** Products (not deleted) that use this item. */
    public function itemProductCount(int $id): int
    {
        $statement = $this->pdo()->prepare(
            'SELECT COUNT(*) FROM product_category_values v JOIN products p ON p.id = v.product_id
             WHERE v.item_id = ? AND p.deleted_at IS NULL'
        );
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    /** Number of active products per item id. @return array<int, int> */
    public function itemProductCounts(): array
    {
        $counts = [];
        $rows = $this->many(
            'SELECT v.item_id, COUNT(*) AS total FROM product_category_values v JOIN products p ON p.id = v.product_id
             WHERE p.deleted_at IS NULL GROUP BY v.item_id'
        );
        foreach ($rows as $row) {
            $counts[(int) $row['item_id']] = (int) $row['total'];
        }

        return $counts;
    }

    /** product id => [table id => item id], tables that are not deleted only. @return array<int, array<int, int>> */
    public function valuesByProduct(?int $productId = null): array
    {
        $sql = 'SELECT v.product_id, v.table_id, v.item_id FROM product_category_values v
                JOIN product_category_tables t ON t.id = v.table_id AND t.deleted_at IS NULL';
        $rows = $productId === null
            ? $this->many($sql)
            : $this->many($sql . ' WHERE v.product_id = ?', [$productId]);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['product_id']][(int) $row['table_id']] = (int) $row['item_id'];
        }

        return $grouped;
    }

    /**
     * Store a product's picks. Tables left out are cleared; picks in deleted
     * tables stay for history.
     *
     * @param array<int, int> $values table id => item id
     */
    public function replaceProductValues(int $productId, array $values): void
    {
        $this->pdo()->prepare(
            'DELETE v FROM product_category_values v JOIN product_category_tables t ON t.id = v.table_id
             WHERE v.product_id = ? AND t.deleted_at IS NULL'
        )->execute([$productId]);
        $insert = $this->pdo()->prepare('INSERT INTO product_category_values (product_id, table_id, item_id) VALUES (?, ?, ?)');
        foreach ($values as $tableId => $itemId) {
            $insert->execute([$productId, $tableId, $itemId]);
        }
    }
}
