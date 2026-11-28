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
        self::assertSame(['2025-26', 3], DashboardService::previousMonth('2026-27', 4));
        self::assertSame(['2026-27', 12], DashboardService::previousMonth('2026-27', 1));
        self::assertSame(['2026-27', 7], DashboardService::previousMonth('2026-27', 8));
        self::assertSame(2027, DashboardService::calendarYear('2026-27', 2));
        self::assertSame(2026, DashboardService::calendarYear('2026-27', 12));
    }

    public function testLiveFiguresIgnoreDeletedRowsAndShowEditsImmediately(): void
    {
        $admin = $this->signedInAs('admin', 'dash-admin@example.test');
        $year = DashboardService::shiftYear(DashboardService::financialYearFor($this->today()), -1);

        $asha = $this->employee($admin, 'Asha', 'Rao', 'EMP-1');
        $bina = $this->employee($admin, 'Bina', 'Shah', 'EMP-2');
        $cap = $this->product($admin, 'Yori Cap', '80.00', '120.00');
        $tab = $this->product($admin, 'Yori Tab', '10.00', '40.00');
        $ambica = $this->stockist($admin, ['name' => 'Ambica Medical', 'code' => 'STK-1', 'assignedEmployeeId' => $asha]);
        $shree = $this->stockist($admin, ['name' => 'Shree Pharma', 'code' => 'STK-2', 'assignedEmployeeId' => $bina]);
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
            ['stockistId' => $ambica, 'productId' => $cap, 'openingQty' => '10', 'newPurchaseQty' => '5', 'productSalesQty' => '4'],
            ['stockistId' => $ambica, 'productId' => $tab, 'openingQty' => '2', 'newPurchaseQty' => '0', 'productSalesQty' => '6'],
        ]);
        $this->saveMonth($admin, $year, $bina, 5, [
            ['stockistId' => $shree, 'productId' => $cap, 'openingQty' => '1', 'newPurchaseQty' => '1', 'productSalesQty' => '1'],
        ]);
        // Stock only, nothing sold: the stockist is not "active" for June.
        $this->saveMonth($admin, $year, $asha, 6, [
            ['stockistId' => $ambica, 'productId' => $cap, 'openingQty' => '3', 'newPurchaseQty' => '0', 'productSalesQty' => '0'],
        ]);

        $data = $this->dashboard($admin, $year);
        $sales = $data['sections']['sales'];
        // Asha: 4 × 80 + 6 × 10 = 380; Bina: 1 × 80 = 80.
        self::assertSame('11.00', $sales['kpis']['salesQty']['current']);
        self::assertSame('460.00', $sales['kpis']['bonus']['current']);
        self::assertSame('22.00', $sales['kpis']['openingPurchase']['current']);
        // Sales value = product sales × MRP on the line: 4 × 120 + 6 × 40 + 1 × 120.
        self::assertSame('840.00', $sales['kpis']['salesValue']['current']);
        self::assertSame('0.00', $sales['kpis']['salesValue']['previous']);
        self::assertSame(['current' => 2, 'previous' => 0], $sales['kpis']['activeStockists']);
        self::assertSame('0.00', $sales['kpis']['salesQty']['previous']);
        self::assertSame('year', $sales['comparison']['basis']);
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

        // Month filter compares with the month before (May vs April).
        $may = $this->dashboard($admin, $year, ['month' => '5']);
        self::assertSame('1.00', $may['sections']['sales']['kpis']['salesQty']['current']);
        self::assertSame('10.00', $may['sections']['sales']['kpis']['salesQty']['previous']);
        self::assertSame('month', $may['sections']['sales']['comparison']['basis']);
        self::assertSame('120.00', $may['sections']['sales']['kpis']['salesValue']['current']);
        self::assertSame('720.00', $may['sections']['sales']['kpis']['salesValue']['previous']);
        self::assertSame(['current' => 1, 'previous' => 1], $may['sections']['sales']['kpis']['activeStockists']);
        $june = $this->dashboard($admin, $year, ['month' => '6']);
        self::assertSame(['current' => 0, 'previous' => 1], $june['sections']['sales']['kpis']['activeStockists']);
        self::assertSame('0.00', $june['sections']['sales']['kpis']['salesValue']['current']);
        // Employee filter.
        $onlyBina = $this->dashboard($admin, $year, ['employeeId' => (string) $bina]);
        self::assertSame('80.00', $onlyBina['sections']['sales']['kpis']['bonus']['current']);
        self::assertSame('120.00', $onlyBina['sections']['sales']['kpis']['salesValue']['current']);
        self::assertSame(1, $onlyBina['sections']['sales']['kpis']['activeStockists']['current']);

        // An edit shows on the very next request (no cache).
        $this->saveMonth($admin, $year, $asha, 4, [
            ['stockistId' => $ambica, 'productId' => $cap, 'openingQty' => '10', 'newPurchaseQty' => '5', 'productSalesQty' => '9'],
            ['stockistId' => $ambica, 'productId' => $tab, 'openingQty' => '2', 'newPurchaseQty' => '0', 'productSalesQty' => '6'],
        ]);
        $edited = $this->dashboard($admin, $year);
        self::assertSame('16.00', $edited['sections']['sales']['kpis']['salesQty']['current']);
        self::assertSame('860.00', $edited['sections']['sales']['kpis']['bonus']['current']);
        self::assertSame('1440.00', $edited['sections']['sales']['kpis']['salesValue']['current']);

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
        self::assertSame('10.00', $afterProduct['sections']['sales']['kpis']['salesQty']['current']);
        self::assertSame('1200.00', $afterProduct['sections']['sales']['kpis']['salesValue']['current']);
        self::assertNotContains('Yori Tab', array_column($afterProduct['sections']['sales']['topProducts'], 'name'));

        // Soft-deleted employee: gone from the count, the sales and the filter list.
        self::assertSame(200, $admin->request('POST', "/api/sales-employees/{$bina}/delete", [])['status']);
        $afterEmployee = $this->dashboard($admin, $year);
        self::assertSame(1, $afterEmployee['sections']['counts']['employees']);
        self::assertSame('9.00', $afterEmployee['sections']['sales']['kpis']['salesQty']['current']);
        self::assertSame('1080.00', $afterEmployee['sections']['sales']['kpis']['salesValue']['current']);
        self::assertSame(1, $afterEmployee['sections']['sales']['kpis']['activeStockists']['current']);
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
        self::assertSame('0.00', $afterRow['sections']['sales']['kpis']['salesQty']['current']);
        self::assertSame('0.00', $afterRow['sections']['sales']['kpis']['salesValue']['current']);
        self::assertSame(0, $afterRow['sections']['sales']['kpis']['activeStockists']['current']);
        self::assertSame([], $afterRow['sections']['sales']['topEmployees']);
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
        self::assertSame('0.00', $data['sections']['sales']['kpis']['salesQty']['current']);

        self::assertError($sales->request('GET', '/api/dashboard?financialYear=2026-2027'), 422, 'validation_failed');
        self::assertError($sales->request('GET', '/api/dashboard?month=13'), 422, 'validation_failed');
        self::assertError($sales->request('GET', '/api/dashboard?employeeId=abc'), 422, 'validation_failed');

        // Admins get the same sections; there is no administration section on the Dashboard.
        $admin = $this->signedInAs('admin', 'dash-admin2@example.test');
        $adminData = $this->dashboard($admin, null);
        self::assertSame(['sales', 'counts', 'alerts'], array_keys($adminData['sections']));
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
        $response = $client->request('POST', '/api/products', ['name' => $name, 'mrp' => $mrp, 'netRate' => $netRate]);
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
