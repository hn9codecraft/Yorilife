<?php

declare(strict_types=1);

namespace App\Services;

/** Maps database rows to the shapes the web app already uses. Ids are strings. */
final class ErpPresenter
{
    /** @param array<string, mixed> $row */
    public static function headquarters(array $row): array
    {
        return self::named($row) + [
            'state' => $row['state'] ?? null,
            'locationId' => Presenter::id($row['location_id'] ?? null),
            'locationHeadquartersId' => Presenter::id($row['location_headquarters_id'] ?? null),
            'address' => $row['address'] ?? null,
            'pincode' => $row['pincode'] ?? null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'parentManagerId' => Presenter::id($row['parent_manager_id'] ?? null),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array{id: int, name: string}> $states
     */
    public static function manager(array $row, array $states = []): array
    {
        if ($row['parent_manager_id'] !== null) {
            $parentType = 'manager' . (int) $row['parent_level'];
            $parentId = $row['parent_manager_id'];
        } elseif ($row['parent_headquarters_id'] !== null) {
            $parentType = 'headquarters';
            $parentId = $row['parent_headquarters_id'];
        } else {
            $parentType = null;
            $parentId = null;
        }

        return [
            'id' => Presenter::id($row['id']),
            'level' => (int) $row['level'],
            'name' => $row['name'],
            'code' => $row['code'],
            'email' => $row['email'] ?? null,
            'phone' => $row['phone'] ?? null,
            'states' => array_map(
                static fn (array $state): array => ['id' => Presenter::id($state['id']), 'name' => $state['name']],
                $states,
            ),
            'parentType' => $parentType,
            'parentId' => Presenter::id($parentId),
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
        ];
    }

    /**
     * Nested sales office: 3rd line → 2nd line → 1st line → headquarters → stockists.
     * Records that do not sit on that chain are returned under `unplaced` and are not given a guessed parent.
     *
     * @param list<array<string, mixed>> $managers
     * @param list<array<string, mixed>> $headquarters
     * @param list<array<string, mixed>> $stockists
     * @return array{roots: list<array<string, mixed>>, unplaced: list<array<string, mixed>>}
     */
    public static function salesOfficeHierarchy(array $managers, array $headquarters, array $stockists): array
    {
        $byName = static function (array $left, array $right): int {
            return strcasecmp((string) $left['name'], (string) $right['name']) ?: strcmp((string) $left['id'], (string) $right['id']);
        };
        $node = static function (array $manager): array {
            return [
                'id' => $manager['id'],
                'name' => $manager['name'],
                'code' => $manager['code'],
                'level' => $manager['level'],
            ];
        };

        $placedManagers = [];
        $placedHeadquarters = [];
        $placedStockists = [];
        $roots = [];
        $thirds = array_values(array_filter($managers, static fn (array $manager): bool => $manager['level'] === 3 && $manager['parentId'] === null));
        usort($thirds, $byName);
        foreach ($thirds as $third) {
            $placedManagers[$third['id']] = true;
            $seconds = [];
            foreach ($managers as $second) {
                if ($second['level'] !== 2 || $second['parentType'] !== 'manager3' || $second['parentId'] !== $third['id']) {
                    continue;
                }
                $placedManagers[$second['id']] = true;
                $firsts = [];
                foreach ($managers as $first) {
                    if ($first['level'] !== 1 || $first['parentType'] !== 'manager2' || $first['parentId'] !== $second['id']) {
                        continue;
                    }
                    $placedManagers[$first['id']] = true;
                    $offices = [];
                    foreach ($headquarters as $office) {
                        if ($office['parentManagerId'] !== $first['id']) {
                            continue;
                        }
                        $placedHeadquarters[$office['id']] = true;
                        $shops = [];
                        foreach ($stockists as $stockist) {
                            if ($stockist['headquartersId'] !== $office['id']) {
                                continue;
                            }
                            $placedStockists[$stockist['id']] = true;
                            $shops[] = ['id' => $stockist['id'], 'name' => $stockist['name'], 'code' => $stockist['code']];
                        }
                        usort($shops, $byName);
                        $offices[] = [
                            'id' => $office['id'],
                            'name' => $office['name'],
                            'code' => $office['code'],
                            'state' => $office['state'],
                            'stockists' => $shops,
                        ];
                    }
                    usort($offices, $byName);
                    $firsts[] = $node($first) + ['headquarters' => $offices];
                }
                usort($firsts, $byName);
                $seconds[] = $node($second) + ['children' => $firsts];
            }
            usort($seconds, $byName);
            $roots[] = $node($third) + ['children' => $seconds];
        }

        $unplaced = [];
        foreach ($managers as $manager) {
            if (!isset($placedManagers[$manager['id']])) {
                $unplaced[] = $node($manager) + ['kind' => 'manager'];
            }
        }
        foreach ($headquarters as $office) {
            if (!isset($placedHeadquarters[$office['id']])) {
                $unplaced[] = ['id' => $office['id'], 'name' => $office['name'], 'code' => $office['code'], 'kind' => 'headquarters'];
            }
        }
        foreach ($stockists as $stockist) {
            if (!isset($placedStockists[$stockist['id']])) {
                $unplaced[] = ['id' => $stockist['id'], 'name' => $stockist['name'], 'code' => $stockist['code'], 'kind' => 'stockist'];
            }
        }
        usort($unplaced, $byName);

        return ['roots' => $roots, 'unplaced' => $unplaced];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array{id: int, name: string}> $headquarters
     */
    public static function location(array $row, array $headquarters = []): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'name' => $row['name'],
            'code' => $row['code'],
            'headquarters' => array_map(
                static fn (array $office): array => [
                    'id' => Presenter::id($office['id']),
                    'name' => $office['name'],
                    'code' => $office['code'] ?? null,
                    'address' => $office['address'] ?? null,
                    'pincode' => $office['pincode'] ?? null,
                    'phone' => $office['phone'] ?? null,
                    'email' => $office['email'] ?? null,
                    'createdAt' => isset($office['created_at']) ? Presenter::iso($office['created_at']) : null,
                    'updatedAt' => isset($office['updated_at']) ? Presenter::iso($office['updated_at']) : null,
                ],
                $headquarters,
            ),
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
        ];
    }

    /** @param array<string, mixed> $row */
    public static function stockist(array $row): array
    {
        return self::named($row) + [
            'headquartersId' => Presenter::id($row['headquarters_id'] ?? null),
            'locationHeadquartersId' => Presenter::id($row['location_headquarters_id'] ?? null),
            'assignedEmployeeId' => Presenter::id($row['assigned_employee_id'] ?? null),
            'address' => $row['address'] ?? null,
            'pincode' => $row['pincode'] ?? null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'drugLicenceNo' => $row['drug_licence_no'] ?? null,
            'drugLicenceValidUpto' => $row['drug_licence_valid_upto'] ?? null,
            'drugLicence20bNo' => $row['drug_licence_20b_no'] ?? null,
            'drugLicence20bValidUpto' => $row['drug_licence_20b_valid_upto'] ?? null,
            'drugLicence21bNo' => $row['drug_licence_21b_no'] ?? null,
            'drugLicence21bValidUpto' => $row['drug_licence_21b_valid_upto'] ?? null,
            'foodLicenceNo' => $row['food_licence_no'] ?? null,
            'foodLicenceValidUpto' => $row['food_licence_valid_upto'] ?? null,
            'fssaiLicenceNo' => $row['fssai_licence_no'] ?? null,
            'fssaiLicenceValidUpto' => $row['fssai_licence_valid_upto'] ?? null,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function term(array $row): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'kind' => self::termKindOut((string) $row['kind']),
            'parentId' => Presenter::id($row['parent_id'] ?? null),
            'name' => $row['name'],
            'description' => $row['description'] ?? null,
            'status' => $row['status'] ?? 'active',
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
            'deletedAt' => Presenter::iso($row['deleted_at']),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<int> $tagIds
     * @param list<int> $badgeIds
     */
    /** Product Type / Product Group row, with how many active products use it. */
    public static function productCategory(array $row, int $productCount = 0): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'name' => $row['name'],
            'productCount' => $productCount,
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
            'deletedAt' => Presenter::iso($row['deleted_at']),
        ];
    }

    /**
     * Item of an extra category table: the Product Type shape (name is the
     * first column's value) plus every column's value.
     *
     * @param array<int, string> $values column id => value, active columns only
     */
    public static function productCategoryItem(array $row, int $productCount, array $values): array
    {
        $presented = [];
        foreach ($values as $columnId => $value) {
            $presented[(string) $columnId] = $value;
        }

        return self::productCategory($row, $productCount) + [
            'tableId' => Presenter::id($row['table_id']),
            'values' => (object) $presented,
        ];
    }

    /**
     * Extra category table (Products > Category) with its columns and items.
     *
     * @param list<array<string, mixed>> $columns active column rows, in order
     * @param list<array<string, mixed>> $items presented items
     */
    public static function productCategoryTable(array $row, array $columns = [], array $items = []): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'name' => $row['name'],
            'columns' => array_map(
                static fn (array $column): array => ['id' => Presenter::id($column['id']), 'name' => $column['name']],
                $columns
            ),
            'items' => $items,
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
        ];
    }

    /** @param array<int, int> $customCategories table id => item id */
    public static function product(array $row, array $tagIds = [], array $badgeIds = [], array $customCategories = []): array
    {
        $introduced = isset($row['introduced_from']) && $row['introduced_from'] !== null ? substr((string) $row['introduced_from'], 0, 10) : null;

        return [
            'id' => Presenter::id($row['id']),
            'name' => $row['name'],
            'code' => $row['code'],
            'sku' => $row['code'],
            'categoryId' => Presenter::id($row['category_id']),
            'productTypeId' => Presenter::id($row['product_type_id'] ?? null),
            'productGroupId' => Presenter::id($row['product_group_id'] ?? null),
            'packagingUnit' => $row['packaging_unit'] ?? null,
            'strip' => $row['strip'] ?? null,
            'pack' => $row['pack'] ?? null,
            'mrp' => self::money($row['mrp'] ?? null),
            'ptr' => self::money($row['ptr'] ?? null),
            'pts' => self::money($row['pts'] ?? null),
            'netRate' => self::money($row['net_rate'] ?? null),
            'scheme' => $row['scheme'] ?? null,
            // The month the product is introduced in, its financial year (April to March) and whether it has started.
            'introducedFrom' => $introduced === null ? null : MonthClock::key($introduced),
            'introducedLabel' => $introduced === null ? null : MonthClock::label($introduced),
            'introducedFinancialYear' => $introduced === null ? null : MonthClock::financialYear($introduced),
            'introducedStatus' => $introduced === null ? null : ($introduced > MonthClock::currentMonth() ? 'scheduled' : 'live'),
            'tagIds' => array_map(Presenter::id(...), $tagIds),
            'badgeIds' => array_map(Presenter::id(...), $badgeIds),
            // Extra category tables: { tableId: itemId }.
            'customCategories' => $customCategories === []
                ? new \stdClass()
                : array_combine(array_map('strval', array_keys($customCategories)), array_map('strval', array_values($customCategories))),
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
            'deletedAt' => Presenter::iso($row['deleted_at']),
        ];
    }

    /**
     * Product change history, including scheme changes that were stored on the
     * year sheet before the scheme moved to the product. A scheme change is
     * shown once.
     *
     * @param list<array<string, mixed>> $productChanges
     * @param list<array<string, mixed>> $sheetChanges
     * @return list<array<string, mixed>>
     */
    public static function productHistory(array $productChanges, array $sheetChanges): array
    {
        $items = array_map(self::productChange(...), $productChanges);
        $seen = [];
        foreach ($items as $item) {
            foreach ($item['changes'] as $change) {
                if (($change['field'] ?? null) === 'Scheme') {
                    $seen[self::schemeKey($item['productId'], $change['from'] ?? null, $change['to'] ?? null, $item['at'])] = true;
                }
            }
        }
        foreach ($sheetChanges as $row) {
            if ($row['field'] !== 'Scheme') {
                continue;
            }
            $change = self::sheetChange($row);
            $key = self::schemeKey($change['productId'], $change['from'], $change['to'], $change['at']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $items[] = [
                'id' => 'sheet-scheme-' . $change['id'],
                'productId' => $change['productId'],
                'productName' => $change['productName'],
                'action' => 'updated',
                'changes' => [['field' => 'Scheme', 'from' => $change['from'], 'to' => $change['to']]],
                'at' => $change['at'],
                'by' => $change['by'],
            ];
        }

        return $items;
    }

    private static function schemeKey(string $productId, ?string $from, ?string $to, string $at): string
    {
        return $productId . "\n" . ($from ?? '') . "\n" . ($to ?? '') . "\n" . $at;
    }

    /** @param array<string, mixed> $row */
    public static function productChange(array $row): array
    {
        $changes = $row['changes'];
        if (is_string($changes)) {
            $changes = json_decode($changes, true) ?: [];
        }

        return [
            'id' => Presenter::id($row['id']),
            'productId' => Presenter::id($row['product_id']),
            'productName' => $row['product_name'],
            'action' => $row['action'],
            'changes' => $changes,
            'at' => Presenter::iso($row['changed_at']),
            'by' => $row['changed_by_name'] ?? null,
        ];
    }

    /** @param array<string, mixed> $row */
    public static function sheetChange(array $row): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'year' => $row['year_label'],
            'productId' => Presenter::id($row['product_id']),
            'productName' => $row['product_name'],
            'field' => $row['field'],
            'from' => $row['old_value'],
            'to' => $row['new_value'],
            'at' => Presenter::iso($row['changed_at']),
            'by' => $row['changed_by_name'] ?? null,
        ];
    }


    public static function termKindIn(string $kind): ?string
    {
        return [
            'groupCategory' => 'group_category',
            'category' => 'category',
            'tag' => 'tag',
            'badge' => 'badge',
        ][$kind] ?? null;
    }

    public static function termKindOut(string $kind): string
    {
        return $kind === 'group_category' ? 'groupCategory' : $kind;
    }

    /** @param array<string, mixed> $row */
    private static function named(array $row): array
    {
        return [
            'id' => Presenter::id($row['id']),
            'name' => $row['name'],
            'code' => $row['code'],
            'createdAt' => Presenter::iso($row['created_at']),
            'updatedAt' => Presenter::iso($row['updated_at']),
        ];
    }

    private static function money(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }
}
