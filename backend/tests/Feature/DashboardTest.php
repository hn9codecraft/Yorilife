<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\DashboardService;
use App\Services\UtcTime;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/**
 * Dashboard: live figures from the module tables, deleted rows left out,
 * edits visible on the very next request, and sections limited by permission.
 */
final class DashboardTest extends FeatureTestCase
{
    public function testFinancialYearHelpers(): void
    {
        $tz = new DateTimeZone(UtcTime::INDIA);
        self::assertSame('2026-27', DashboardService::financialYearFor(new DateTimeImmutable('2026-11-25', $tz)));
        self::assertSame('2025-26', DashboardService::financialYearFor(new DateTimeImmutable('2026-03-31', $tz)));
        self::assertSame('2026-27', DashboardService::financialYearFor(new DateTimeImmutable('2026-04-01', $tz)));
        self::assertSame(2027, DashboardService::calendarYear('2026-27', 2));
        self::assertSame(2026, DashboardService::calendarYear('2026-27', 12));
    }

    public function testLiveFiguresIgnoreDeletedRowsAndShowEditsImmediately(): void
    {
        $admin = $this->signedInAs('admin', 'dash-admin@example.test');
        $year = $this->previousFinancialYear();

        $asha = $this->employee($admin, 'Asha', 'Rao', 'EMP-1');
        $bina = $this->employee($admin, 'Bina', 'Shah', 'EMP-2');
        $cap = $this->product($admin, 'Yori Cap', '80.00', '120.00');
        $tab = $this->product($admin, 'Yori Tab', '10.00', '40.00');
        $states = $admin->request('GET', '/api/locations')['body']['data']['locations'];
        $stateCount = count($states);
        $surat = $admin->request('POST', '/api/location-headquarters', ['locationId' => $states[0]['id'], 'name' => 'Surat', 'code' => '12']);
        self::assertSame(201, $surat['status'], $surat['raw']);
        $suratId = null;
        foreach ($surat['body']['data']['locations'] as $location) {
            foreach ($location['headquarters'] as $office) {
                if ($office['name'] === 'Surat') {
                    $suratId = (int) $office['id'];
                }
            }
        }
        self::assertNotNull($suratId);
        $ambica = $this->stockist($admin, ['name' => 'Ambica Medical', 'code' => 'STK-1', 'assignedEmployeeId' => $asha, 'locationHeadquartersId' => $suratId]);
        $shree = $this->stockist($admin, ['name' => 'Shree Pharma', 'code' => 'STK-2', 'assignedEmployeeId' => $bina, 'locationHeadquartersId' => $suratId]);
        $spare = $this->stockist($admin, [
            'name' => 'Spare Store',
            'code' => 'STK-3',
            'foodLicenceNo' => 'FOOD-1',
            'foodLicenceValidUpto' => $this->today()->modify('+20 days')->format('Y-m-d'),
            'fssaiLicenceNo' => 'FSSAI-1',
            'fssaiLicenceValidUpto' => $this->today()->modify('+75 days')->format('Y-m-d'),
        ]);

        $added = $admin->request('POST', '/api/bonus-calc/rows', ['financialYear' => $year, 'employeeIds' => [$asha, $bina]]);
        self::assertSame(201, $added['status'], $added['raw']);
        $this->saveMonth($admin, $year, $asha, 4, [
            ['stockistId' => $ambica, 'productId' => $cap, 'secQty' => '4', 'closingStock' => '4'],
            ['stockistId' => $ambica, 'productId' => $tab, 'secQty' => '6', 'closingStock' => '6'],
        ]);
        $this->saveMonth($admin, $year, $bina, 5, [
            ['stockistId' => $shree, 'productId' => $cap, 'secQty' => '1', 'closingStock' => '1'],
        ]);
        // Stock only, nothing sold: the stockist is not "active" for June.
        $this->saveMonth($admin, $year, $asha, 6, [
            ['stockistId' => $ambica, 'productId' => $cap, 'secQty' => '0', 'closingStock' => '0'],
        ]);

        $data = $this->dashboard($admin, $year);
        $sales = $data['sections']['sales'];
        // Asha: Sec. Qty 4 + 6; Bina: 1. Scheme 1+0, so Sec. Sales Value = qty × PTS (80 / 10 / 80).
        // Closing Stock Value uses the same quantities.
        self::assertSame('11.00', $sales['kpis']['salesQty']);
        self::assertSame('460.00', $sales['kpis']['bonus']);
        self::assertArrayNotHasKey('openingPurchase', $sales['kpis']);
        self::assertSame('460.00', $sales['kpis']['salesValue']);
        self::assertSame(2, $sales['kpis']['activeStockists']);
        // Card counts: products not deleted, employees on this year's Bonus Calc list who are active, every state.
        self::assertSame(2, $sales['kpis']['totalProducts']);
        self::assertSame(2, $sales['kpis']['activeEmployees']);
        self::assertSame($stateCount, $sales['kpis']['totalStates']);
        // Top headquarters: both stockists sit in Surat, so all 11 units land there.
        self::assertCount(1, $sales['topHeadquarters']);
        self::assertSame('Surat', $sales['topHeadquarters'][0]['name']);
        self::assertSame($states[0]['name'], $sales['topHeadquarters'][0]['stateName']);
        self::assertSame('11.00', $sales['topHeadquarters'][0]['salesQty']);
        self::assertSame('460.00', $sales['topHeadquarters'][0]['bonus']);
        self::assertArrayNotHasKey('comparison', $sales);
        self::assertCount(12, $sales['trend']);
        self::assertSame(4, $sales['trend'][0]['month']);
        self::assertSame('10.00', $sales['trend'][0]['salesQty']);
        self::assertSame('1.00', $sales['trend'][1]['salesQty']);
        self::assertSame('Asha Rao', $sales['topEmployees'][0]['name']);
        self::assertSame('Ambica Medical', $sales['topStockists'][0]['name']);
        self::assertSame('Yori Tab', $sales['topProducts'][0]['name']);
        self::assertArrayNotHasKey('missingEntries', $sales);

        $counts = $data['sections']['counts'];
        self::assertSame(3, $counts['stockists']);
        self::assertSame(2, $counts['employees']);
        self::assertSame(2, $counts['products']);
        $alerts = $data['sections']['alerts'];
        self::assertSame(['licences'], array_keys($alerts));
        self::assertSame(1, $alerts['licences']['within30']);
        self::assertSame(1, $alerts['licences']['within90']);
        self::assertSame(0, $alerts['licences']['expired']);

        // Month filter shows that month only.
        $may = $this->dashboard($admin, $year, ['month' => '5']);
        self::assertSame('1.00', $may['sections']['sales']['kpis']['salesQty']);
        self::assertSame('80.00', $may['sections']['sales']['kpis']['salesValue']);
        self::assertSame(1, $may['sections']['sales']['kpis']['activeStockists']);
        $june = $this->dashboard($admin, $year, ['month' => '6']);
        self::assertSame(0, $june['sections']['sales']['kpis']['activeStockists']);
        self::assertSame('0.00', $june['sections']['sales']['kpis']['salesValue']);
        // Employee filter.
        $onlyBina = $this->dashboard($admin, $year, ['employeeId' => (string) $bina]);
        self::assertSame('80.00', $onlyBina['sections']['sales']['kpis']['bonus']);
        self::assertSame('80.00', $onlyBina['sections']['sales']['kpis']['salesValue']);
        self::assertSame(1, $onlyBina['sections']['sales']['kpis']['activeStockists']);
        self::assertSame(1, $onlyBina['sections']['sales']['kpis']['activeEmployees']);
        self::assertSame('80.00', $onlyBina['sections']['sales']['topHeadquarters'][0]['bonus']);
        // Headquarters filter: a headquarters with no sales leaves the table empty.
        $otherHq = $this->dashboard($admin, $year, ['headquartersId' => (string) ($suratId + 1000)]);
        self::assertSame([], $otherHq['sections']['sales']['topHeadquarters']);

        // An edit shows on the very next request (no cache).
        $this->saveMonth($admin, $year, $asha, 4, [
            ['stockistId' => $ambica, 'productId' => $cap, 'secQty' => '9', 'closingStock' => '9'],
            ['stockistId' => $ambica, 'productId' => $tab, 'secQty' => '6', 'closingStock' => '6'],
        ]);
        $edited = $this->dashboard($admin, $year);
        self::assertSame('16.00', $edited['sections']['sales']['kpis']['salesQty']);
        self::assertSame('860.00', $edited['sections']['sales']['kpis']['bonus']);
        self::assertSame('860.00', $edited['sections']['sales']['kpis']['salesValue']);

        // A licence date changed straight in the database is picked up too.
        Database::connection()->prepare('UPDATE stockists SET food_licence_valid_upto = ? WHERE id = ?')
            ->execute([$this->today()->modify('-3 days')->format('Y-m-d'), $spare]);
        $expired = $this->dashboard($admin, $year)['sections']['alerts']['licences'];
        self::assertSame(1, $expired['expired']);
        self::assertSame(0, $expired['within30']);
        self::assertSame(-3, $expired['items'][0]['days']);

        // Soft-deleted product: gone from the count, the totals and the top 10.
        self::assertSame(200, $admin->request('POST', "/api/products/{$tab}/delete", [])['status']);
        $afterProduct = $this->dashboard($admin, $year);
        self::assertSame(1, $afterProduct['sections']['counts']['products']);
        self::assertSame(1, $afterProduct['sections']['sales']['kpis']['totalProducts']);
        self::assertSame('10.00', $afterProduct['sections']['sales']['kpis']['salesQty']);
        self::assertSame('800.00', $afterProduct['sections']['sales']['kpis']['salesValue']);
        self::assertNotContains('Yori Tab', array_column($afterProduct['sections']['sales']['topProducts'], 'name'));

        // Soft-deleted employee: gone from the count, the sales and the filter list.
        self::assertSame(200, $admin->request('POST', "/api/sales-employees/{$bina}/delete", [])['status']);
        $afterEmployee = $this->dashboard($admin, $year);
        self::assertSame(1, $afterEmployee['sections']['counts']['employees']);
        self::assertSame(1, $afterEmployee['sections']['sales']['kpis']['activeEmployees']);
        self::assertSame('9.00', $afterEmployee['sections']['sales']['kpis']['salesQty']);
        self::assertSame('720.00', $afterEmployee['sections']['sales']['kpis']['salesValue']);
        self::assertSame(1, $afterEmployee['sections']['sales']['kpis']['activeStockists']);
        self::assertNotContains('Bina Shah', array_column($afterEmployee['sections']['sales']['topEmployees'], 'name'));
        self::assertNotContains('Bina Shah', array_column($afterEmployee['options']['employees'], 'name'));

        // Deleted stockist: gone from the count and the alerts.
        self::assertSame(200, $admin->request('POST', "/api/stockists/{$spare}/delete", [])['status']);
        $afterStockist = $this->dashboard($admin, $year);
        self::assertSame(2, $afterStockist['sections']['counts']['stockists']);
        self::assertSame(0, $afterStockist['sections']['alerts']['licences']['total']);
        self::assertSame([], $afterStockist['sections']['alerts']['licences']['items']);

        // Removing the employee from the Bonus Calc year removes their figures as well.
        $rows = $admin->request('GET', '/api/bonus-calc?financialYear=' . $year)['body']['data']['rows'];
        $ashaRow = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['employeeId'] === $asha))[0];
        self::assertSame(200, $admin->request('POST', "/api/bonus-calc/rows/{$ashaRow['id']}/delete", [])['status']);
        $afterRow = $this->dashboard($admin, $year);
        self::assertSame('0.00', $afterRow['sections']['sales']['kpis']['salesQty']);
        self::assertSame('0.00', $afterRow['sections']['sales']['kpis']['salesValue']);
        self::assertSame(0, $afterRow['sections']['sales']['kpis']['activeStockists']);
        self::assertSame([], $afterRow['sections']['sales']['topEmployees']);
        self::assertSame([], $afterRow['sections']['sales']['topHeadquarters']);
        self::assertSame(0, $afterRow['sections']['sales']['kpis']['activeEmployees']);
    }

    public function testSectionsFollowPermissionsAndInputIsValidated(): void
    {
        self::assertError((new ApiClient())->request('GET', '/api/dashboard'), 401, 'unauthenticated');

        $sales = $this->signedInAs('sales_user', 'dash-sales@example.test');
        $data = $this->dashboard($sales, null);
        self::assertArrayHasKey('sales', $data['sections']);
        self::assertArrayHasKey('counts', $data['sections']);
        self::assertArrayHasKey('alerts', $data['sections']);
        self::assertArrayNotHasKey('announcements', $data['sections']);
        self::assertArrayNotHasKey('system', $data['sections']);
        self::assertSame(DashboardService::financialYearFor($this->today()), $data['filters']['financialYear']);
        self::assertSame('0.00', $data['sections']['sales']['kpis']['salesQty']);

        self::assertError($sales->request('GET', '/api/dashboard?financialYear=2026-2027'), 422, 'validation_failed');
        self::assertError($sales->request('GET', '/api/dashboard?month=13'), 422, 'validation_failed');
        self::assertError($sales->request('GET', '/api/dashboard?employeeId=abc'), 422, 'validation_failed');

        // Admins get the same sections; there is no administration section on the Dashboard.
        $admin = $this->signedInAs('admin', 'dash-admin2@example.test');
        $adminData = $this->dashboard($admin, null);
        self::assertSame(['sales', 'counts', 'alerts'], array_keys($adminData['sections']));
    }

    public function testActiveEmployeeFilterUsesStateAndHeadquartersLinks(): void
    {
        $admin = $this->signedInAs('admin', 'dash-place@example.test');
        $year = $this->previousFinancialYear();
        $states = $admin->request('GET', '/api/locations')['body']['data']['locations'];
        self::assertGreaterThan(1, count($states));
        $stateId = (int) $states[0]['id'];
        $otherState = (int) $states[1]['id'];
        $createdHq = $admin->request('POST', '/api/location-headquarters', [
            'locationId' => $stateId,
            'name' => 'Rajkot',
            'code' => 'RK',
        ]);
        self::assertSame(201, $createdHq['status'], $createdHq['raw']);
        $hqId = null;
        foreach ($createdHq['body']['data']['locations'] as $location) {
            foreach ($location['headquarters'] as $office) {
                if ($office['name'] === 'Rajkot') {
                    $hqId = (int) $office['id'];
                }
            }
        }
        self::assertNotNull($hqId);
        $employee = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Lata',
            'lastName' => 'Joshi',
            'employeeCode' => 'EMP-PLACE',
            'locationIds' => [$stateId],
            'locationHeadquartersIds' => [$hqId],
        ]);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $id = (int) $employee['body']['data']['employee']['id'];
        self::assertSame(201, $admin->request('POST', '/api/bonus-calc/rows', [
            'financialYear' => $year,
            'employeeIds' => [$id],
        ])['status']);

        self::assertSame(1, $this->dashboard($admin, $year)['sections']['sales']['kpis']['activeEmployees']);
        self::assertSame(1, $this->dashboard($admin, $year, ['stateId' => (string) $stateId])['sections']['sales']['kpis']['activeEmployees']);
        self::assertSame(1, $this->dashboard($admin, $year, ['headquartersId' => (string) $hqId])['sections']['sales']['kpis']['activeEmployees']);
        self::assertSame(0, $this->dashboard($admin, $year, ['stateId' => (string) $otherState])['sections']['sales']['kpis']['activeEmployees']);
    }

    /** The financial year before the current one, e.g. 2025-26 while it is 2026-27. */
    private function previousFinancialYear(): string
    {
        $start = (int) substr(DashboardService::financialYearFor($this->today()), 0, 4) - 1;

        return sprintf('%04d-%02d', $start, ($start + 1) % 100);
    }

    private function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone(UtcTime::INDIA));
    }

    /** @param array<string, string> $extra @return array<string, mixed> */
    private function dashboard(ApiClient $client, ?string $year, array $extra = []): array
    {
        $query = http_build_query(($year === null ? [] : ['financialYear' => $year]) + $extra);
        $response = $client->request('GET', '/api/dashboard' . ($query === '' ? '' : '?' . $query));
        self::assertSame(200, $response['status'], $response['raw']);
        self::assertSame('no-store', $response['headers']['cache-control'] ?? null);

        return $response['body']['data'];
    }

    private function employee(ApiClient $client, string $first, string $last, string $code): int
    {
        $response = $client->request('POST', '/api/sales-employees', ['firstName' => $first, 'lastName' => $last, 'employeeCode' => $code]);
        self::assertSame(201, $response['status'], $response['raw']);

        return (int) $response['body']['data']['employee']['id'];
    }

    private function product(ApiClient $client, string $name, string $netRate, string $mrp): int
    {
        $response = $client->request('POST', '/api/products', [
            'name' => $name,
            'mrp' => $mrp,
            'netRate' => $netRate,
            'pts' => $netRate,
            'scheme' => '1+0',
        ]);
        self::assertSame(201, $response['status'], $response['raw']);

        return (int) $response['body']['data']['product']['id'];
    }

    /** @param array<string, mixed> $fields */
    private function stockist(ApiClient $client, array $fields): int
    {
        $response = $client->request('POST', '/api/stockists', $fields);
        self::assertSame(201, $response['status'], $response['raw']);

        return (int) $response['body']['data']['stockist']['id'];
    }

    /** @param list<array<string, mixed>> $lines */
    private function saveMonth(ApiClient $client, string $year, int $employeeId, int $month, array $lines): void
    {
        $response = $client->request('PUT', "/api/bonus-calc/{$year}/{$employeeId}/{$month}", ['lines' => $lines]);
        self::assertSame(200, $response['status'], $response['raw']);
    }
}
