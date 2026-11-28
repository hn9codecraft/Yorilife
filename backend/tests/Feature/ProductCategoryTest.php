<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/** Products > Category (Product Type, Product Group) and the Product List fields. */
final class ProductCategoryTest extends FeatureTestCase
{
    public function testProductTypeAndGroupCrudWithCaseInsensitiveUniqueNames(): void
    {
        $admin = $this->signedInAs('admin', 'admin-product-category@example.test');

        $type = $admin->request('POST', '/api/product-types', ['name' => '  Tablet ']);
        self::assertSame(201, $type['status'], $type['raw']);
        self::assertSame('Tablet', $type['body']['data']['productType']['name']);
        self::assertSame(0, $type['body']['data']['productType']['productCount']);
        $typeId = $type['body']['data']['productType']['id'];

        $duplicate = $admin->request('POST', '/api/product-types', ['name' => 'tablet']);
        self::assertError($duplicate, 422, 'validation_failed');
        self::assertArrayHasKey('name', $duplicate['body']['error']['details']['fields']);
        self::assertError($admin->request('POST', '/api/product-types', ['name' => '']), 422, 'validation_failed');
        self::assertError($admin->request('POST', '/api/product-types', ['name' => 'Syrup', 'code' => 'X']), 422, 'validation_failed');

        $renamed = $admin->request('PATCH', '/api/product-types/' . $typeId, ['name' => 'Tablets']);
        self::assertSame(200, $renamed['status'], $renamed['raw']);
        self::assertSame('Tablets', $renamed['body']['data']['productType']['name']);

        foreach (['Focus Product', 'Best Selling'] as $name) {
            self::assertSame(201, $admin->request('POST', '/api/product-groups', ['name' => $name])['status']);
        }
        self::assertError($admin->request('POST', '/api/product-groups', ['name' => 'FOCUS PRODUCT']), 422, 'validation_failed');

        $list = $admin->request('GET', '/api/product-categories');
        self::assertSame(200, $list['status'], $list['raw']);
        self::assertSame(['Tablets'], array_column($list['body']['data']['productTypes'], 'name'));
        self::assertSame(['Best Selling', 'Focus Product'], array_column($list['body']['data']['productGroups'], 'name'));

        // The full business state carries both lists for the screens.
        $state = $admin->request('GET', '/api/erp')['body']['data'];
        self::assertCount(1, $state['productTypes']);
        self::assertCount(2, $state['productGroups']);

        // Delete is a soft delete; the name can then be used again.
        $deleted = $admin->request('POST', '/api/product-types/' . $typeId . '/delete', []);
        self::assertSame(200, $deleted['status'], $deleted['raw']);
        self::assertNotNull($deleted['body']['data']['productType']['deletedAt']);
        self::assertSame([], $admin->request('GET', '/api/product-categories')['body']['data']['productTypes']);
        self::assertSame(201, $admin->request('POST', '/api/product-types', ['name' => 'Tablets'])['status']);
        self::assertSame(404, $admin->request('PATCH', '/api/product-types/' . $typeId, ['name' => 'Again'])['status']);
    }

    public function testProductListFieldsValidationAndDeleteBlockedWhileInUse(): void
    {
        $admin = $this->signedInAs('admin', 'admin-product-list@example.test');
        $typeId = $admin->request('POST', '/api/product-types', ['name' => 'Capsule'])['body']['data']['productType']['id'];
        $groupId = $admin->request('POST', '/api/product-groups', ['name' => 'Popular'])['body']['data']['productGroup']['id'];

        // Only the name is required.
        $minimal = $admin->request('POST', '/api/products', ['name' => 'Name Only']);
        self::assertSame(201, $minimal['status'], $minimal['raw']);
        self::assertNull($minimal['body']['data']['product']['sku']);

        $body = [
            'name' => 'Yori Cap', 'sku' => 'YC-10', 'productTypeId' => $typeId, 'packagingUnit' => '10 x 10',
            'productGroupId' => $groupId, 'mrp' => '120.50', 'ptr' => '96.40', 'pts' => '86.75', 'scheme' => '10+1', 'netRate' => '80.00',
        ];
        $created = $admin->request('POST', '/api/products', $body);
        self::assertSame(201, $created['status'], $created['raw']);
        $product = $created['body']['data']['product'];
        self::assertSame(['YC-10', 'YC-10', $typeId, $groupId, '10 x 10', '120.50', '96.40', '86.75', '80.00', '10+1'], [
            $product['sku'], $product['code'], $product['productTypeId'], $product['productGroupId'], $product['packagingUnit'],
            $product['mrp'], $product['ptr'], $product['pts'], $product['netRate'], $product['scheme'],
        ]);

        // SKU is unique (case-insensitive) among active products.
        $dupSku = $admin->request('POST', '/api/products', ['name' => 'Other', 'sku' => 'yc-10']);
        self::assertError($dupSku, 422, 'validation_failed');
        self::assertSame(['sku'], array_keys($dupSku['body']['error']['details']['fields']));

        foreach ([['mrp' => '-1'], ['netRate' => 'abc'], ['pts' => '12345678901.00'], ['productTypeId' => '999999'], ['productGroupId' => 'x'], ['name' => '']] as $bad) {
            $response = $admin->request('POST', '/api/products', array_merge(['name' => 'Bad'], $bad));
            self::assertError($response, 422, 'validation_failed');
            self::assertArrayHasKey(array_key_first($bad), $response['body']['error']['details']['fields'], json_encode($bad));
        }

        // Editing without the new fields keeps them; clearing works with blanks.
        $kept = $admin->request('PATCH', '/api/products/' . $product['id'], ['name' => 'Yori Cap Plus', 'sku' => 'YC-10', 'scheme' => '10+1']);
        self::assertSame(200, $kept['status'], $kept['raw']);
        self::assertSame([$typeId, $groupId, '80.00'], [$kept['body']['data']['product']['productTypeId'], $kept['body']['data']['product']['productGroupId'], $kept['body']['data']['product']['netRate']]);

        // A type or group in use cannot be deleted; the product count is reported.
        $counts = $admin->request('GET', '/api/product-categories')['body']['data'];
        self::assertSame(1, $counts['productTypes'][0]['productCount']);
        $blocked = $admin->request('POST', '/api/product-groups/' . $groupId . '/delete', []);
        self::assertError($blocked, 422, 'validation_failed');
        self::assertStringContainsString('1 product uses', $blocked['body']['error']['details']['fields']['record']);

        // Rates are not cleared from the product edit: they change only from Rate History.
        $rateEdit = $admin->request('PATCH', '/api/products/' . $product['id'], ['name' => 'Yori Cap Plus', 'netRate' => '', 'scheme' => '']);
        self::assertError($rateEdit, 422, 'validation_failed');
        self::assertSame(['netRate', 'scheme'], array_keys($rateEdit['body']['error']['details']['fields']));
        $cleared = $admin->request('PATCH', '/api/products/' . $product['id'], ['name' => 'Yori Cap Plus', 'sku' => '', 'productTypeId' => null, 'productGroupId' => '']);
        self::assertSame(200, $cleared['status'], $cleared['raw']);
        self::assertNull($cleared['body']['data']['product']['productGroupId']);
        self::assertSame('80.00', $cleared['body']['data']['product']['netRate']);
        $owner = $this->signedInAs('super_admin', 'owner-product-list@example.test');
        $withdrawn = $owner->request('POST', '/api/products/' . $product['id'] . '/rates', [
            'effectiveFrom' => substr(ApiClient::TODAY, 0, 7),
            'mrp' => '120.50', 'ptr' => '96.40', 'pts' => '86.75', 'scheme' => '', 'netRate' => null,
            'reason' => 'Net rate and scheme withdrawn',
        ]);
        self::assertSame(201, $withdrawn['status'], $withdrawn['raw']);
        self::assertNull($withdrawn['body']['data']['current']['netRate']);
        self::assertNull($withdrawn['body']['data']['current']['scheme']);
        self::assertSame(200, $admin->request('POST', '/api/product-groups/' . $groupId . '/delete', [])['status']);

        // History records the new fields.
        $history = $admin->request('GET', '/api/products')['body']['data']['productHistory'];
        $fields = [];
        foreach ($history as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $fields[$change['field']] = true;
            }
        }
        foreach (['Product type', 'Product group', 'Packaging unit', 'Net rate'] as $field) {
            self::assertArrayHasKey($field, $fields);
        }
    }

    public function testViewOnlyRolesCannotChangeCategoriesAndExportsAreAudited(): void
    {
        $viewer = $this->signedInAs('sales_user', 'viewer-product-category@example.test');
        self::assertSame(200, $viewer->request('GET', '/api/product-categories')['status']);
        self::assertError($viewer->request('POST', '/api/product-types', ['name' => 'Nope']), 403, 'forbidden');
        self::assertError($viewer->request('POST', '/api/product-groups', ['name' => 'Nope']), 403, 'forbidden');
        self::assertError($viewer->request('POST', '/api/products', ['name' => 'Nope']), 403, 'forbidden');

        foreach (['products_csv', 'product_categories_csv'] as $kind) {
            $export = $viewer->request('POST', '/api/exports', ['kind' => $kind, 'filename' => 'products-2026-11-14.csv', 'rowCount' => 3]);
            self::assertSame(200, $export['status'], $export['raw']);
        }
        self::assertError($viewer->request('POST', '/api/exports', ['kind' => 'other_csv', 'filename' => 'x.csv', 'rowCount' => 1]), 422, 'validation_failed');
    }

    public function testCategoryTablesHaveUserDefinedTextColumns(): void
    {
        $admin = $this->signedInAs('admin', 'admin-category-columns@example.test');

        self::assertError($admin->request('POST', '/api/product-category-tables', ['name' => 'Brand', 'columns' => []]), 422, 'validation_failed');
        self::assertError($admin->request('POST', '/api/product-category-tables', ['name' => 'Brand', 'columns' => [['name' => 'Name'], ['name' => ' name ']]]), 422, 'validation_failed');
        self::assertError($admin->request('POST', '/api/product-category-tables', ['name' => 'product group', 'columns' => [['name' => 'Name']]]), 422, 'validation_failed');

        $created = $admin->request('POST', '/api/product-category-tables', ['name' => 'Brand', 'columns' => [['name' => 'Brand Name'], ['name' => 'Company']]]);
        self::assertSame(201, $created['status'], $created['raw']);
        $table = $created['body']['data']['table'];
        self::assertSame(['Brand Name', 'Company'], array_column($table['columns'], 'name'));
        [$nameCol, $companyCol] = array_column($table['columns'], 'id');
        self::assertError($admin->request('POST', '/api/product-category-tables', ['name' => 'BRAND', 'columns' => [['name' => 'X']]]), 422, 'validation_failed');

        // First column required and unique; other columns optional.
        self::assertError($admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$companyCol => 'Only company']]), 422, 'validation_failed');
        $yori = $admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$nameCol => 'Yori', $companyCol => 'Yorilife Pharma']]);
        self::assertSame(201, $yori['status'], $yori['raw']);
        $yoriItem = $yori['body']['data']['item'];
        self::assertSame('Yori', $yoriItem['name']);
        self::assertSame('Yorilife Pharma', $yoriItem['values'][(string) $companyCol]);
        $calci = $admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$nameCol => 'Calci']]);
        self::assertSame(201, $calci['status'], $calci['raw']);
        $duplicate = $admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$nameCol => 'yori']]);
        self::assertError($duplicate, 422, 'validation_failed');
        self::assertArrayHasKey('values.' . $nameCol, $duplicate['body']['error']['details']['fields']);

        // Editing one column keeps the others.
        $edited = $admin->request('PATCH', '/api/product-category-items/' . $yoriItem['id'], ['values' => [$companyCol => 'Yori Labs']]);
        self::assertSame(200, $edited['status'], $edited['raw']);
        self::assertSame(['Yori', 'Yori Labs'], [$edited['body']['data']['item']['name'], $edited['body']['data']['item']['values'][(string) $companyCol]]);

        // Edit table: add Country, remove Company (hidden with its values).
        $updated = $admin->request('PATCH', '/api/product-category-tables/' . $table['id'], [
            'name' => 'Brands',
            'columns' => [['id' => $nameCol, 'name' => 'Brand Name'], ['name' => 'Country']],
        ]);
        self::assertSame(200, $updated['status'], $updated['raw']);
        self::assertSame(['Brand Name', 'Country'], array_column($updated['body']['data']['table']['columns'], 'name'));
        $items = $updated['body']['data']['table']['items'];
        self::assertSame([['Calci'], ['Yori']], array_map(static fn (array $item): array => array_values((array) $item['values']), $items));

        // A new column cannot become first while items exist; an existing column with gaps cannot either.
        self::assertError($admin->request('PATCH', '/api/product-category-tables/' . $table['id'], [
            'name' => 'Brands', 'columns' => [['name' => 'Code'], ['id' => $nameCol, 'name' => 'Brand Name']],
        ]), 422, 'validation_failed');
        $countryCol = $updated['body']['data']['table']['columns'][1]['id'];
        self::assertError($admin->request('PATCH', '/api/product-category-tables/' . $table['id'], [
            'name' => 'Brands', 'columns' => [['id' => $countryCol, 'name' => 'Country']],
        ]), 422, 'validation_failed');

        // Products pick an item by its first-column label; delete is refused while in use.
        $product = $admin->request('POST', '/api/products', ['name' => 'Yori Cap', 'customCategories' => [$table['id'] => $yoriItem['id']]]);
        self::assertSame(201, $product['status'], $product['raw']);
        self::assertError($admin->request('POST', '/api/product-category-items/' . $yoriItem['id'] . '/delete', []), 422, 'validation_failed');
    }

    public function testCategoryTableDeleteAndActionColumnRule(): void
    {
        $admin = $this->signedInAs('admin', 'admin-category-delete@example.test');

        // "Action" / "Actions" columns are refused: Edit and Delete are automatic.
        foreach (['Action', ' actions '] as $reserved) {
            $refused = $admin->request('POST', '/api/product-category-tables', ['name' => 'Division', 'columns' => [['name' => 'Name'], ['name' => $reserved]]]);
            self::assertError($refused, 422, 'validation_failed');
            self::assertStringContainsString('no Action column is needed', $refused['body']['error']['details']['fields']['columns']);
        }

        $table = $admin->request('POST', '/api/product-category-tables', ['name' => 'Division', 'columns' => [['name' => 'Division Name']]])['body']['data']['table'];
        $colId = $table['columns'][0]['id'];
        $item = $admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$colId => 'North']])['body']['data']['item'];
        $product = $admin->request('POST', '/api/products', ['name' => 'Div Cap', 'customCategories' => [$table['id'] => $item['id']]]);
        self::assertSame(201, $product['status'], $product['raw']);

        // In use: refused with a clear message.
        $inUse = $admin->request('POST', '/api/product-category-tables/' . $table['id'] . '/delete', []);
        self::assertError($inUse, 422, 'validation_failed');
        self::assertStringContainsString('1 product uses items of Division', $inUse['body']['error']['details']['fields']['record']);

        // Free the product, then delete: hidden everywhere, name can be used again.
        $freed = $admin->request('PATCH', '/api/products/' . $product['body']['data']['product']['id'], ['name' => 'Div Cap', 'customCategories' => [$table['id'] => null]]);
        self::assertSame(200, $freed['status'], $freed['raw']);
        $deleted = $admin->request('POST', '/api/product-category-tables/' . $table['id'] . '/delete', []);
        self::assertSame(200, $deleted['status'], $deleted['raw']);
        self::assertSame([], $admin->request('GET', '/api/product-categories')['body']['data']['productCategoryTables']);
        self::assertSame([], $admin->request('GET', '/api/erp')['body']['data']['productCategoryTables']);
        self::assertSame(404, $admin->request('PATCH', '/api/product-category-tables/' . $table['id'], ['name' => 'Again'])['status']);
        self::assertSame(404, $admin->request('POST', "/api/product-category-tables/{$table['id']}/items", ['values' => [$colId => 'South']])['status']);
        self::assertSame(404, $admin->request('PATCH', '/api/product-category-items/' . $item['id'], ['values' => [$colId => 'X']])['status']);
        self::assertError($admin->request('POST', '/api/products', ['name' => 'Ghost', 'customCategories' => [$table['id'] => $item['id']]]), 422, 'validation_failed');
        self::assertSame(201, $admin->request('POST', '/api/product-category-tables', ['name' => 'Division', 'columns' => [['name' => 'Name']]])['status']);

        $viewer = $this->signedInAs('sales_user', 'viewer-category-delete@example.test');
        self::assertError($viewer->request('POST', '/api/product-category-tables/' . $table['id'] . '/delete', []), 403, 'forbidden');
    }
}
