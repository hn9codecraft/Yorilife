<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\AppOtpService;
use App\Services\MonthClock;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

final class AppAdminTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        MonthClock::$fixedToday = null;
        parent::tearDown();
    }

    public function testOverviewAndDetailShowEveryStockistAndProduct(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        $fx = $this->seedFieldGraph();
        $fx['admin']->today = '2026-12-08';
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '12.00',
            'closingStock' => '3.00',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryId = (int) $submit['body']['data']['entry']['id'];

        $overview = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        self::assertSame(200, $overview['status'], $overview['raw']);
        $data = $overview['body']['data'];
        self::assertSame('2026-11-01', $data['month']['monthStart'] ?? null);
        self::assertTrue($data['month']['canApprove'] ?? false);
        $row = $this->rowByEmployee($data['employees'] ?? [], $fx['employeeId']);
        self::assertNotNull($row);
        self::assertSame('submitted', $row['status']);
        self::assertSame(1, $row['counts']['submitted']);
        self::assertGreaterThanOrEqual(2, $row['slotCount']);

        $detail = $fx['admin']->request(
            'GET',
            '/api/app/admin/employees/' . $fx['employeeId'] . '/months/2026-27/11',
        );
        self::assertSame(200, $detail['status'], $detail['raw']);
        $stockists = $detail['body']['data']['stockists'] ?? [];
        self::assertCount(1, $stockists);
        $products = $stockists[0]['products'] ?? [];
        self::assertCount(2, $products);
        $statuses = array_column($products, 'status');
        self::assertContains('submitted', $statuses);
        self::assertContains('missing', $statuses);
        $submitted = $this->productByStatus($products, 'submitted');
        self::assertSame('12.00', $submitted['entry']['secQty'] ?? $submitted['entry']['sec_qty'] ?? null);
        self::assertTrue($submitted['canApprove']);
        self::assertTrue($submitted['canReject']);

        $bulk = $fx['admin']->request('POST', '/api/app/admin/entries/bulk-approve', [
            'ids' => [$entryId],
        ]);
        self::assertSame(200, $bulk['status'], $bulk['raw']);
        self::assertCount(1, $bulk['body']['data']['approved'] ?? []);
    }

    public function testBulkRejectRequiresACommentAndRespectsTheWindow(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '5',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryId = (int) $submit['body']['data']['entry']['id'];

        $fx['admin']->today = '2026-12-03';
        $tooEarly = $fx['admin']->request('POST', '/api/app/admin/entries/bulk-reject', [
            'ids' => [$entryId],
            'comment' => 'Please recount.',
        ]);
        self::assertSame(200, $tooEarly['status'], $tooEarly['raw']);
        self::assertSame([], $tooEarly['body']['data']['rejected'] ?? ['x']);
        self::assertNotSame([], $tooEarly['body']['data']['failed'] ?? []);

        MonthClock::$fixedToday = '2026-12-08';
        $fx['admin']->today = '2026-12-08';
        $missing = $fx['admin']->request('POST', '/api/app/admin/entries/bulk-reject', [
            'ids' => [$entryId],
        ]);
        self::assertSame(422, $missing['status'], $missing['raw']);

        $rejected = $fx['admin']->request('POST', '/api/app/admin/entries/bulk-reject', [
            'ids' => [$entryId],
            'comment' => 'Please recount this stockist.',
        ]);
        self::assertSame(200, $rejected['status'], $rejected['raw']);
    }

    public function testProfileRequestsListShowsOldAndNewValues(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $requested = $fx['client']->request('POST', '/api/mobile/v1/profile/change-requests', [
            'phone' => '9876543210',
        ], $headers, false);
        self::assertSame(200, $requested['status'], $requested['raw']);

        $fx['admin']->today = '2026-12-08';
        $list = $fx['admin']->request('GET', '/api/app/admin/profile-requests?status=pending');
        self::assertSame(200, $list['status'], $list['raw']);
        $requests = $list['body']['data']['requests'] ?? [];
        self::assertNotSame([], $requests);
        $row = $requests[0];
        self::assertSame('pending', $row['status']);
        self::assertSame('9876543210', $row['fields']['phone'] ?? null);
        $change = null;
        foreach ($row['changes'] ?? [] as $item) {
            if (($item['field'] ?? '') === 'phone') {
                $change = $item;
            }
        }
        self::assertNotNull($change);
        self::assertSame('9876543210', $change['to']);
        self::assertArrayHasKey('from', $change);

        $approved = $fx['admin']->request('POST', '/api/app/admin/profile-requests/' . $row['id'] . '/approve', []);
        self::assertSame(200, $approved['status'], $approved['raw']);
        self::assertSame('approved', $approved['body']['data']['request']['status'] ?? null);
    }

    public function testAppSubmittedProfileRequestShowsInTheErpListAndAReplacementKeepsOneRow(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $first = $fx['client']->request('POST', '/api/mobile/v1/profile/change-requests', [
            'firstName' => 'Neha',
            'phone' => '9876500010',
        ], $headers, false);
        self::assertSame(200, $first['status'], $first['raw']);
        $second = $fx['client']->request('POST', '/api/mobile/v1/profile/change-requests', [
            'phone' => '9876500011',
        ], $headers, false);
        self::assertSame(200, $second['status'], $second['raw']);
        $secondId = (int) $second['body']['data']['request']['id'];

        $pending = $fx['admin']->request('GET', '/api/app/admin/profile-requests?status=pending');
        self::assertSame(200, $pending['status'], $pending['raw']);
        $mine = array_values(array_filter(
            $pending['body']['data']['requests'] ?? [],
            static fn (array $row): bool => (int) $row['salesEmployeeId'] === (int) $fx['employeeId'],
        ));
        self::assertCount(1, $mine);
        self::assertSame($secondId, (int) $mine[0]['id']);
        self::assertNotSame('', (string) $mine[0]['employeeName']);
        self::assertNotNull($mine[0]['createdAt']);
        self::assertSame('9876500011', $mine[0]['changes'][0]['to'] ?? null);

        $all = $fx['admin']->request('GET', '/api/app/admin/profile-requests?status=all');
        self::assertSame(200, $all['status'], $all['raw']);
        $statuses = [];
        foreach ($all['body']['data']['requests'] ?? [] as $row) {
            if ((int) $row['salesEmployeeId'] === (int) $fx['employeeId']) {
                $statuses[(int) $row['id']] = [$row['status'], $row['reviewComment']];
            }
        }
        self::assertCount(2, $statuses);
        self::assertSame(['pending', null], $statuses[$secondId]);
        self::assertSame(['rejected', 'Replaced by a newer request from the app.'], $statuses[(int) $first['body']['data']['request']['id']]);

        $rejected = $fx['admin']->request('POST', '/api/app/admin/profile-requests/' . $secondId . '/reject', ['comment' => 'Use office phone.']);
        self::assertSame(200, $rejected['status'], $rejected['raw']);
        self::assertSame('rejected', $rejected['body']['data']['request']['status'] ?? null);
    }

    public function testUsersDirectoryStoresAndRevealsOneTimePasswordForSuperAdminOnly(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        $super = $this->signedInAs('super_admin', 'otp-owner@example.test');
        $super->today = '2026-12-08';
        $created = $super->request('POST', '/api/sales-employees', [
            'firstName' => 'Vijay',
            'lastName' => 'Rao',
            'email' => 'vijay.rao@example.test',
            'employeeCode' => 'BO-OTP',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $created['status'], $created['raw']);
        $employeeId = (int) $created['body']['data']['employee']['id'];
        $otp = $created['body']['data']['employee']['oneTimePassword'] ?? '';
        self::assertNotSame('', $otp);

        $users = $super->request('GET', '/api/app/admin/users');
        self::assertSame(200, $users['status'], $users['raw']);
        $row = $this->userByEmployee($users['body']['data']['users'] ?? [], $employeeId);
        self::assertNotNull($row);
        self::assertSame('mustChangePassword', $row['loginStatus']);
        self::assertTrue($row['hasStoredOneTimePassword']);
        self::assertTrue($row['canRevealOneTimePassword']);

        $admin = $this->signedInAs('admin', 'otp-admin@example.test');
        $admin->today = '2026-12-08';
        $denied = $admin->request('POST', '/api/app/admin/users/' . $employeeId . '/reveal-otp', []);
        self::assertError($denied, 403, 'not_super_admin');

        $revealed = $super->request('POST', '/api/app/admin/users/' . $employeeId . '/reveal-otp', []);
        self::assertSame(200, $revealed['status'], $revealed['raw']);
        self::assertSame($otp, $revealed['body']['data']['oneTimePassword'] ?? null);

        $mobile = new ApiClient();
        $mobile->today = '2026-12-03';
        $login = $mobile->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'vijay.rao@example.test',
            'password' => $otp,
            'deviceName' => 'Vijay Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $headers = ['Authorization' => 'Bearer ' . $login['body']['data']['token']];
        $changed = $mobile->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'Chosen-App-Pass-26',
        ], $headers, false);
        self::assertSame(200, $changed['status'], $changed['raw']);

        $after = $super->request('POST', '/api/app/admin/users/' . $employeeId . '/reveal-otp', []);
        self::assertError($after, 409, 'password_already_set');
        self::assertFalse((new AppOtpService())->hasStored((int) $revealed['body']['data']['userId']));
    }

    public function testImportCsvStoresPasswordsWithoutReturningThem(): void
    {
        $super = $this->signedInAs('super_admin', 'import-owner@example.test');
        $created = $super->request('POST', '/api/sales-employees', [
            'firstName' => 'Import',
            'lastName' => 'Case',
            'email' => 'import.case@example.test',
            'employeeCode' => 'BO-IMP',
            'designation' => 'BO',
        ]);
        $employeeId = (int) $created['body']['data']['employee']['id'];
        $otp = (string) $created['body']['data']['employee']['oneTimePassword'];
        (new AppOtpService())->clear(
            (int) (new \App\Repositories\UserRepository())->findBySalesEmployeeId($employeeId)['id'],
        );

        $path = sys_get_temp_dir() . '/ye25-otp-import.csv';
        file_put_contents($path, "employee_id,email,one_time_password\n{$employeeId},import.case@example.test,{$otp}\n");
        $result = (new AppOtpService())->importCsv($path);
        @unlink($path);
        self::assertSame(1, $result['imported']);
        self::assertSame(0, $result['missing']);

        $super->today = '2026-12-08';
        $revealed = $super->request('POST', '/api/app/admin/users/' . $employeeId . '/reveal-otp', []);
        self::assertSame(200, $revealed['status'], $revealed['raw']);
        self::assertSame($otp, $revealed['body']['data']['oneTimePassword'] ?? null);
    }

    public function testResetRequestsCanBeListedAndCompleted(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-08';
        $asked = $fx['client']->request('POST', '/api/mobile/v1/auth/forgot-password', [
            'email' => 'neha.desai@example.test',
        ], [], false);
        self::assertSame(200, $asked['status'], $asked['raw']);

        $office = $this->signedInAs('admin', 'office-reset@example.test');
        $office->today = '2026-12-08';
        $list = $office->request('GET', '/api/app/admin/reset-requests?status=pending');
        self::assertSame(200, $list['status'], $list['raw']);
        $requests = $list['body']['data']['requests'] ?? [];
        self::assertNotSame([], $requests);
        $id = (int) $requests[0]['id'];
        $done = $office->request('POST', '/api/app/admin/reset-requests/' . $id . '/complete', []);
        self::assertSame(200, $done['status'], $done['raw']);
        self::assertTrue($done['body']['data']['completed'] ?? false);
        self::assertArrayNotHasKey('oneTimePassword', $done['body']['data']);
    }

    /** @param list<array<string, mixed>> $rows */
    private function rowByEmployee(array $rows, int $employeeId): ?array
    {
        foreach ($rows as $row) {
            $id = (int) ($row['employeeId'] ?? $row['employee']['id'] ?? 0);
            if ($id === $employeeId) {
                return $row;
            }
        }

        return null;
    }

    /** @param list<array<string, mixed>> $products */
    private function productByStatus(array $products, string $status): array
    {
        foreach ($products as $product) {
            if (($product['status'] ?? '') === $status) {
                return $product;
            }
        }
        self::fail("No product with status {$status}");
    }

    /** @param list<array<string, mixed>> $rows */
    private function userByEmployee(array $rows, int $employeeId): ?array
    {
        foreach ($rows as $row) {
            if ((int) ($row['salesEmployeeId'] ?? $row['id'] ?? 0) === $employeeId) {
                return $row;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function seedFieldGraph(): array
    {
        $admin = $this->signedInAs('super_admin', 'boss@example.test');
        $admin->today = '2026-12-03';

        $manager = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Kiran',
            'lastName' => 'Patel',
            'email' => 'kiran.patel@example.test',
            'employeeCode' => 'ABM-001',
            'designation' => 'ABM',
        ]);
        self::assertSame(201, $manager['status'], $manager['raw']);
        $managerId = (int) $manager['body']['data']['employee']['id'];

        $employee = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Neha',
            'lastName' => 'Desai',
            'email' => 'neha.desai@example.test',
            'employeeCode' => 'BO-100',
            'designation' => 'BO',
            'managers' => ['ABM' => $managerId],
        ]);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $employeeId = (int) $employee['body']['data']['employee']['id'];
        $otp = $employee['body']['data']['employee']['oneTimePassword'];

        $productA = $this->insertProduct('Yori Tablet', 'YOR-T');
        $productB = $this->insertProduct('Yori Syrup', 'YOR-S');
        $stockistId = $this->insertStockist($employeeId, 'Jay Medico', 'STK-1');

        $mobile = new ApiClient();
        $mobile->today = '2026-12-03';
        $login = $mobile->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'neha.desai@example.test',
            'password' => $otp,
            'deviceName' => 'Neha Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $headers = ['Authorization' => 'Bearer ' . $login['body']['data']['token']];
        $mobile->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'Field-Staff-Pass-26',
        ], $headers, false);

        return [
            'admin' => $admin,
            'client' => $mobile,
            'token' => $login['body']['data']['token'],
            'managerClient' => $admin,
            'employeeId' => $employeeId,
            'managerId' => $managerId,
            'stockistId' => $stockistId,
            'productId' => $productA,
            'productIdB' => $productB,
        ];
    }

    private function insertProduct(string $name, string $code): int
    {
        $pdo = Database::connection();
        $pdo->prepare(
            "INSERT INTO products (name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, created_at, updated_at)
             VALUES (?, ?, '10x10', 100, 80, 70, '1+0', 70, '2026-04-01', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
        )->execute([$name, $code]);

        return (int) $pdo->lastInsertId();
    }

    private function insertStockist(int $employeeId, string $name, string $code): int
    {
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO stockists (name, code, assigned_employee_id, created_at, updated_at) VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
        )->execute([$name, $code, $employeeId]);

        return (int) $pdo->lastInsertId();
    }
}
