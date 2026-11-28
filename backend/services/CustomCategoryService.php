<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CustomCategoryRepository;
use App\Utils\HttpException;

/**
 * Extra category tables on the Products > Category page.
 *
 * - A table has a name (required, 100 characters, unique, not case-sensitive,
 *   and not "Product Type" or "Product Group") and its own text columns, all
 *   named by the admin (at least one, names unique within the table, and not
 *   "Action" / "Actions": Edit and Delete are added to every row
 *   automatically). Tables can be renamed and their columns added, renamed or
 *   removed (soft delete, values stay for history). A table is soft deleted,
 *   and only while no product that is not deleted uses one of its items.
 * - Each item has one text value per column. The first column is required
 *   and is the item's label (product form, product list, CSV); it is unique
 *   among the table's active items. An item is soft deleted, and only while no
 *   product that is not deleted uses it.
 *
 * API body: table { name, columns: [{ id?, name }] } (the list order is the
 * column order; on edit, existing columns left out are removed), item
 * { values: { columnId: text } } (on edit, columns left out keep their value).
 * Field errors for item values are keyed "values.<columnId>".
 */
final class CustomCategoryService
{
    /** Names already used by the built-in tables on the Category page. */
    private const RESERVED = ['product type', 'product group'];

    private const MAX_COLUMNS = 20;

    /** Column names refused: every row gets Edit and Delete automatically. */
    private const RESERVED_COLUMNS = ['action', 'actions'];

    public const ACTION_COLUMN_MESSAGE = 'Edit and Delete are added automatically, so no Action column is needed.';

    public function __construct(private readonly CustomCategoryRepository $records = new CustomCategoryRepository())
    {
    }

    /** Tables in the order they were added, each with its columns and items. @return list<array<string, mixed>> */
    public function list(): array
    {
        $counts = $this->records->itemProductCounts();
        $columns = [];
        foreach ($this->records->activeColumns() as $column) {
            $columns[(int) $column['table_id']][] = $column;
        }
        $values = $this->records->itemValues();
        $items = [];
        foreach ($this->records->activeItems() as $item) {
            $tableId = (int) $item['table_id'];
            $items[$tableId][] = ErpPresenter::productCategoryItem(
                $item,
                $counts[(int) $item['id']] ?? 0,
                $this->visibleValues($columns[$tableId] ?? [], $values[(int) $item['id']] ?? [])
            );
        }

        return array_map(
            static fn (array $table): array => ErpPresenter::productCategoryTable(
                $table,
                $columns[(int) $table['id']] ?? [],
                $items[(int) $table['id']] ?? []
            ),
            $this->records->tables()
        );
    }

    /** @param array<string, mixed> $input */
    public function createTable(array $input): array
    {
        $errors = [];
        Input::onlyFields($input, ['name', 'columns'], $errors);
        $name = $this->tableName($input, $errors);
        // Older callers send only a name: one column named like the table.
        $columns = array_key_exists('columns', $input)
            ? $this->parseColumns($input['columns'], [], $errors)
            : [['id' => null, 'name' => (string) $name]];
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $id = $this->records->transaction(function () use ($name, $columns): int {
            $id = $this->records->insertTable($name);
            foreach ($columns as $index => $column) {
                $this->records->insertColumn($id, $column['name'], $index + 1);
            }
            $after = ['Name' => $name, 'Columns' => $this->columnList($columns)];
            EntityHistory::recordDiff('product_category_table', $id, $name, [], $after);
            AuditLogger::record([
                'module' => 'products',
                'action' => 'create',
                'targetType' => 'product_category_table',
                'targetId' => $id,
                'targetLabel' => $name,
            ]);

            return $id;
        });

        return $this->presentTable($id);
    }

    /** Rename a table and add, rename or remove its columns. @param array<string, mixed> $input */
    public function updateTable(int $id, array $input): array
    {
        $current = $this->records->findTable($id) ?? throw HttpException::notFound('Category table not found.');
        $existing = $this->records->activeColumns($id);
        $errors = [];
        Input::onlyFields($input, ['name', 'columns'], $errors);
        $name = $this->tableName($input, $errors);
        $columns = array_key_exists('columns', $input)
            ? $this->parseColumns($input['columns'], $existing, $errors)
            : array_map(static fn (array $column): array => ['id' => (int) $column['id'], 'name' => $column['name']], $existing);
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        $byId = [];
        foreach ($existing as $column) {
            $byId[(int) $column['id']] = $column;
        }
        $keptIds = array_filter(array_column($columns, 'id'));
        $removed = array_diff_key($byId, array_flip($keptIds));
        $oldFirst = $existing === [] ? null : (int) $existing[0]['id'];
        $newFirst = $columns[0]['id'];
        $relabel = $newFirst !== $oldFirst;
        if ($relabel) {
            $this->checkNewFirstColumn($id, $columns[0], $existing);
        }

        $before = ['Name' => $current['name'], 'Columns' => $this->columnList($existing)];
        $after = ['Name' => $name, 'Columns' => $this->columnList($columns)];
        $orderChanged = array_column($columns, 'id') !== array_map('intval', array_column($existing, 'id'));
        if ($before === $after && !$orderChanged) {
            return $this->presentTable($id);
        }

        $this->records->transaction(function () use ($id, $name, $current, $columns, $byId, $removed, $relabel, $before, $after): void {
            if ($name !== $current['name']) {
                $this->records->renameTable($id, $name);
            }
            foreach (array_keys($removed) as $columnId) {
                $this->records->markColumnDeleted($columnId);
            }
            // Renamed columns first get a temporary name, so two columns can swap names.
            foreach ($columns as $column) {
                if ($column['id'] !== null && $byId[$column['id']]['name'] !== $column['name']) {
                    $this->records->updateColumn($column['id'], ['name' => '#rename#' . $column['id']]);
                }
            }
            $firstId = null;
            foreach ($columns as $index => $column) {
                if ($column['id'] === null) {
                    $columnId = $this->records->insertColumn($id, $column['name'], $index + 1);
                } else {
                    $columnId = $column['id'];
                    $this->records->updateColumn($columnId, ['name' => $column['name'], 'sort_order' => $index + 1]);
                }
                $firstId ??= $columnId;
            }
            if ($relabel && $firstId !== null) {
                $this->records->relabelItems($id, $firstId);
            }
            EntityHistory::recordDiff('product_category_table', $id, $name, $before, $after);
            AuditLogger::record([
                'module' => 'products',
                'action' => 'update',
                'targetType' => 'product_category_table',
                'targetId' => $id,
                'targetLabel' => $name,
                'details' => ['fields' => array_keys(array_diff_assoc($after, $before)) ?: ['Columns']],
            ]);
        });

        return $this->presentTable($id);
    }

    /** Soft delete a table, only while no product uses one of its items. */
    public function deleteTable(int $id): array
    {
        $current = $this->records->findTable($id) ?? throw HttpException::notFound('Category table not found.');
        $used = $this->records->tableProductCount($id);
        if ($used > 0) {
            $noun = $used === 1 ? 'product uses' : 'products use';
            throw HttpException::validation(
                ['record' => "{$used} {$noun} items of {$current['name']}. Change those products first."],
                'This table is in use.'
            );
        }
        $this->records->transaction(function () use ($id, $current): void {
            $this->records->markTableDeleted($id);
            EntityHistory::recordDiff('product_category_table', $id, $current['name'], ['Status' => 'Active'], ['Status' => 'Deleted']);
            AuditLogger::record([
                'module' => 'products',
                'action' => 'delete',
                'targetType' => 'product_category_table',
                'targetId' => $id,
                'targetLabel' => $current['name'],
            ]);
        });

        return ['id' => Presenter::id($id), 'name' => $current['name'], 'deleted' => true];
    }

    /** @param array<string, mixed> $input */
    public function createItem(int $tableId, array $input): array
    {
        $table = $this->records->findTable($tableId) ?? throw HttpException::notFound('Category table not found.');
        $columns = $this->records->activeColumns($tableId);
        $values = $this->itemValues($input, $columns, []);
        $first = $this->firstField($columns);
        $label = (string) $values[(int) $columns[0]['id']];
        $id = $this->records->transaction(function () use ($tableId, $label, $values, $table, $columns, $first): int {
            $id = $this->records->insertItem($tableId, $label, $first);
            $this->records->setItemValues($id, $values);
            EntityHistory::recordDiff('product_category_item', $id, $label, [], ['Table' => $table['name']] + $this->namedValues($columns, $values));
            AuditLogger::record([
                'module' => 'products',
                'action' => 'create',
                'targetType' => 'product_category_item',
                'targetId' => $id,
                'targetLabel' => $label,
            ]);

            return $id;
        });

        return $this->presentItem($id);
    }

    /** @param array<string, mixed> $input */
    public function updateItem(int $id, array $input): array
    {
        $current = $this->findActiveItem($id);
        $tableId = (int) $current['table_id'];
        $columns = $this->records->activeColumns($tableId);
        $stored = $this->visibleValues($columns, $this->records->itemValues([$id])[$id] ?? []);
        $values = $this->itemValues($input, $columns, $stored);
        $changed = array_filter($values, static fn (?string $value, int $columnId): bool => ($stored[$columnId] ?? null) !== $value, ARRAY_FILTER_USE_BOTH);
        if ($changed !== []) {
            $first = $this->firstField($columns);
            $label = (string) $values[(int) $columns[0]['id']];
            $this->records->transaction(function () use ($id, $label, $current, $columns, $stored, $values, $changed, $first): void {
                if ($label !== $current['name']) {
                    $this->records->renameItem($id, $label, $first);
                }
                $this->records->setItemValues($id, $changed);
                $before = $this->namedValues($columns, $stored);
                $after = $this->namedValues($columns, $values);
                EntityHistory::recordDiff('product_category_item', $id, $label, $before, $after);
                AuditLogger::record([
                    'module' => 'products',
                    'action' => 'update',
                    'targetType' => 'product_category_item',
                    'targetId' => $id,
                    'targetLabel' => $label,
                    'details' => ['fields' => array_keys($this->namedValues($columns, $changed))],
                ]);
            });
        }

        return $this->presentItem($id);
    }

    public function deleteItem(int $id): array
    {
        $current = $this->findActiveItem($id);
        $used = $this->records->itemProductCount($id);
        if ($used > 0) {
            $noun = $used === 1 ? 'product uses' : 'products use';
            throw HttpException::validation(
                ['record' => "{$used} {$noun} this item. Change those products first."],
                'This item is in use.'
            );
        }
        $this->records->transaction(function () use ($id, $current): void {
            $this->records->markItemDeleted($id);
            EntityHistory::recordDiff('product_category_item', $id, $current['name'], ['Status' => 'Active'], ['Status' => 'Deleted']);
            AuditLogger::record([
                'module' => 'products',
                'action' => 'delete',
                'targetType' => 'product_category_item',
                'targetId' => $id,
                'targetLabel' => $current['name'],
            ]);
        });

        return ErpPresenter::productCategory($this->records->findItem($id) ?? $current, 0);
    }

    /** @return array<string, mixed> */
    private function findActiveItem(int $id): array
    {
        $current = $this->records->findItem($id);
        if ($current === null || $current['deleted_at'] !== null || $this->records->findTable((int) $current['table_id']) === null) {
            throw HttpException::notFound('Item not found.');
        }

        return $current;
    }

    /** @param array<string, mixed> $input @param array<string, string> $errors */
    private function tableName(array $input, array &$errors): ?string
    {
        $name = Input::text($input, 'name', 'table name', 100, $errors);
        if ($name !== null && in_array(mb_strtolower($name), self::RESERVED, true)) {
            $errors['name'] = 'This name is already used by a table on the Category page.';

            return null;
        }

        return $name;
    }

    /**
     * The column list sent for a table: [{ id?, name }], at least one, names
     * unique (not case-sensitive). An id must be one of the table's columns.
     *
     * @param list<array<string, mixed>> $existing active columns of the table
     * @param array<string, string> $errors
     * @return list<array{id: ?int, name: string}>
     */
    private function parseColumns(mixed $value, array $existing, array &$errors): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $errors['columns'] = 'Columns must be a list.';

            return [];
        }
        if ($value === []) {
            $errors['columns'] = 'Add at least one column.';

            return [];
        }
        if (count($value) > self::MAX_COLUMNS) {
            $errors['columns'] = 'A table can have at most ' . self::MAX_COLUMNS . ' columns.';

            return [];
        }
        $known = array_flip(array_map('intval', array_column($existing, 'id')));
        $columns = [];
        $seenNames = [];
        $seenIds = [];
        foreach ($value as $index => $entry) {
            $position = $index + 1;
            if (!is_array($entry)) {
                $errors['columns'] = "Column {$position} is not valid.";

                return [];
            }
            $id = null;
            if (array_key_exists('id', $entry) && $entry['id'] !== null && $entry['id'] !== '') {
                $id = Input::id($entry['id']);
                if ($id === null || !isset($known[$id]) || isset($seenIds[$id])) {
                    $errors['columns'] = "Column {$position} is not a column of this table.";

                    return [];
                }
                $seenIds[$id] = true;
            }
            $rowErrors = [];
            $name = Input::text($entry, 'name', "name of column {$position}", 100, $rowErrors);
            if ($name === null) {
                $errors['columns'] = (string) reset($rowErrors);

                return [];
            }
            $key = mb_strtolower($name);
            if (in_array($key, self::RESERVED_COLUMNS, true)) {
                $errors['columns'] = self::ACTION_COLUMN_MESSAGE;

                return [];
            }
            if (isset($seenNames[$key])) {
                $errors['columns'] = "Two columns are named \"{$name}\". Column names must be different.";

                return [];
            }
            $seenNames[$key] = true;
            $columns[] = ['id' => $id, 'name' => $name];
        }

        return $columns;
    }

    /**
     * A different column becomes the first one: its values become the item
     * labels, so every active item needs one, and they must be different.
     *
     * @param array{id: ?int, name: string} $first
     * @param list<array<string, mixed>> $existing
     */
    private function checkNewFirstColumn(int $tableId, array $first, array $existing): void
    {
        $items = $this->records->activeItemsOf($tableId);
        if ($items === [] || $existing === []) {
            return;
        }
        if ($first['id'] === null) {
            throw HttpException::validation(['columns' => "The items need a value in the first column. Add \"{$first['name']}\" after the existing columns."]);
        }
        $values = $this->records->itemValues(array_map(static fn (array $item): int => (int) $item['id'], $items));
        $seen = [];
        foreach ($items as $item) {
            $value = $values[(int) $item['id']][$first['id']] ?? '';
            if ($value === '') {
                throw HttpException::validation(['columns' => "\"{$item['name']}\" has no {$first['name']}. Fill it in before making {$first['name']} the first column."]);
            }
            $key = mb_strtolower($value);
            if (isset($seen[$key])) {
                throw HttpException::validation(['columns' => "Two items have the {$first['name']} \"{$value}\". The first column must be different for every item."]);
            }
            $seen[$key] = true;
        }
    }

    /**
     * Values sent for an item, merged over $stored. First column required.
     *
     * @param array<string, mixed> $input
     * @param list<array<string, mixed>> $columns active columns, in order
     * @param array<int, string> $stored
     * @return array<int, ?string> column id => value (null when empty), every active column
     */
    private function itemValues(array $input, array $columns, array $stored): array
    {
        $errors = [];
        Input::onlyFields($input, ['values', 'name'], $errors);
        if ($columns === []) {
            throw HttpException::validation(['record' => 'Add a column to this table first.']);
        }
        $firstId = (int) $columns[0]['id'];
        $sent = $input['values'] ?? [];
        // Older callers send { name }: the first column's value.
        if (!array_key_exists('values', $input) && array_key_exists('name', $input)) {
            $sent = [(string) $firstId => $input['name']];
        }
        if (!is_array($sent)) {
            throw HttpException::validation(['values' => 'Values must be an object of column ids and text.']);
        }
        $known = [];
        foreach ($columns as $column) {
            $known[(int) $column['id']] = $column;
        }
        foreach (array_keys($sent) as $key) {
            if (!isset($known[(int) $key]) || (string) (int) $key !== (string) $key) {
                $errors['values'] = 'One of the columns does not exist in this table.';
            }
        }
        $result = [];
        foreach ($known as $columnId => $column) {
            $field = 'values.' . $columnId;
            $given = array_key_exists($columnId, $sent) ? $sent[$columnId] : ($stored[$columnId] ?? null);
            $holder = [$field => $given];
            $value = $columnId === $firstId
                ? Input::text($holder, $field, $column['name'], 100, $errors)
                : Input::optionalText($holder, $field, $column['name'], 100, $errors);
            $result[$columnId] = $value === '' ? null : $value;
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return $result;
    }

    /** @param list<array<string, mixed>> $columns */
    private function firstField(array $columns): string
    {
        return 'values.' . (int) $columns[0]['id'];
    }

    /**
     * @param list<array<string, mixed>> $columns
     * @param array<int, string> $values
     * @return array<int, string>
     */
    private function visibleValues(array $columns, array $values): array
    {
        $visible = [];
        foreach ($columns as $column) {
            $value = $values[(int) $column['id']] ?? null;
            if ($value !== null && $value !== '') {
                $visible[(int) $column['id']] = $value;
            }
        }

        return $visible;
    }

    /**
     * Column name => value, for history.
     *
     * @param list<array<string, mixed>> $columns
     * @param array<int, ?string> $values
     * @return array<string, ?string>
     */
    private function namedValues(array $columns, array $values): array
    {
        $named = [];
        foreach ($columns as $column) {
            if (array_key_exists((int) $column['id'], $values)) {
                $named[(string) $column['name']] = $values[(int) $column['id']];
            }
        }

        return $named;
    }

    /** @param list<array<string, mixed>> $columns */
    private function columnList(array $columns): string
    {
        return implode(', ', array_map(static fn (array $column): string => (string) $column['name'], $columns));
    }

    private function presentTable(int $id): array
    {
        foreach ($this->list() as $table) {
            if ((int) $table['id'] === $id) {
                return $table;
            }
        }
        throw HttpException::notFound('Category table not found.');
    }

    private function presentItem(int $id): array
    {
        $item = $this->records->findItem($id) ?? throw HttpException::notFound('Item not found.');
        $columns = $this->records->activeColumns((int) $item['table_id']);

        return ErpPresenter::productCategoryItem(
            $item,
            $this->records->itemProductCount($id),
            $this->visibleValues($columns, $this->records->itemValues([$id])[$id] ?? [])
        );
    }
}
