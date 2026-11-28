<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/**
 * Product Rate History: the rate for a month, Super Admin only changes,
 * no past months, locked months, replaced rows and open-month lines.
 */
final class ProductRateTest extends FeatureTestCase
{
    public function testEachMonthUsesItsRateAndLockedMonthsNeverChange(): void
    {
        $owner = $this->signedInAs('super_admin', 'rates-owner@example.test');
        $admin = $this->signedInAs('admin', 'rates-admin@example.test');
        $this->setToday([$owner, $admin], '2026-06-10');
        [$capId, $stockistId, $asha] = $this->fixture($admin);

        // Opening rate: written when the product was added, from the current month.
        $history = $this->rates($admin, $capId);
        self::assertCount(1, $history['rates']);
        self::assertTrue($history['rates'][0]['isOpening']);
        self::assertSame('2026-06', $history['current']['effectiveFrom']);
        self::assertSame('80.00', $history['current']['netRate']);
        self::assertFalse($history['canManage']);
        self::assertTrue($this->rates($owner, $capId)['canManage']);
        // Year list is this year and the next two, from the clock, never a fixed range.
        self::assertSame(
            [['value' => '2026', 'label' => '2026'], ['value' => '2027', 'label' => '2027'], ['value' => '2028', 'label' => '2028']],
            $history['rateYearOptions']
        );

        $this->saveLine($admin, $asha, 6, $stockistId, $capId, '4');
        self::assertSame(['80.00', '320.00'], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount']));

        // A rate from September: August still uses the opening rate, September the new one.
        $added = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-09', '130.00', '90.00', 'Price revision Sep'));
        self::assertSame(201, $added['status'], $added['raw']);
        self::assertSame('upcoming', $added['body']['data']['rates'][0]['status']);
        self::assertSame(['MRP', 'Net rate'], $added['body']['data']['rates'][0]['changedFields']);
        self::assertSame('Price revision Sep', $added['body']['data']['rates'][0]['reason']);
        self::assertSame('Super Admin', $added['body']['data']['rates'][0]['changedBy']);
        self::assertSame('Aug 2026', $added['body']['data']['current']['effectiveUntilLabel']);
        self::assertCount(1, $added['body']['data']['upcoming']);

        self::assertSame(['80.00', '120.00', 'Jun 2026'], $this->line($admin, $asha, 8, $capId, ['netRate', 'mrp', 'rateFromLabel']));
        self::assertSame(['90.00', '130.00', 'Sep 2026'], $this->line($admin, $asha, 9, $capId, ['netRate', 'mrp', 'rateFromLabel']));
        $this->saveLine($admin, $asha, 9, $stockistId, $capId, '2');
        self::assertSame(['90.00', '180.00'], $this->line($admin, $asha, 9, $capId, ['netRate', 'bonusAmount']));
        // The June line keeps the rate it was saved with.
        self::assertSame(['80.00', '320.00', false], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount', 'rateDiffers']));
        // The product list shows the rate in force this month.
        self::assertSame('80.00', $this->product($admin, $capId)['netRate']);

        $list = $admin->request('GET', '/api/bonus-calc?financialYear=2026-27')['body']['data'];
        self::assertSame(['Apr–Aug 2026 rate', 'From Sep 2026 rate'], array_column($list['ratePeriods'], 'label'));
        self::assertSame(9, $list['rateChanges'][0]['month']);
        self::assertSame(['MRP', 'Net rate'], $list['rateChanges'][0]['products'][0]['fields']);
        // Entry lock follows the 15th of the NEXT month: on 10 Jun only April is entry-locked (May is open till 15 Jun);
        // the rate lock is separate and already covers April and May.
        self::assertSame([4], $list['lockedMonths']);
        self::assertSame([4, 5], $list['rateLockedMonths']);
        self::assertSame([['month' => 5, 'deadline' => '2026-06-15', 'deadlineLabel' => '15 Jun 2026']], $list['entryOpenMonths']);

        // 5 Oct: April–September have ended, so their rates are locked. Entries are locked for April–August
        // (everyone, Super Admin too); September is still open until 15 Oct.
        $this->setToday([$owner, $admin], '2026-10-05');
        $june = $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/6')['body']['data'];
        self::assertTrue($june['locked']);
        self::assertTrue($june['rateLocked']);
        self::assertArrayNotHasKey('canCorrectQuantities', $june);
        $line = ['stockistId' => $stockistId, 'productId' => $capId, 'openingQty' => '10', 'newPurchaseQty' => '0', 'productSalesQty' => '5'];
        self::assertError($admin->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$line]]), 409, 'month_locked');
        self::assertError($owner->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$line]]), 409, 'month_locked');
        $listNow = $admin->request('GET', '/api/bonus-calc?financialYear=2026-27')['body']['data'];
        self::assertSame([4, 5, 6, 7, 8], $listNow['lockedMonths']);
        self::assertSame([4, 5, 6, 7, 8, 9], $listNow['rateLockedMonths']);
        self::assertSame([9], array_column($listNow['entryOpenMonths'], 'month'));
        self::assertSame('90.00', $this->product($admin, $capId)['netRate']);

        // A past month can never get a new rate.
        $past = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-09', '130.00', '95.00', 'Too late'));
        self::assertError($past, 422, 'validation_failed');
        self::assertArrayHasKey('effectiveFrom', $past['body']['error']['details']['fields']);

        // A line saved in the open month moves to a rate that starts that month; locked months stay.
        $this->saveLine($admin, $asha, 10, $stockistId, $capId, '1');
        self::assertSame(['90.00', '90.00'], $this->line($admin, $asha, 10, $capId, ['netRate', 'bonusAmount']));
        $preview = $owner->request('GET', '/api/products/' . $capId . '/rates/preview?effectiveFrom=2026-10');
        self::assertSame(200, $preview['status'], $preview['raw']);
        self::assertSame(1, $preview['body']['data']['savedLines']);
        self::assertSame(['Oct 2026'], $preview['body']['data']['savedLineMonths']);
        self::assertSame('Sep 2026', $preview['body']['data']['inForce']['effectiveLabel']);
        $october = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-10', '130.00', '95.00', 'October net rate'));
        self::assertSame(201, $october['status'], $october['raw']);
        self::assertSame(['95.00', '95.00'], $this->line($admin, $asha, 10, $capId, ['netRate', 'bonusAmount']));
        self::assertSame(['90.00', '180.00'], $this->line($admin, $asha, 9, $capId, ['netRate', 'bonusAmount']));
        self::assertSame(['80.00', '320.00'], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount']));

        // September has ended but is open for entries until 15 Oct: edits are allowed and keep its own rate.
        $this->saveLine($owner, $asha, 9, $stockistId, $capId, '3');
        self::assertSame(['90.00', '270.00'], $this->line($admin, $asha, 9, $capId, ['netRate', 'bonusAmount']));

        // Same values as the rate in force: nothing to change.
        $same = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-11', '130.00', '95.00', 'No change'));
        self::assertError($same, 422, 'validation_failed');
        self::assertArrayHasKey('values', $same['body']['error']['details']['fields']);

        // A second rate for the same upcoming month replaces the first; both stay in history.
        self::assertSame(201, $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-12', '130.00', '99.00', 'December plan'))['status']);
        $fixed = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-12', '130.00', '98.00', 'December plan corrected'));
        self::assertSame(201, $fixed['status'], $fixed['raw']);
        $statuses = array_column($fixed['body']['data']['rates'], 'status', 'netRate');
        self::assertSame('upcoming', $statuses['98.00']);
        self::assertSame('replaced', $statuses['99.00']);
        self::assertSame('current', $statuses['95.00']);
        self::assertSame('past', $statuses['90.00']);
        self::assertCount(5, $fixed['body']['data']['rates']);
        self::assertSame('98.00', $this->line($admin, $asha, 12, $capId, ['netRate'])[0]);

        // Rows are kept with who and why; nothing was deleted.
        $pdo = Database::connection();
        self::assertSame(5, (int) $pdo->query('SELECT COUNT(*) FROM product_rates WHERE product_id = ' . (int) $capId)->fetchColumn());
        $audit = $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'rate_change'")->fetchColumn();
        self::assertSame(4, (int) $audit);
    }

    public function testOnlySuperAdminChangesRatesWithAReason(): void
    {
        $owner = $this->signedInAs('super_admin', 'rates-owner2@example.test');
        $admin = $this->signedInAs('admin', 'rates-admin2@example.test');
        $sales = $this->signedInAs('sales_user', 'rates-sales@example.test');
        $this->setToday([$owner, $admin, $sales], '2026-11-15');
        $product = $admin->request('POST', '/api/products', ['name' => 'Rate Guard', 'mrp' => '50.00', 'netRate' => '20.00']);
        self::assertSame(201, $product['status'], $product['raw']);
        $id = $product['body']['data']['product']['id'];

        self::assertSame(200, $sales->request('GET', '/api/products/' . $id . '/rates')['status']);
        self::assertError($sales->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-12', '55.00', '22.00', 'Not allowed')), 403, 'forbidden');
        self::assertError($admin->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-12', '55.00', '22.00', 'Not allowed')), 403, 'forbidden');
        self::assertError($admin->request('GET', '/api/products/' . $id . '/rates/preview?effectiveFrom=2026-12'), 403, 'forbidden');

        $noReason = $owner->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-12', '55.00', '22.00', '  '));
        self::assertError($noReason, 422, 'validation_failed');
        self::assertArrayHasKey('reason', $noReason['body']['error']['details']['fields']);
        $badMonth = $owner->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('12-2026', '55.00', '22.00', 'Bad month'));
        self::assertArrayHasKey('effectiveFrom', $badMonth['body']['error']['details']['fields']);
        $lastMonth = $owner->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-10', '55.00', '22.00', 'Last month'));
        self::assertArrayHasKey('effectiveFrom', $lastMonth['body']['error']['details']['fields']);
        $negative = $owner->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-12', '-1', '22.00', 'Negative MRP'));
        self::assertArrayHasKey('mrp', $negative['body']['error']['details']['fields']);

        // Blank values are allowed and stay visibly "not set" (null).
        $blank = $owner->request('POST', '/api/products/' . $id . '/rates', ['effectiveFrom' => '2026-11', 'mrp' => '50.00', 'netRate' => null, 'reason' => 'Net rate withdrawn']);
        self::assertSame(201, $blank['status'], $blank['raw']);
        self::assertNull($blank['body']['data']['current']['netRate']);
        self::assertSame('Nov 2026', $blank['body']['data']['current']['effectiveLabel']);

        // The product edit cannot change rates.
        $edit = $admin->request('PATCH', '/api/products/' . $id, ['name' => 'Rate Guard', 'mrp' => '60.00']);
        self::assertError($edit, 422, 'validation_failed');
        self::assertArrayHasKey('mrp', $edit['body']['error']['details']['fields']);

        $deleted = $admin->request('POST', '/api/products/' . $id . '/delete', []);
        self::assertSame(200, $deleted['status'], $deleted['raw']);
        $afterDelete = $owner->request('POST', '/api/products/' . $id . '/rates', $this->rateBody('2026-12', '55.00', '22.00', 'Deleted product'));
        self::assertError($afterDelete, 422, 'validation_failed');
        self::assertFalse($this->rates($owner, $id)['canManage']);
    }

    public function testRateChangesListIsPaginatedAndUpcomingFirst(): void
    {
        $owner = $this->signedInAs('super_admin', 'rate-changes-owner@example.test');
        $admin = $this->signedInAs('admin', 'rate-changes-admin@example.test');
        $viewer = $this->signedInAs('sales_user', 'rate-changes-view@example.test');
        $this->setToday([$owner, $admin, $viewer], '2026-11-15');

        $september = $admin->request('POST', '/api/products', [
            'name' => 'Yori Cap', 'packagingUnit' => '10 x 10', 'mrp' => '120.00', 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => '80.00',
        ]);
        self::assertSame(201, $september['status'], $september['raw']);
        $sepId = $september['body']['data']['product']['id'];
        $december = $admin->request('POST', '/api/products', [
            'name' => 'ACVIO P TABLET', 'packagingUnit' => '10 x 10', 'mrp' => '48.00', 'ptr' => '38.40', 'pts' => '32.91', 'scheme' => '20+10', 'netRate' => '5.00',
        ]);
        self::assertSame(201, $december['status'], $december['raw']);
        $decId = $december['body']['data']['product']['id'];

        // Opening rates start in November (today). A September rate would be in the past and refused.
        $sep = $owner->request('POST', '/api/products/' . $sepId . '/rates', $this->rateBody('2026-11', '125.00', '82.00', 'November correction for Yori Cap'));
        self::assertSame(201, $sep['status'], $sep['raw']);
        $dec = $owner->request('POST', '/api/products/' . $decId . '/rates', $this->rateBody('2026-12', '52.00', '6.50', 'Company price list revision from December 2026'));
        self::assertSame(201, $dec['status'], $dec['raw']);

        $list = $viewer->request('GET', '/api/product-rates?limit=50&offset=0');
        self::assertSame(200, $list['status'], $list['raw']);
        $data = $list['body']['data'];
        self::assertSame(2, $data['stats']['totalChanges']);
        self::assertSame(1, $data['stats']['upcomingProducts']);
        self::assertSame(1, $data['stats']['effectiveThisMonth']);
        self::assertSame('2026-11', $data['currentMonth']);
        self::assertSame(['2026', '2027', '2028'], array_column($data['rateYearOptions'], 'value'));
        self::assertSame(2, $data['total']);
        // Upcoming December first, then the November (current) change.
        self::assertSame(['ACVIO P TABLET', 'Yori Cap'], array_column($data['items'], 'productName'));
        self::assertSame(['upcoming', 'current'], array_column($data['items'], 'status'));
        self::assertSame('Dec 2026', $data['items'][0]['effectiveLabel']);
        self::assertContains('Net rate', $data['items'][0]['changedFields']);
        self::assertSame('5.00', $data['items'][0]['fields'][4]['from']);
        self::assertSame('6.50', $data['items'][0]['fields'][4]['to']);
        self::assertTrue($data['items'][0]['fields'][4]['changed']);

        $onlyUpcoming = $admin->request('GET', '/api/product-rates?status=upcoming');
        self::assertSame(200, $onlyUpcoming['status'], $onlyUpcoming['raw']);
        self::assertSame(1, $onlyUpcoming['body']['data']['total']);
        self::assertSame('ACVIO P TABLET', $onlyUpcoming['body']['data']['items'][0]['productName']);

        $named = $admin->request('GET', '/api/product-rates?q=Yori');
        self::assertSame(1, $named['body']['data']['total']);
        self::assertSame('Yori Cap', $named['body']['data']['items'][0]['productName']);

        $inDecember = $admin->request('GET', '/api/product-rates?year=2026&month=12');
        self::assertSame(1, $inDecember['body']['data']['total']);
        self::assertSame('2026-12', $inDecember['body']['data']['items'][0]['effectiveFrom']);

        $page = $admin->request('GET', '/api/product-rates?limit=1&offset=0');
        self::assertSame(1, count($page['body']['data']['items']));
        self::assertSame(2, $page['body']['data']['total']);
        self::assertSame(1, $page['body']['data']['limit']);
        self::assertSame('ACVIO P TABLET', $page['body']['data']['items'][0]['productName']);
        $pageTwo = $admin->request('GET', '/api/product-rates?limit=1&offset=1');
        self::assertSame('Yori Cap', $pageTwo['body']['data']['items'][0]['productName']);
    }

    public function testEntriesStayOpenThroughThe15thOfTheNextMonthThenLockForEveryone(): void
    {
        $owner = $this->signedInAs('super_admin', 'qty-owner@example.test');
        $admin = $this->signedInAs('admin', 'qty-admin@example.test');
        $this->setToday([$owner, $admin], '2026-06-10');
        [$capId, $stockistId, $asha] = $this->fixture($admin);
        $this->saveLine($admin, $asha, 6, $stockistId, $capId, '4');
        self::assertSame(['80.00', '320.00'], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount']));

        // 15 Jul (the last day): June has ended, its rates are locked, but entries are still open for everyone.
        $this->setToday([$owner, $admin], '2026-07-15');
        $rate = $owner->request('POST', '/api/products/' . $capId . '/rates', $this->rateBody('2026-07', '130.00', '95.00', 'July list'));
        self::assertSame(201, $rate['status'], $rate['raw']);
        $june = $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/6')['body']['data'];
        self::assertFalse($june['locked']);
        self::assertTrue($june['rateLocked']);
        self::assertSame('2026-07-15', $june['entryDeadline']);
        self::assertSame('15 Jul 2026', $june['entryDeadlineLabel']);
        $line = ['stockistId' => $stockistId, 'productId' => $capId, 'openingQty' => '10', 'newPurchaseQty' => '0', 'productSalesQty' => '5'];
        // The correction reason is gone: sending one is not accepted.
        $withReason = $admin->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$line], 'reason' => 'typo']);
        self::assertError($withReason, 422, 'validation_failed');
        foreach ([$admin, $owner] as $client) {
            $saved = $client->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$line]]);
            self::assertSame(200, $saved['status'], $saved['raw']);
        }
        // The saved June rate stays 80 (rates are month-end locked): bonus is 5 × 80, not the later 95.
        self::assertSame(['80.00', '400.00'], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount']));

        // A stockist added later can still get a June line before the cutoff, at June's own rate.
        $other = $admin->request('POST', '/api/stockists', ['name' => 'Jay Medico', 'code' => 'STK-R2', 'assignedEmployeeId' => $asha]);
        self::assertSame(201, $other['status'], $other['raw']);
        $otherId = $other['body']['data']['stockist']['id'];
        $added = $owner->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', [
            'lines' => [['stockistId' => $otherId, 'productId' => $capId, 'openingQty' => '0', 'newPurchaseQty' => '0', 'productSalesQty' => '2']],
        ]);
        self::assertSame(200, $added['status'], $added['raw']);
        $qtyHistory = $owner->request('GET', '/api/change-history?q=' . rawurlencode('Asha Rao · June 2026-27 · Yori Cap'));
        self::assertSame(200, $qtyHistory['status'], $qtyHistory['raw']);
        self::assertStringContainsString('320.00', $qtyHistory['raw']);
        self::assertStringContainsString('400.00', $qtyHistory['raw']);

        // 16 Jul: June is locked for every role, Super Admin included. Nothing changes.
        $this->setToday([$owner, $admin], '2026-07-16');
        $locked = $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/6')['body']['data'];
        self::assertTrue($locked['locked']);
        self::assertArrayNotHasKey('canCorrectQuantities', $locked);
        $edit = ['stockistId' => $stockistId, 'productId' => $capId, 'openingQty' => '10', 'newPurchaseQty' => '0', 'productSalesQty' => '9'];
        foreach ([$admin, $owner] as $client) {
            self::assertError($client->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$edit]]), 409, 'month_locked');
            self::assertError($client->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/6', ['lines' => [$edit], 'reason' => 'Fixing a typo']), 409, 'month_locked');
        }
        self::assertSame(['80.00', '400.00'], $this->line($admin, $asha, 6, $capId, ['netRate', 'bonusAmount']));
        $list = $owner->request('GET', '/api/bonus-calc?financialYear=2026-27')['body']['data'];
        self::assertSame([4, 5, 6], $list['lockedMonths']);
        self::assertSame(15, $list['entryCutoffDay']);

        // Reassignment moves the saved lines as they are, whatever the locks say; rates do not change.
        $bina = $admin->request('POST', '/api/sales-employees', ['firstName' => 'Bina', 'lastName' => 'Shah', 'employeeCode' => 'EMP-R2']);
        self::assertSame(201, $bina['status'], $bina['raw']);
        $binaId = (int) $bina['body']['data']['employee']['id'];
        $rowId = null;
        foreach ($list['rows'] ?? [] as $row) {
            if ((string) ($row['employeeId'] ?? '') === (string) $asha) {
                $rowId = $row['id'];
                break;
            }
        }
        self::assertNotNull($rowId, json_encode($list));
        $moved = $admin->request('PATCH', '/api/bonus-calc/rows/' . $rowId, ['employeeId' => $binaId]);
        self::assertSame(200, $moved['status'], $moved['raw']);
        self::assertSame(['80.00', '400.00'], $this->line($admin, $binaId, 6, $capId, ['netRate', 'bonusAmount']));
    }

    public function testMarchEntriesCloseOnTheFifteenthOfAprilAcrossTheFinancialYear(): void
    {
        $owner = $this->signedInAs('super_admin', 'qty-owner2@example.test');
        $admin = $this->signedInAs('admin', 'qty-admin2@example.test');
        $this->setToday([$owner, $admin], '2026-06-10');
        [$capId, $stockistId, $asha] = $this->fixture($admin);
        $line = ['stockistId' => $stockistId, 'productId' => $capId, 'openingQty' => '1', 'newPurchaseQty' => '0', 'productSalesQty' => '1'];

        $this->setToday([$owner, $admin], '2027-04-15');
        $open = $admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/3')['body']['data'];
        self::assertFalse($open['locked']);
        self::assertSame('2027-04-15', $open['entryDeadline']);
        self::assertSame(200, $admin->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/3', ['lines' => [$line]])['status']);

        $this->setToday([$owner, $admin], '2027-04-16');
        self::assertTrue($admin->request('GET', '/api/bonus-calc/2026-27/' . $asha . '/3')['body']['data']['locked']);
        self::assertError($owner->request('PUT', '/api/bonus-calc/2026-27/' . $asha . '/3', ['lines' => [$line]]), 409, 'month_locked');
    }

    /** @param list<ApiClient> $clients */
    private function setToday(array $clients, string $date): void
    {
        foreach ($clients as $client) {
            $client->today = $date;
        }
    }

    /** @return array{0: string, 1: string, 2: int} product id, stockist id, employee id */
    private function fixture(ApiClient $admin): array
    {
        $cap = $admin->request('POST', '/api/products', [
            'name' => 'Yori Cap', 'packagingUnit' => '10 x 10', 'mrp' => '120.00', 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => '80.00',
        ]);
        self::assertSame(201, $cap['status'], $cap['raw']);
        $employee = $admin->request('POST', '/api/sales-employees', ['firstName' => 'Asha', 'lastName' => 'Rao', 'employeeCode' => 'EMP-R1']);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $asha = (int) $employee['body']['data']['employee']['id'];
        $stockist = $admin->request('POST', '/api/stockists', ['name' => 'Ambica Medical', 'code' => 'STK-R1', 'assignedEmployeeId' => $asha]);
        self::assertSame(201, $stockist['status'], $stockist['raw']);
        $row = $admin->request('POST', '/api/bonus-calc/rows', ['financialYear' => '2026-27', 'employeeIds' => [$asha]]);
        self::assertSame(201, $row['status'], $row['raw']);

        return [$cap['body']['data']['product']['id'], $stockist['body']['data']['stockist']['id'], $asha];
    }

    /** @return array<string, mixed> */
    private function rateBody(string $month, string $mrp, string $netRate, string $reason): array
    {
        return ['effectiveFrom' => $month, 'mrp' => $mrp, 'ptr' => '96.00', 'pts' => '86.00', 'scheme' => '10+1', 'netRate' => $netRate, 'reason' => $reason];
    }

    /** @return array<string, mixed> */
    private function rates(ApiClient $client, string $productId): array
    {
        $response = $client->request('GET', '/api/products/' . $productId . '/rates');
        self::assertSame(200, $response['status'], $response['raw']);

        return $response['body']['data'];
    }

    /** @return array<string, mixed> */
    private function product(ApiClient $client, string $productId): array
    {
        foreach ($client->request('GET', '/api/products')['body']['data']['products'] as $product) {
            if ($product['id'] === $productId) {
                return $product;
            }
        }
        self::fail('Product not found');
    }

    private function saveLine(ApiClient $client, int $employee, int $month, string $stockistId, string $productId, string $sales): void
    {
        $saved = $client->request('PUT', '/api/bonus-calc/2026-27/' . $employee . '/' . $month, [
            'lines' => [['stockistId' => $stockistId, 'productId' => $productId, 'openingQty' => '10', 'newPurchaseQty' => '0', 'productSalesQty' => $sales]],
        ]);
        self::assertSame(200, $saved['status'], $saved['raw']);
    }

    /** @param list<string> $fields @return list<mixed> */
    private function line(ApiClient $client, int $employee, int $month, string $productId, array $fields): array
    {
        $sheet = $client->request('GET', '/api/bonus-calc/2026-27/' . $employee . '/' . $month);
        self::assertSame(200, $sheet['status'], $sheet['raw']);
        foreach ($sheet['body']['data']['stockists'][0]['lines'] as $line) {
            if ($line['productId'] === $productId) {
                return array_map(static fn (string $field): mixed => $line[$field], $fields);
            }
        }
        self::fail('Line not found');
    }
}
