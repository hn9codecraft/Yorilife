<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/**
 * "Introduced in": a new product is a new product. It exists from the month it
 * is introduced in, counts in that month's financial year (April to March),
 * is offered in Bonus Calc only from that month, and its opening rate starts there.
 */
final class ProductIntroducedTest extends FeatureTestCase
{
    public function testNewProductIsIntroducedInTheCurrentMonthAndItsOpeningRateStartsThere(): void
    {
        $admin = $this->signedInAs('admin', 'intro-admin@example.test');
        $admin->today = '2026-11-14';

        $created = $this->createProduct($admin, 'Alpha Tab');
        self::assertSame('2026-11', $created['introducedFrom']);
        self::assertSame('Nov 2026', $created['introducedLabel']);
        self::assertSame('2026-27', $created['introducedFinancialYear']);
        self::assertSame('live', $created['introducedStatus']);

        $rates = $admin->request('GET', '/api/products/' . $created['id'] . '/rates')['body']['data'];
        self::assertSame('2026-11', $rates['rates'][0]['effectiveFrom']);
        self::assertTrue($rates['rates'][0]['isOpening']);
        self::assertSame('2026-11', $rates['product']['introducedFrom']);

        // The same product is in the shared state, with the month "today" falls in.
        $state = $admin->request('GET', '/api/erp')['body']['data'];
        self::assertSame('2026-11', $state['meta']['currentMonth']);
        self::assertSame('2026-27', $state['meta']['currentFinancialYear']);
        self::assertSame('2026-27', $this->find($state['products'], $created['id'])['introducedFinancialYear']);

        // The history says when it was introduced.
        $history = $admin->request('GET', '/api/products')['body']['data']['productHistory'];
        $fields = [];
        foreach ($history as $entry) {
            foreach ($entry['changes'] as $change) {
                $fields[] = $change['field'] . '=' . ($change['to'] ?? '');
            }
        }
        self::assertContains('Introduced in=Nov 2026', $fields);
    }

    public function testProductsFallInTheirOwnFinancialYearAcrossYears(): void
    {
        $admin = $this->signedInAs('admin', 'intro-years@example.test');
        $admin->today = '2026-02-10';
        $feb = $this->createProduct($admin, 'February Tab');
        self::assertSame('2026-02', $feb['introducedFrom']);
        // February belongs to the financial year that began the April before.
        self::assertSame('2025-26', $feb['introducedFinancialYear']);

        $admin->today = '2026-04-01';
        self::assertSame('2026-27', $this->createProduct($admin, 'April Tab')['introducedFinancialYear']);

        // A product added for a later year is scheduled and counts in that year.
        $admin->today = '2026-11-14';
        $next = $this->createProduct($admin, 'Next Year Tab', ['introducedFrom' => '2027-04']);
        self::assertSame('2027-28', $next['introducedFinancialYear']);
        self::assertSame('scheduled', $next['introducedStatus']);
        self::assertSame('2027-04', $admin->request('GET', '/api/products/' . $next['id'] . '/rates')['body']['data']['rates'][0]['effectiveFrom']);
        $jan = $this->createProduct($admin, 'January Tab', ['introducedFrom' => '2027-01']);
        self::assertSame('2026-27', $jan['introducedFinancialYear']);

        // Dashboard: Total Product counts what exists by the end of the period; the hint counts the new ones.
        $kpis = fn (string $query): array => $admin->request('GET', '/api/dashboard?' . $query)['body']['data']['sections']['sales']['kpis'];
        self::assertSame(['totalProducts' => 1, 'newProducts' => 1], $this->counts($kpis('financialYear=2025-26')));
        self::assertSame(['totalProducts' => 3, 'newProducts' => 2], $this->counts($kpis('financialYear=2026-27')));
        self::assertSame(['totalProducts' => 4, 'newProducts' => 1], $this->counts($kpis('financialYear=2027-28')));
        // One month: the products introduced up to that month, and those introduced in it.
        self::assertSame(['totalProducts' => 2, 'newProducts' => 0], $this->counts($kpis('financialYear=2026-27&month=8')));
        self::assertSame(['totalProducts' => 3, 'newProducts' => 1], $this->counts($kpis('financialYear=2026-27&month=1')));
        self::assertSame(['totalProducts' => 1, 'newProducts' => 1], $this->counts($kpis('financialYear=2025-26&month=2')));
    }

    public function testIntroducedMonthIsChecked(): void
    {
        $admin = $this->signedInAs('admin', 'intro-rules@example.test');
        $admin->today = '2026-11-14';

        $past = $admin->request('POST', '/api/products', ['name' => 'Back Tab', 'introducedFrom' => '2026-10']);
        self::assertError($past, 422, 'validation_failed');
        self::assertSame('Oct 2026 is complete. Choose Nov 2026 or a later month.', $past['body']['error']['details']['fields']['introducedFrom']);
        self::assertArrayHasKey('introducedFrom', $admin->request('POST', '/api/products', ['name' => 'Bad Tab', 'introducedFrom' => 'soon'])['body']['error']['details']['fields']);
        self::assertArrayHasKey('introducedFrom', $admin->request('POST', '/api/products', ['name' => 'Far Tab', 'introducedFrom' => '2029-01'])['body']['error']['details']['fields']);
        // Blank means this month.
        self::assertSame('2026-11', $this->createProduct($admin, 'Blank Tab', ['introducedFrom' => ''])['introducedFrom']);
    }

    public function testScheduledProductCanMoveButAStartedOneIsFixed(): void
    {
        $owner = $this->signedInAs('super_admin', 'intro-move-owner@example.test');
        $admin = $this->signedInAs('admin', 'intro-move@example.test');
        $owner->today = $admin->today = '2026-11-14';
        $live = $this->createProduct($admin, 'Live Tab');
        $later = $this->createProduct($admin, 'Later Tab', ['introducedFrom' => '2027-02']);

        // A started product keeps its month.
        $fixed = $admin->request('PATCH', '/api/products/' . $live['id'], ['name' => 'Live Tab', 'introducedFrom' => '2026-12']);
        self::assertError($fixed, 422, 'validation_failed');
        self::assertSame('Introduced in is fixed once Nov 2026 has started.', $fixed['body']['error']['details']['fields']['introducedFrom']);
        // Sending the same month is fine.
        self::assertSame(200, $admin->request('PATCH', '/api/products/' . $live['id'], ['name' => 'Live Tab', 'introducedFrom' => '2026-11'])['status']);

        // A scheduled product can move; its opening rate moves with it and the change is logged.
        $moved = $admin->request('PATCH', '/api/products/' . $later['id'], ['name' => 'Later Tab', 'introducedFrom' => '2027-05']);
        self::assertSame(200, $moved['status'], $moved['raw']);
        self::assertSame('2027-05', $moved['body']['data']['product']['introducedFrom']);
        self::assertSame('2027-28', $moved['body']['data']['product']['introducedFinancialYear']);
        $rates = $admin->request('GET', '/api/products/' . $later['id'] . '/rates')['body']['data']['rates'];
        self::assertCount(1, $rates);
        self::assertSame('2027-05', $rates[0]['effectiveFrom']);
        $pdo = Database::connection();
        $stored = $pdo->query('SELECT effective_from FROM product_rates WHERE product_id = ' . (int) $later['id'])->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['2027-05-01'], $stored);

        // It cannot move before the current month, and not past a rate change already planned.
        self::assertError($admin->request('PATCH', '/api/products/' . $later['id'], ['name' => 'Later Tab', 'introducedFrom' => '2026-09']), 422, 'validation_failed');
        $planned = $owner->request('POST', '/api/products/' . $later['id'] . '/rates', [
            'effectiveFrom' => '2027-07', 'mrp' => '130.00', 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => '85.00', 'reason' => 'Mid-year revision',
        ]);
        self::assertSame(201, $planned['status'], $planned['raw']);
        $past = $admin->request('PATCH', '/api/products/' . $later['id'], ['name' => 'Later Tab', 'introducedFrom' => '2027-08']);
        self::assertError($past, 422, 'validation_failed');
        self::assertSame('A new rate already starts from Jul 2027. Choose that month or earlier.', $past['body']['error']['details']['fields']['introducedFrom']);
        self::assertSame(200, $admin->request('PATCH', '/api/products/' . $later['id'], ['name' => 'Later Tab', 'introducedFrom' => '2027-06'])['status']);
    }

    public function testRateCannotStartBeforeTheProductIsIntroduced(): void
    {
        $owner = $this->signedInAs('super_admin', 'intro-rate-owner@example.test');
        $admin = $this->signedInAs('admin', 'intro-rate@example.test');
        $owner->today = $admin->today = '2026-11-14';
        $later = $this->createProduct($admin, 'Rate Later Tab', ['introducedFrom' => '2027-02']);
        $body = ['mrp' => '130.00', 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => '85.00', 'reason' => 'Too early'];

        $early = $owner->request('POST', '/api/products/' . $later['id'] . '/rates', ['effectiveFrom' => '2026-12'] + $body);
        self::assertError($early, 422, 'validation_failed');
        self::assertSame('This product is introduced in Feb 2027. Choose Feb 2027 or a later month.', $early['body']['error']['details']['fields']['effectiveFrom']);
        self::assertSame(201, $owner->request('POST', '/api/products/' . $later['id'] . '/rates', ['effectiveFrom' => '2027-03', 'reason' => 'On time'] + $body)['status']);
    }

    public function testBonusCalcOffersAProductOnlyFromItsIntroductionMonth(): void
    {
        $admin = $this->signedInAs('admin', 'intro-bonus@example.test');
        $admin->today = '2026-11-14';
        $old = $this->createProduct($admin, 'Old Tab');
        $new = $this->createProduct($admin, 'Winter Tab', ['introducedFrom' => '2027-01']);
        $employee = $admin->request('POST', '/api/sales-employees', ['firstName' => 'Asha', 'lastName' => 'Rao', 'employeeCode' => 'EMP-I1']);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $asha = (int) $employee['body']['data']['employee']['id'];
        $stockist = $admin->request('POST', '/api/stockists', ['name' => 'Ambica Medical', 'code' => 'STK-I1', 'assignedEmployeeId' => $asha]);
        self::assertSame(201, $stockist['status'], $stockist['raw']);
        $stockistId = $stockist['body']['data']['stockist']['id'];
        self::assertSame(201, $admin->request('POST', '/api/bonus-calc/rows', ['financialYear' => '2026-27', 'employeeIds' => [$asha]])['status']);

        $names = function (int $month) use ($admin, $asha): array {
            $sheet = $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/' . $month)['body']['data'];

            return array_column($sheet['stockists'][0]['lines'], 'productName');
        };
        $sheet = fn (int $month): array => $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/' . $month)['body']['data'];

        // December: the product is not offered yet. January onward it is.
        self::assertSame(['Old Tab'], $names(12));
        self::assertSame(1, $sheet(12)['productsLater']);
        self::assertEqualsCanonicalizing(['Old Tab', 'Winter Tab'], $names(1));
        self::assertEqualsCanonicalizing(['Old Tab', 'Winter Tab'], $names(3));
        self::assertSame(0, $sheet(1)['productsLater']);

        // A line for it before its month is refused; from its month it saves.
        $line = ['stockistId' => $stockistId, 'productId' => $new['id'], 'openingQty' => '10', 'newPurchaseQty' => '0', 'productSalesQty' => '4'];
        $early = $admin->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/12', ['lines' => [$line]]);
        self::assertError($early, 422, 'validation_failed');
        self::assertSame('Winter Tab is introduced in Jan 2027, so it cannot be used in Dec 2026.', $early['body']['error']['details']['fields']['line-0-productId'] ?? $this->firstField($early));
        self::assertSame(200, $admin->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/1', ['lines' => [$line]])['status']);

        // Moving the product later than saved figures is refused.
        $move = $admin->request('PATCH', '/api/products/' . $new['id'], ['name' => 'Winter Tab', 'introducedFrom' => '2027-02']);
        self::assertError($move, 422, 'validation_failed');
        self::assertSame('Bonus Calc already has figures for this product from Jan 2027. Choose that month or earlier.', $move['body']['error']['details']['fields']['introducedFrom']);
        self::assertSame(200, $admin->request('PATCH', '/api/products/' . $new['id'], ['name' => 'Winter Tab', 'introducedFrom' => '2026-12'])['status']);
        self::assertContains('Winter Tab', $names(12));
        self::assertSame(['Old Tab'], array_values(array_diff($names(11), ['Winter Tab'])));
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private function createProduct(ApiClient $client, string $name, array $extra = []): array
    {
        $response = $client->request('POST', '/api/products', [
            'name' => $name, 'mrp' => '120.00', 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => '80.00',
        ] + $extra);
        self::assertSame(201, $response['status'], $response['raw']);

        return $response['body']['data']['product'];
    }

    /** @param list<array<string, mixed>> $products @return array<string, mixed> */
    private function find(array $products, string $id): array
    {
        foreach ($products as $product) {
            if ($product['id'] === $id) {
                return $product;
            }
        }
        self::fail('Product not found');
    }

    /** @param array<string, mixed> $kpis @return array{totalProducts: int, newProducts: int} */
    private function counts(array $kpis): array
    {
        return ['totalProducts' => $kpis['totalProducts'], 'newProducts' => $kpis['newProducts']];
    }

    /** @param array<string, mixed> $response */
    private function firstField(array $response): string
    {
        return (string) array_values($response['body']['error']['details']['fields'])[0];
    }
}
