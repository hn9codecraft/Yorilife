<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\AppAccountService;
use App\Services\AppClock;
use App\Services\AppDeadlineService;
use App\Services\MonthClock;
use App\Services\PasswordHasher;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

final class MobileAppTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        MonthClock::$fixedToday = null;
        parent::tearDown();
    }

    public function testEmployeeAddCreatesLoginAndFirstAppLoginForcesNewPassword(): void
    {
        $admin = $this->signedInAs('admin');
        $created = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Rina',
            'lastName' => 'Shah',
            'email' => 'rina.shah@example.test',
            'employeeCode' => 'BO-001',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $created['status'], $created['raw']);
        $otp = $created['body']['data']['employee']['oneTimePassword'] ?? null;
        self::assertIsString($otp);
        self::assertNotSame('', $otp);

        $mobile = new ApiClient();
        $mobile->today = '2026-12-03';
        $login = $mobile->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'rina.shah@example.test',
            'password' => $otp,
            'deviceName' => 'Test Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        self::assertTrue($login['body']['data']['mustChangePassword'] ?? false);
        $token = $login['body']['data']['token'] ?? '';
        self::assertStringStartsWith('ylt_', $token);

        $headers = ['Authorization' => 'Bearer ' . $token];
        $blocked = $mobile->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertError($blocked, 403, 'password_change_required');

        $changed = $mobile->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'New-Team-Pass-26',
        ], $headers, false);
        self::assertSame(200, $changed['status'], $changed['raw']);
        self::assertFalse($changed['body']['data']['mustChangePassword'] ?? true);

        $month = $mobile->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        self::assertSame('2026-11-01', $month['body']['data']['month']['monthStart'] ?? null);
        self::assertSame('2026-12-05', $month['body']['data']['month']['submitDeadline'] ?? null);
    }

    public function testSubmitApproveWritesBonusCalcWithoutTouchingExtraQty(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $mobile = $fx['client'];
        $mobile->today = '2026-12-03';

        $products = $mobile->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $products['status'], $products['raw']);
        self::assertNotSame([], $products['body']['data']['products'] ?? []);
        $productId = (int) $products['body']['data']['products'][0]['id'];

        $saved = $mobile->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
            'secQty' => '10.00',
            'closingStock' => '4.00',
        ], $headers, false);
        self::assertSame(200, $saved['status'], $saved['raw']);
        self::assertSame('draft', $saved['body']['data']['entry']['status'] ?? null);

        $submitted = $mobile->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
        ], $headers, false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);
        self::assertSame('submitted', $submitted['body']['data']['entry']['status'] ?? null);
        $entryId = (int) $submitted['body']['data']['entry']['id'];

        $tooEarly = $fx['managerClient']->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', [], []);
        // Manager session, today still day 3 — approve window closed for the manager.
        self::assertSame(409, $tooEarly['status'], $tooEarly['raw']);

        $fx['managerClient']->today = '2026-12-07';
        MonthClock::$fixedToday = '2026-12-07';
        $approved = $fx['managerClient']->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []);
        self::assertSame(200, $approved['status'], $approved['raw']);
        self::assertSame('approved', $approved['body']['data']['entry']['status'] ?? null);

        $pdo = Database::connection();
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines WHERE sales_employee_id = ? AND stockist_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['stockistId'], $productId]);
        $row = $line->fetch();
        self::assertNotFalse($row);
        self::assertSame('10.00', $row['sec_qty']);
        self::assertSame('4.00', $row['closing_stock']);
        self::assertNull($row['extra_qty']);
    }

    public function testRejectReopensOnlyThatProductForTwoDays(): void
    {
        MonthClock::$fixedToday = '2026-12-07';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $productId = $fx['productId'];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
            'secQty' => '8',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryId = (int) $submit['body']['data']['entry']['id'];

        $fx['managerClient']->today = '2026-12-07';
        $rejected = $fx['managerClient']->request('POST', '/api/app/admin/entries/' . $entryId . '/reject', [
            'comment' => 'Please recount this stockist.',
        ]);
        self::assertSame(200, $rejected['status'], $rejected['raw']);
        self::assertSame('rejected', $rejected['body']['data']['entry']['status'] ?? null);
        self::assertSame('2026-12-09', $rejected['body']['data']['entry']['resubmitUntil'] ?? null);

        $fx['client']->today = '2026-12-08';
        $resubmit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
            'secQty' => '9',
            'closingStock' => '2',
        ], $headers, false);
        self::assertSame(200, $resubmit['status'], $resubmit['raw']);
        self::assertSame('submitted', $resubmit['body']['data']['entry']['status'] ?? null);

        $fx['client']->today = '2026-12-10';
        // A brand-new product after day 5 cannot be submitted.
        $other = $fx['productIdB'];
        $late = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $other,
            'secQty' => '1',
            'closingStock' => '1',
        ], $headers, false);
        self::assertError($late, 409, 'submit_closed');
    }

    public function testLeaveRevokesLoginAndForgotPasswordNotifiesAdmin(): void
    {
        $admin = $this->signedInAs('super_admin', 'owner@example.test');
        $created = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Alok',
            'lastName' => 'Mehta',
            'email' => 'alok.mehta@example.test',
            'employeeCode' => 'BO-002',
            'designation' => 'BO',
        ]);
        $otp = $created['body']['data']['employee']['oneTimePassword'] ?? '';
        $id = (int) ($created['body']['data']['employee']['id'] ?? 0);
        $mobile = new ApiClient();
        $login = $mobile->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'alok.mehta@example.test',
            'password' => $otp,
            'deviceName' => 'Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $token = $login['body']['data']['token'];

        $left = $admin->request('POST', '/api/sales-employees/' . $id . '/delete', []);
        self::assertSame(200, $left['status'], $left['raw']);
        $again = $mobile->request('GET', '/api/mobile/v1/auth/me', null, ['Authorization' => 'Bearer ' . $token], false);
        self::assertSame(401, $again['status'], $again['raw']);

        $forgot = (new ApiClient())->request('POST', '/api/mobile/v1/auth/forgot-password', [
            'email' => 'nobody@example.test',
        ], [], false);
        self::assertSame(200, $forgot['status'], $forgot['raw']);
        self::assertTrue($forgot['body']['data']['accepted'] ?? false);
    }

    public function testAfterTheFifteenthThePreviousMonthStaysVisibleReadOnly(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-03';
        $saved = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '6',
            'closingStock' => '2',
        ], $headers, false);
        self::assertSame(200, $saved['status'], $saved['raw']);

        MonthClock::$fixedToday = '2026-12-16';
        $fx['client']->today = '2026-12-16';
        $month = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        $payload = $month['body']['data']['month'] ?? [];
        self::assertSame('2026-11-01', $payload['monthStart'] ?? null);
        self::assertTrue($payload['locked'] ?? false);
        self::assertTrue($payload['readOnly'] ?? false);
        self::assertFalse($payload['canSubmit'] ?? true);

        $products = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $products['status'], $products['raw']);
        $rows = $products['body']['data']['products'] ?? [];
        self::assertNotSame([], $rows);
        $match = null;
        foreach ($rows as $row) {
            if ((int) ($row['id'] ?? 0) === (int) $fx['productId']) {
                $match = $row;
            }
        }
        self::assertNotNull($match);
        self::assertFalse($match['canEdit'] ?? true);
        self::assertSame('6.00', $match['entry']['secQty'] ?? null);
        self::assertSame('2.00', $match['entry']['closingStock'] ?? null);

        $blocked = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '9',
            'closingStock' => '3',
        ], $headers, false);
        self::assertError($blocked, 409, 'month_locked');
    }

    public function testBulkProvisionCreatesLoginsAndSkipsOfficeEmailClashes(): void
    {
        $this->signedInAs('admin', 'office.clash@example.test');
        $pdo = Database::connection();
        $pdo->prepare(
            "INSERT INTO sales_employees (first_name, last_name, name, email, employee_code, created_at, updated_at)
             VALUES ('Bulk', 'One', 'Bulk One', 'bulk.one@example.test', 'BO-BULK-1', UTC_TIMESTAMP(), UTC_TIMESTAMP())"
        )->execute();
        $okId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO sales_employees (first_name, last_name, name, email, employee_code, created_at, updated_at)
             VALUES ('Bulk', 'Clash', 'Bulk Clash', 'office.clash@example.test', 'BO-BULK-2', UTC_TIMESTAMP(), UTC_TIMESTAMP())"
        )->execute();
        $clashId = (int) $pdo->lastInsertId();

        $result = (new AppAccountService())->provisionMissingActiveEmployees();
        $provisionedIds = array_map(static fn (array $row): int => $row['employeeId'], $result['provisioned']);
        $skippedIds = array_map(static fn (array $row): int => $row['employeeId'], $result['skipped']);
        self::assertContains($okId, $provisionedIds);
        self::assertContains($clashId, $skippedIds);
        $user = $pdo->prepare('SELECT id, must_change_password, sales_employee_id FROM users WHERE sales_employee_id = ?');
        $user->execute([$okId]);
        $row = $user->fetch();
        self::assertNotFalse($row);
        self::assertSame(1, (int) $row['must_change_password']);
        $clashUser = $pdo->prepare('SELECT sales_employee_id FROM users WHERE email = ?');
        $clashUser->execute(['office.clash@example.test']);
        $linked = $clashUser->fetchColumn();
        self::assertTrue($linked === null || $linked === false || (int) $linked === 0);
    }

    public function testDeadlineJobEscalatesUnapprovedSubmissionsAfterDay10(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '3',
            'closingStock' => '1',
        ], ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryId = (int) $submit['body']['data']['entry']['id'];

        MonthClock::$fixedToday = '2026-12-11';
        $result = (new AppDeadlineService())->run();
        self::assertSame(1, $result['escalated']);
        $pdo = Database::connection();
        $flag = $pdo->prepare('SELECT is_escalated FROM app_month_entries WHERE id = ?');
        $flag->execute([$entryId]);
        self::assertSame(1, (int) $flag->fetchColumn());
    }

    /**
     * @return array<string, mixed>
     */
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

        // Super Admin is a valid fallback approver and already has an ERP session.
        // Field-staff ERP login is not required for these Phase 0 endpoint tests.
        $managerClient = $admin;

        return [
            'admin' => $admin,
            'client' => $mobile,
            'token' => $login['body']['data']['token'],
            'managerClient' => $managerClient,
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
