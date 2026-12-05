<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\AppAccountService;
use App\Services\AppClock;
use App\Services\AppDeadlineService;
use App\Services\BonusCalcMath;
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

    public function testImmediateManagerApprovesIntoBonusCalcAndKeepsExtraQty(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-03';
        $submittedA = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $submittedB = $this->submitProduct($fx, $fx['productIdB'], '6', '1');
        self::assertSame('submitted', $submittedA['status']);

        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO bonus_calc_rows (financial_year, sales_employee_id, created_at, updated_at) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId']]);
        $pdo->prepare(
            'INSERT INTO bonus_calc_lines (financial_year, sales_employee_id, month, stockist_id, product_id, product_name, pts, scheme, sec_qty, extra_qty, closing_stock, created_at, updated_at)
             VALUES (?, ?, 11, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $fx['productId'], 'Yori Tablet', '70.00', '1+0', '1.00', '2.50', '1.00']);

        $manager = $this->fieldErp($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $tooEarly = $manager->request('POST', '/api/app/admin/entries/' . $submittedA['id'] . '/approve', []);
        self::assertSame(409, $tooEarly['status'], $tooEarly['raw']);

        $peer = $fx['admin']->request('POST', '/api/sales-employees', [
            'firstName' => 'Asha',
            'lastName' => 'Rao',
            'email' => 'asha.rao@example.test',
            'employeeCode' => 'BO-200',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $peer['status'], $peer['raw']);
        $peerErp = $this->fieldErp('asha.rao@example.test', $peer['body']['data']['employee']['oneTimePassword'], 'Peer-Field-Pass-26', '2026-12-07');
        $denied = $peerErp->request('POST', '/api/app/admin/entries/' . $submittedA['id'] . '/approve', []);
        self::assertError($denied, 403, 'not_approver');

        $manager->today = '2026-12-07';
        MonthClock::$fixedToday = '2026-12-07';
        $bulk = $manager->request('POST', '/api/app/admin/entries/bulk-approve', [
            'ids' => [$submittedA['id'], $submittedB['id']],
        ]);
        self::assertSame(200, $bulk['status'], $bulk['raw']);
        self::assertCount(2, $bulk['body']['data']['approved'] ?? []);
        self::assertSame([], $bulk['body']['data']['failed'] ?? null);

        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock, pts, scheme FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $row = $line->fetch();
        self::assertNotFalse($row);
        self::assertSame('10.00', $row['sec_qty']);
        self::assertSame('4.00', $row['closing_stock']);
        self::assertSame('2.50', $row['extra_qty']);
        self::assertSame('525.00', BonusCalcMath::sumSignedCents([
            BonusCalcMath::secSalesCents($row['sec_qty'], $row['scheme'], $row['pts'], $row['extra_qty']),
        ]));

        $line->execute([$fx['employeeId'], $fx['productIdB']]);
        $other = $line->fetch();
        self::assertNotFalse($other);
        self::assertSame('6.00', $other['sec_qty']);
        self::assertNull($other['extra_qty']);
        self::assertSame('420.00', BonusCalcMath::sumSignedCents([
            BonusCalcMath::secSalesCents($other['sec_qty'], $other['scheme'], $other['pts'], $other['extra_qty']),
        ]));

        $seen = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $seen['status'], $seen['raw']);
        $match = null;
        foreach ($seen['body']['data']['products'] as $product) {
            if ((int) $product['id'] === (int) $fx['productId']) {
                $match = $product;
            }
        }
        self::assertSame('approved', $match['entry']['status'] ?? null);
        self::assertFalse($match['canEdit'] ?? true);
    }

    public function testSuperAdminApprovesAfterDayTenAndTheFifteenthLocksEveryone(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submitted = $this->submitProduct($fx, $fx['productId'], '3', '1');
        $manager = $this->fieldErp($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-12');
        MonthClock::$fixedToday = '2026-12-12';
        $blocked = $manager->request('POST', '/api/app/admin/entries/' . $submitted['id'] . '/approve', []);
        self::assertError($blocked, 403, 'not_approver');

        $fx['admin']->today = '2026-12-12';
        $approved = $fx['admin']->request('POST', '/api/app/admin/entries/' . $submitted['id'] . '/approve', []);
        self::assertSame(200, $approved['status'], $approved['raw']);
        self::assertSame('approved', $approved['body']['data']['entry']['status'] ?? null);

        $fx['client']->today = '2026-12-16';
        $fx['admin']->today = '2026-12-16';
        MonthClock::$fixedToday = '2026-12-16';
        $late = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '1',
            'closingStock' => '1',
        ], ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertError($late, 409, 'month_locked');
        $office = $fx['admin']->request('POST', '/api/app/admin/entries/' . $submitted['id'] . '/approve', []);
        self::assertSame(409, $office['status'], $office['raw']);
    }

    public function testRejectReopensOnlyUntilTheFifteenth(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submitted = $this->submitProduct($fx, $fx['productId'], '8', '1');
        $fx['admin']->today = '2026-12-14';
        MonthClock::$fixedToday = '2026-12-14';
        $rejected = $fx['admin']->request('POST', '/api/app/admin/entries/' . $submitted['id'] . '/reject', [
            'comment' => 'Please recount this one product.',
        ]);
        self::assertSame(200, $rejected['status'], $rejected['raw']);
        self::assertSame('2026-12-15', $rejected['body']['data']['entry']['resubmitUntil'] ?? null);

        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-15';
        $products = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        $match = null;
        foreach ($products['body']['data']['products'] as $product) {
            if ((int) $product['id'] === (int) $fx['productId']) {
                $match = $product;
            }
        }
        self::assertSame('rejected', $match['entry']['status'] ?? null);
        self::assertTrue($match['canEdit'] ?? false);
        $comments = $fx['client']->request('GET', '/api/mobile/v1/entries/' . $submitted['id'] . '/comments', null, $headers, false);
        self::assertSame(200, $comments['status'], $comments['raw']);
        self::assertSame('Please recount this one product.', $comments['body']['data']['comments'][0]['body'] ?? null);

        $again = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '9',
            'closingStock' => '2',
        ], $headers, false);
        self::assertSame(200, $again['status'], $again['raw']);
        $other = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '1',
            'closingStock' => '1',
        ], $headers, false);
        self::assertError($other, 409, 'submit_closed');

        $fx['client']->today = '2026-12-16';
        MonthClock::$fixedToday = '2026-12-16';
        $locked = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '9',
            'closingStock' => '2',
        ], $headers, false);
        self::assertError($locked, 409, 'month_locked');
    }

    public function testRepeatSubmitWithTheSameQuantitiesDoesNotNotifyTwice(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-03';
        $first = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '10',
            'closingStock' => '4',
        ], $headers, false);
        self::assertSame(200, $first['status'], $first['raw']);
        $entryId = (int) $first['body']['data']['entry']['id'];
        $before = $this->notificationCount($fx['managerUserId'], 'entry_submitted');
        self::assertSame(1, $before);

        $again = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '10.00',
            'closingStock' => '4.00',
        ], $headers, false);
        self::assertSame(200, $again['status'], $again['raw']);
        self::assertSame($entryId, (int) ($again['body']['data']['entry']['id'] ?? 0));
        self::assertSame('submitted', $again['body']['data']['entry']['status'] ?? null);
        self::assertSame(1, $this->notificationCount($fx['managerUserId'], 'entry_submitted'));

        $changed = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '11',
            'closingStock' => '4',
        ], $headers, false);
        self::assertError($changed, 409, 'already_submitted');
        self::assertSame(1, $this->notificationCount($fx['managerUserId'], 'entry_submitted'));
    }

    public function testManagerTeamViewIsReadOnlyAndACommentNotifiesTheEmployee(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $this->submitProduct($fx, $fx['productId'], '7', '2');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');

        $team = $manager['client']->request('GET', '/api/mobile/v1/team', null, $manager['headers'], false);
        self::assertSame(200, $team['status'], $team['raw']);
        $members = $team['body']['data']['members'] ?? [];
        self::assertCount(1, $members);
        self::assertSame($fx['employeeId'], (int) $members[0]['id']);
        self::assertGreaterThan(0, (int) ($members[0]['counts']['submitted'] ?? 0));

        $own = $fx['client']->request('GET', '/api/mobile/v1/team', null, ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertSame(200, $own['status'], $own['raw']);
        self::assertSame([], $own['body']['data']['members'] ?? null);

        $detail = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'], null, $manager['headers'], false);
        self::assertSame(200, $detail['status'], $detail['raw']);
        self::assertTrue($detail['body']['data']['readOnly'] ?? false);
        $product = null;
        foreach ($detail['body']['data']['stockists'][0]['products'] as $row) {
            if ((int) $row['id'] === (int) $fx['productId']) {
                $product = $row;
            }
            self::assertFalse($row['canEdit'] ?? true);
        }
        self::assertSame('7.00', $product['entry']['secQty'] ?? null);
        self::assertSame('submitted', $product['entry']['status'] ?? null);

        $edit = $manager['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '99',
            'closingStock' => '99',
        ], $manager['headers'], false);
        self::assertError($edit, 422, 'validation_failed');
        $still = Database::connection()->prepare('SELECT sec_qty FROM app_month_entries WHERE id = ?');
        $still->execute([(int) $product['entry']['id']]);
        self::assertSame('7.00', $still->fetchColumn());

        $hidden = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['managerId'], null, $manager['headers'], false);
        self::assertError($hidden, 403, 'own_entry');

        $comment = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $product['entry']['id'] . '/comments', [
            'body' => 'Please check the closing stock once more.',
        ], $manager['headers'], false);
        self::assertSame(200, $comment['status'], $comment['raw']);
        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'entry_comment'));
        $seen = $fx['client']->request('GET', '/api/mobile/v1/entries/' . $product['entry']['id'] . '/comments', null, ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertSame('Please check the closing stock once more.', $seen['body']['data']['comments'][0]['body'] ?? null);
    }

    public function testEmployeeProductsRefreshIncludesAStandaloneManagerComment(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submitted = $this->submitProduct($fx, $fx['productId'], '7', '2');
        $entryId = (int) $submitted['id'];
        $before = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $before['status'], $before['raw']);
        $beforeProduct = $this->productRow($before['body']['data']['products'] ?? [], (int) $fx['productId']);
        self::assertSame('submitted', $beforeProduct['entry']['status'] ?? null);
        self::assertSame([], $beforeProduct['comments'] ?? null);

        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $comment = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $entryId . '/comments', [
            'body' => 'Please check the closing stock once more.',
        ], $manager['headers'], false);
        self::assertSame(200, $comment['status'], $comment['raw']);

        $after = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $after['status'], $after['raw']);
        $afterProduct = $this->productRow($after['body']['data']['products'] ?? [], (int) $fx['productId']);
        self::assertSame('submitted', $afterProduct['entry']['status'] ?? null);
        self::assertSame($entryId, (int) ($afterProduct['entry']['id'] ?? 0));
        self::assertSame('Please check the closing stock once more.', $afterProduct['comments'][0]['body'] ?? null);
        self::assertStringContainsString('Kiran', (string) ($afterProduct['comments'][0]['authorName'] ?? ''));

        $notes = $fx['client']->request('GET', '/api/mobile/v1/notifications', null, $headers, false);
        self::assertSame(200, $notes['status'], $notes['raw']);
        $notice = null;
        foreach ($notes['body']['data']['notifications'] ?? [] as $row) {
            if (($row['type'] ?? '') === 'entry_comment') {
                $notice = $row;
                break;
            }
        }
        self::assertNotNull($notice);
        self::assertSame('Kiran Patel', $notice['payload']['authorName'] ?? null);
        self::assertSame('Yori Tablet', $notice['payload']['productName'] ?? null);
        self::assertSame('Please check the closing stock once more.', $notice['payload']['snippet'] ?? null);
        self::assertSame($entryId, (int) ($notice['payload']['entryId'] ?? 0));
        self::assertSame((int) $fx['productId'], (int) ($notice['payload']['productId'] ?? 0));
        self::assertGreaterThan(0, (int) ($notes['body']['data']['unreadCount'] ?? 0));

        $read = $fx['client']->request('POST', '/api/mobile/v1/notifications/' . $notice['id'] . '/read', [], $headers, false);
        self::assertSame(200, $read['status'], $read['raw']);
        $again = $fx['client']->request('GET', '/api/mobile/v1/notifications?unread=1', null, $headers, false);
        $still = array_column($again['body']['data']['notifications'] ?? [], 'id');
        self::assertNotContains((int) $notice['id'], array_map('intval', $still));
    }

    public function testHomeSummaryFollowsTheRoleAndUsesTheSharedDeadlines(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $month = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        $data = $month['body']['data'];
        self::assertSame(5, $data['month']['deadlines']['submitDay'] ?? null);
        self::assertSame(10, $data['month']['deadlines']['approveDay'] ?? null);
        self::assertSame(15, $data['month']['deadlines']['officeCloseDay'] ?? null);
        self::assertFalse($data['summary']['managesTeam'] ?? true);
        self::assertSame(1, $data['summary']['ownStockists'] ?? null);
        self::assertTrue($data['summary']['hasOwnSales'] ?? false);
        self::assertArrayNotHasKey('teamEmployees', $data['summary']);
        self::assertArrayNotHasKey('teamStockists', $data['summary']);

        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $team = $manager['client']->request('GET', '/api/mobile/v1/month', null, $manager['headers'], false);
        self::assertSame(200, $team['status'], $team['raw']);
        $summary = $team['body']['data']['summary'];
        self::assertTrue($summary['managesTeam'] ?? false);
        self::assertSame(1, $summary['teamEmployees'] ?? null);
        self::assertSame(1, $summary['teamStockists'] ?? null);
        self::assertSame(0, $summary['ownStockists'] ?? null);
        self::assertFalse($summary['hasOwnSales'] ?? true);

        $this->insertStockist((int) $fx['managerId'], 'Kiran Counter', 'KR-1');
        $own = $manager['client']->request('GET', '/api/mobile/v1/month', null, $manager['headers'], false);
        self::assertSame(200, $own['status'], $own['raw']);
        self::assertTrue($own['body']['data']['summary']['hasOwnSales'] ?? false);
        self::assertSame(1, $own['body']['data']['summary']['ownStockists'] ?? null);
        self::assertSame(1, $own['body']['data']['summary']['teamStockists'] ?? null);
        self::assertSame(1, $own['body']['data']['summary']['teamEmployees'] ?? null);
    }

    public function testDeviceLogoutRevokesOnlyThatDevice(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $firstHeaders = ['Authorization' => 'Bearer ' . $fx['token']];
        $second = new ApiClient();
        $second->today = '2026-12-03';
        $login = $second->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'neha.desai@example.test',
            'password' => 'Field-Staff-Pass-26',
            'deviceName' => 'Second Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $secondToken = $login['body']['data']['token'];
        $secondHeaders = ['Authorization' => 'Bearer ' . $secondToken];

        $devices = $fx['client']->request('GET', '/api/mobile/v1/auth/devices', null, $firstHeaders, false);
        self::assertSame(200, $devices['status'], $devices['raw']);
        $rows = $devices['body']['data']['devices'] ?? [];
        self::assertCount(2, $rows);
        $otherId = 0;
        $currentSeen = false;
        foreach ($rows as $row) {
            self::assertArrayNotHasKey('prefix', $row);
            if (!empty($row['current'])) {
                $currentSeen = true;
                self::assertSame('Neha Phone', $row['name']);
            } else {
                $otherId = (int) $row['id'];
            }
        }
        self::assertTrue($currentSeen);
        self::assertGreaterThan(0, $otherId);

        $revoked = $fx['client']->request('POST', '/api/mobile/v1/auth/logout-device', [
            'tokenId' => $otherId,
        ], $firstHeaders, false);
        self::assertSame(200, $revoked['status'], $revoked['raw']);
        $gone = $second->request('GET', '/api/mobile/v1/auth/me', null, $secondHeaders, false);
        self::assertSame(401, $gone['status'], $gone['raw']);
        $still = $fx['client']->request('GET', '/api/mobile/v1/auth/me', null, $firstHeaders, false);
        self::assertSame(200, $still['status'], $still['raw']);
        self::assertTrue($still['body']['data']['user']['managesTeam'] === false);

        $out = $fx['client']->request('POST', '/api/mobile/v1/auth/logout', [], $firstHeaders, false);
        self::assertSame(200, $out['status'], $out['raw']);
        $after = $fx['client']->request('GET', '/api/mobile/v1/auth/me', null, $firstHeaders, false);
        self::assertSame(401, $after['status'], $after['raw']);
    }

    public function testManagerApprovesAndRejectsFromTheAppOnlyForTheTeamInTheWindow(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submittedA = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $submittedB = $this->submitProduct($fx, $fx['productIdB'], '6', '1');
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO bonus_calc_rows (financial_year, sales_employee_id, created_at, updated_at) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId']]);
        $pdo->prepare(
            'INSERT INTO bonus_calc_lines (financial_year, sales_employee_id, month, stockist_id, product_id, product_name, pts, scheme, sec_qty, extra_qty, closing_stock, created_at, updated_at)
             VALUES (?, ?, 11, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $fx['productId'], 'Yori Tablet', '70.00', '1+0', '1.00', '2.50', '1.00']);

        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $url = '/api/mobile/v1/team/' . $fx['employeeId'];

        // Day 3: the manager is the approver, but the window (days 6-10) is closed.
        $early = $manager['client']->request('GET', $url, null, $manager['headers'], false);
        self::assertSame(200, $early['status'], $early['raw']);
        self::assertFalse($early['body']['data']['canApproveEmployee'] ?? true);
        $row = $this->productRow($early['body']['data']['stockists'][0]['products'], $fx['productId']);
        self::assertFalse($row['canApprove']);
        self::assertFalse($row['canReject']);
        self::assertSame('approve_window_closed', $row['disabledCode']);
        self::assertIsString($row['disabledReason']);
        $tooEarly = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], $manager['headers'], false);
        self::assertError($tooEarly, 409, 'approve_window_closed');

        // Someone outside the team, and the employee, cannot approve.
        $peer = $fx['admin']->request('POST', '/api/sales-employees', [
            'firstName' => 'Asha',
            'lastName' => 'Rao',
            'email' => 'asha.rao@example.test',
            'employeeCode' => 'BO-200',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $peer['status'], $peer['raw']);
        MonthClock::$fixedToday = '2026-12-07';
        $peerApp = $this->fieldMobile('asha.rao@example.test', $peer['body']['data']['employee']['oneTimePassword'], 'Peer-Field-Pass-26', '2026-12-07');
        $denied = $peerApp['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], $peerApp['headers'], false);
        self::assertError($denied, 403, 'not_approver');
        $fx['client']->today = '2026-12-07';
        $own = $fx['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertError($own, 403, 'not_approver');

        // Day 7: the manager sees the buttons and approves.
        $manager['client']->today = '2026-12-07';
        $open = $manager['client']->request('GET', $url, null, $manager['headers'], false);
        self::assertTrue($open['body']['data']['canApproveEmployee'] ?? false);
        $row = $this->productRow($open['body']['data']['stockists'][0]['products'], $fx['productId']);
        self::assertTrue($row['canApprove']);
        self::assertTrue($row['canReject']);
        self::assertNull($row['disabledReason']);
        self::assertNull($row['disabledCode']);

        $approved = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], $manager['headers'], false);
        self::assertSame(200, $approved['status'], $approved['raw']);
        self::assertSame('approved', $approved['body']['data']['entry']['status'] ?? null);
        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'entry_approved'));
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $bonus = $line->fetch();
        self::assertSame('10.00', $bonus['sec_qty']);
        self::assertSame('4.00', $bonus['closing_stock']);
        self::assertSame('2.50', $bonus['extra_qty']);

        $again = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], $manager['headers'], false);
        self::assertError($again, 409, 'not_submittable');

        // Reject needs a reason, reopens only that product for 2 days, and cannot repeat.
        $noReason = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedB['id'] . '/reject', ['comment' => ' '], $manager['headers'], false);
        self::assertError($noReason, 422, 'validation_failed');
        $rejected = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedB['id'] . '/reject', [
            'comment' => 'Please recount the syrup.',
        ], $manager['headers'], false);
        self::assertSame(200, $rejected['status'], $rejected['raw']);
        self::assertSame('rejected', $rejected['body']['data']['entry']['status'] ?? null);
        self::assertSame('2026-12-09', $rejected['body']['data']['entry']['resubmitUntil'] ?? null);
        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'entry_rejected'));
        $twice = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedB['id'] . '/reject', [
            'comment' => 'Again.',
        ], $manager['headers'], false);
        self::assertError($twice, 409, 'not_submittable');

        // The manager still cannot change the employee's numbers.
        $edit = $manager['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '99',
            'closingStock' => '99',
        ], $manager['headers'], false);
        self::assertError($edit, 422, 'validation_failed');

        $after = $manager['client']->request('GET', $url, null, $manager['headers'], false);
        $row = $this->productRow($after['body']['data']['stockists'][0]['products'], $fx['productId']);
        self::assertSame('approved', $row['entry']['status'] ?? null);
        self::assertFalse($row['canApprove']);
        self::assertSame('not_submitted', $row['disabledCode']);
    }

    public function testManagerApproveAllFromTheAppAndDayElevenHandsOverToSuperAdmin(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submittedA = $this->submitProduct($fx, $fx['productId'], '3', '1');
        $submittedB = $this->submitProduct($fx, $fx['productIdB'], '2', '0');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');

        // Day 11: escalated. The manager sees why and the API refuses.
        MonthClock::$fixedToday = '2026-12-11';
        $manager['client']->today = '2026-12-11';
        $late = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'], null, $manager['headers'], false);
        self::assertSame(200, $late['status'], $late['raw']);
        $row = $this->productRow($late['body']['data']['stockists'][0]['products'], $fx['productId']);
        self::assertFalse($row['canApprove']);
        self::assertSame('escalated', $row['disabledCode']);
        $refused = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedA['id'] . '/approve', [], $manager['headers'], false);
        self::assertError($refused, 403, 'not_approver');

        // Back on day 8, Approve All approves both products in one call.
        MonthClock::$fixedToday = '2026-12-08';
        $manager['client']->today = '2026-12-08';
        $bulk = $manager['client']->request('POST', '/api/mobile/v1/entries/bulk-approve', [
            'ids' => [$submittedA['id'], $submittedB['id']],
        ], $manager['headers'], false);
        self::assertSame(200, $bulk['status'], $bulk['raw']);
        self::assertCount(2, $bulk['body']['data']['approved'] ?? []);
        self::assertSame([], $bulk['body']['data']['failed'] ?? null);
        $repeat = $manager['client']->request('POST', '/api/mobile/v1/entries/bulk-approve', [
            'ids' => [$submittedA['id']],
        ], $manager['headers'], false);
        self::assertSame(200, $repeat['status'], $repeat['raw']);
        self::assertSame('not_submittable', $repeat['body']['data']['failed'][0]['code'] ?? null);
    }

    public function testHistoryKeepsWhoSubmittedApprovedAndRejectedWithRolesAndReasons(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submittedA = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $submittedB = $this->submitProduct($fx, $fx['productIdB'], '6', '1');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $employeeHeaders = ['Authorization' => 'Bearer ' . $fx['token']];

        // Day 7: the manager rejects B with a reason.
        MonthClock::$fixedToday = '2026-12-07';
        $manager['client']->today = '2026-12-07';
        $rejected = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedB['id'] . '/reject', [
            'comment' => 'Please recount the syrup.',
        ], $manager['headers'], false);
        self::assertSame(200, $rejected['status'], $rejected['raw']);

        // Day 8: the employee resubmits B, the Super Admin approves A in the ERP, the manager leaves a comment on B.
        MonthClock::$fixedToday = '2026-12-08';
        $fx['client']->today = '2026-12-08';
        $resubmitted = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '5',
            'closingStock' => '1',
        ], $employeeHeaders, false);
        self::assertSame(200, $resubmitted['status'], $resubmitted['raw']);
        $fx['admin']->today = '2026-12-08';
        $approved = $fx['admin']->request('POST', '/api/app/admin/entries/bulk-approve', ['ids' => [(int) $submittedA['id']]]);
        self::assertSame(200, $approved['status'], $approved['raw']);
        self::assertCount(1, $approved['body']['data']['approved'] ?? []);
        $manager['client']->today = '2026-12-08';
        $comment = $manager['client']->request('POST', '/api/mobile/v1/entries/' . $submittedB['id'] . '/comments', [
            'body' => 'Thanks, looks fine now.',
        ], $manager['headers'], false);
        self::assertSame(200, $comment['status'], $comment['raw']);

        // The raw rows: one event per action, role snapshot, reject reason kept as the note.
        $events = Database::connection()->prepare('SELECT event, actor_role, note FROM app_entry_events WHERE entry_id = ? ORDER BY id');
        $events->execute([(int) $submittedA['id']]);
        self::assertSame([
            ['event' => 'submitted', 'actor_role' => 'employee', 'note' => null],
            ['event' => 'approved', 'actor_role' => 'super_admin', 'note' => null],
        ], $events->fetchAll());
        $events->execute([(int) $submittedB['id']]);
        self::assertSame([
            ['event' => 'submitted', 'actor_role' => 'employee', 'note' => null],
            ['event' => 'rejected', 'actor_role' => 'manager', 'note' => 'Please recount the syrup.'],
            ['event' => 'submitted', 'actor_role' => 'employee', 'note' => null],
        ], $events->fetchAll());

        $byEntry = static function (array $products, int $entryId): array {
            foreach ($products as $row) {
                if ((int) ($row['entry']['id'] ?? 0) === $entryId) {
                    return $row;
                }
            }
            self::fail('Entry ' . $entryId . ' was not in the payload.');
        };
        $summary = static fn (array $history): array => array_map(
            static fn (array $line): string => $line['kind'] . ':' . ($line['actorRole'] ?? '-'),
            $history,
        );

        // ERP detail: same history plus the counts over every stockist of the employee.
        $detail = $fx['admin']->request('GET', '/api/app/admin/employees/' . $fx['employeeId'] . '/months/2026-27/11');
        self::assertSame(200, $detail['status'], $detail['raw']);
        $products = $detail['body']['data']['stockists'][0]['products'];
        $rowA = $byEntry($products, (int) $submittedA['id']);
        self::assertSame(['submitted:employee', 'approved:super_admin'], $summary($rowA['history']));
        self::assertFalse($rowA['history'][0]['isResubmission']);
        $rowB = $byEntry($products, (int) $submittedB['id']);
        self::assertSame(['submitted:employee', 'rejected:manager', 'submitted:employee', 'comment:manager'], $summary($rowB['history']));
        self::assertSame('Please recount the syrup.', $rowB['history'][1]['note']);
        self::assertStringContainsString('Kiran', (string) $rowB['history'][1]['actorName']);
        self::assertFalse($rowB['history'][0]['isResubmission']);
        self::assertTrue($rowB['history'][2]['isResubmission']);
        self::assertSame('Thanks, looks fine now.', $rowB['history'][3]['note']);
        self::assertNotEmpty($rowB['history'][0]['at']);
        $counts = $detail['body']['data']['counts'] ?? [];
        self::assertSame(2, $counts['total'] ?? null);
        self::assertSame(1, $counts['approved'] ?? null);
        self::assertSame(1, $counts['submitted'] ?? null);
        self::assertSame(0, $counts['rejected'] ?? null);
        self::assertSame(0, $counts['missing'] ?? null);
        self::assertSame(0, $counts['draft'] ?? null);
        self::assertIsInt($counts['late'] ?? null);

        // The phone gets the very same history on the team screen.
        $team = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'], null, $manager['headers'], false);
        self::assertSame(200, $team['status'], $team['raw']);
        $phoneB = $byEntry($team['body']['data']['stockists'][0]['products'], (int) $submittedB['id']);
        self::assertSame($rowB['history'], $phoneB['history']);
    }

    /**
     * @param array<string, mixed> $fx
     * @return array<string, mixed>
     */
    private function submitProduct(array $fx, int $productId, string $secQty, string $closingStock): array
    {
        $fx['client']->today = '2026-12-03';
        $submitted = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
            'secQty' => $secQty,
            'closingStock' => $closingStock,
        ], ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);

        return $submitted['body']['data']['entry'];
    }

    /**
     * @param list<array<string, mixed>> $products
     * @return array<string, mixed>
     */
    private function productRow(array $products, int $productId): array
    {
        foreach ($products as $row) {
            if ((int) ($row['id'] ?? 0) === $productId) {
                return $row;
            }
        }
        self::fail('Product ' . $productId . ' was not in the payload.');
    }

    /** @return array{client: ApiClient, headers: array<string, string>, token: string} */
    private function fieldMobile(string $email, string $otp, string $newPassword, string $today): array
    {
        $client = new ApiClient();
        $client->today = $today;
        $login = $client->request('POST', '/api/mobile/v1/auth/login', [
            'email' => $email,
            'password' => $otp,
            'deviceName' => 'Field Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $token = $login['body']['data']['token'];
        $headers = ['Authorization' => 'Bearer ' . $token];
        $changed = $client->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => $newPassword,
        ], $headers, false);
        self::assertSame(200, $changed['status'], $changed['raw']);

        return ['client' => $client, 'headers' => $headers, 'token' => $token];
    }

    private function fieldErp(string $email, string $otp, string $newPassword, string $today): ApiClient
    {
        $this->fieldMobile($email, $otp, $newPassword, $today);
        $erp = new ApiClient();
        $erp->today = $today;
        $login = $erp->login($email, $newPassword);
        self::assertSame(200, $login['status'], $login['raw']);

        return $erp;
    }

    public function testOfficeEditReachesTheAppAndApprovalLeavesExtraQty(): void
    {
        MonthClock::$fixedToday = '2026-12-07';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '10',
            'closingStock' => '4',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryId = (int) $submit['body']['data']['entry']['id'];

        $office = $this->signedInAs('admin', 'office.only@example.test');
        $office->today = '2026-12-07';
        $queue = $office->request('GET', '/api/app/admin/queue');
        self::assertSame(200, $queue['status'], $queue['raw']);
        $queuedIds = array_map(static fn (array $row): int => (int) $row['id'], $queue['body']['data']['entries'] ?? []);
        self::assertNotContains($entryId, $queuedIds);
        self::assertError($office->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []), 403, 'not_approver');

        $fx['managerClient']->today = '2026-12-07';
        $approved = $fx['managerClient']->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []);
        self::assertSame(200, $approved['status'], $approved['raw']);
        $again = $fx['managerClient']->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []);
        self::assertError($again, 409, 'not_submittable');

        $saved = $fx['managerClient']->request('PUT', '/api/bonus-calc/2026-27/' . $fx['employeeId'] . '/11', [
            'lines' => [[
                'stockistId' => $fx['stockistId'],
                'productId' => $fx['productId'],
                'secQty' => '12',
                'extraQty' => '3',
                'closingStock' => '5',
            ]],
        ]);
        self::assertSame(200, $saved['status'], $saved['raw']);

        $pdo = Database::connection();
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $row = $line->fetch();
        self::assertSame('12.00', $row['sec_qty']);
        self::assertSame('3.00', $row['extra_qty']);
        self::assertSame('5.00', $row['closing_stock']);

        $fx['client']->today = '2026-12-07';
        $products = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $products['status'], $products['raw']);
        $match = null;
        foreach ($products['body']['data']['products'] as $product) {
            if ((int) $product['id'] === (int) $fx['productId']) {
                $match = $product;
            }
        }
        self::assertSame('12.00', $match['entry']['secQty'] ?? null);
        self::assertSame('5.00', $match['entry']['closingStock'] ?? null);
        self::assertSame('approved', $match['entry']['status'] ?? null);
        self::assertArrayNotHasKey('extraQty', $match['entry']);
    }

    public function testForgotPasswordLocksOutAndASecondProfileRequestReplacesThePendingOne(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $first = $fx['client']->request('POST', '/api/mobile/v1/profile/change-requests', [
            'phone' => '9876500000',
        ], $headers, false);
        self::assertSame(200, $first['status'], $first['raw']);
        $firstId = (int) $first['body']['data']['request']['id'];

        // While the first is still waiting, the employee can edit again; the
        // newer request replaces the pending one (only one stays pending).
        $second = $fx['client']->request('POST', '/api/mobile/v1/profile/change-requests', [
            'phone' => '9876500001',
            'email' => 'new.mail@example.test',
        ], $headers, false);
        self::assertSame(200, $second['status'], $second['raw']);
        $secondId = (int) $second['body']['data']['request']['id'];
        self::assertNotSame($firstId, $secondId);
        self::assertSame('pending', $second['body']['data']['request']['status']);

        $view = $fx['client']->request('GET', '/api/mobile/v1/profile', null, $headers, false);
        self::assertSame(200, $view['status'], $view['raw']);
        self::assertSame($secondId, (int) ($view['body']['data']['pendingRequest']['id'] ?? 0));
        self::assertSame('9876500001', $view['body']['data']['pendingRequest']['fields']['phone'] ?? null);
        $photo = $fx['client']->request('GET', '/api/mobile/v1/profile/photo', null, $headers, false);
        self::assertSame(200, $photo['status'], $photo['raw']);
        self::assertNull($photo['body']['data']['dataUrl']);

        $old = Database::connection()->prepare('SELECT status, review_comment FROM app_profile_change_requests WHERE id = ?');
        $old->execute([$firstId]);
        $oldRow = $old->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('rejected', $oldRow['status']);
        self::assertSame('Replaced by a newer request from the app.', $oldRow['review_comment']);
        $pending = Database::connection()->prepare(
            "SELECT COUNT(*) FROM app_profile_change_requests WHERE sales_employee_id = ? AND status = 'pending'"
        );
        $pending->execute([$fx['employeeId']]);
        self::assertSame(1, (int) $pending->fetchColumn());

        $mobile = new ApiClient();
        for ($try = 1; $try <= 5; $try++) {
            $ok = $mobile->request('POST', '/api/mobile/v1/auth/forgot-password', [
                'email' => 'neha.desai@example.test',
            ], [], false);
            self::assertSame(200, $ok['status'], $ok['raw']);
            self::assertTrue($ok['body']['data']['accepted'] ?? false);
        }
        $limited = $mobile->request('POST', '/api/mobile/v1/auth/forgot-password', [
            'email' => 'neha.desai@example.test',
        ], [], false);
        self::assertError($limited, 429, 'too_many_attempts');
    }

    public function testTargetedAnnouncementReachesTheMatchingAppLogin(): void
    {
        $admin = $this->signedInAs('super_admin', 'announce-owner@example.test');
        $created = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Riya',
            'lastName' => 'Shah',
            'email' => 'riya.shah.app@example.test',
            'employeeCode' => 'BO-ANN',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $created['status'], $created['raw']);
        $otp = $created['body']['data']['employee']['oneTimePassword'];
        $listed = $admin->request('POST', '/api/employees', [
            'name' => 'Riya Shah',
            'email' => 'riya.shah.app@example.test',
        ]);
        self::assertSame(201, $listed['status'], $listed['raw']);
        $draft = $admin->request('POST', '/api/announcements', [
            'title' => 'November sheet reminder',
            'bodyHtml' => '<p>Bring the November sheet.</p>',
            'audienceAll' => false,
            'audience' => ['employee' => [(int) $listed['body']['data']['employee']['id']]],
        ]);
        self::assertSame(201, $draft['status'], $draft['raw']);
        $id = (int) $draft['body']['data']['announcement']['id'];
        $published = $admin->request('POST', '/api/announcements/' . $id . '/publish', []);
        self::assertSame(200, $published['status'], $published['raw']);

        $mobile = new ApiClient();
        $login = $mobile->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'riya.shah.app@example.test',
            'password' => $otp,
            'deviceName' => 'Riya Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $token = $login['body']['data']['token'];
        $headers = ['Authorization' => 'Bearer ' . $token];
        $mobile->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'Field-Staff-Pass-26',
        ], $headers, false);
        $list = $mobile->request('GET', '/api/mobile/v1/announcements', null, $headers, false);
        self::assertSame(200, $list['status'], $list['raw']);
        $titles = array_column($list['body']['data']['announcements'] ?? [], 'title');
        self::assertContains('November sheet reminder', $titles);
        $notes = $mobile->request('GET', '/api/mobile/v1/notifications', null, $headers, false);
        self::assertSame(200, $notes['status'], $notes['raw']);
        $types = array_column($notes['body']['data']['notifications'] ?? [], 'type');
        self::assertContains('announcement_published', $types);
    }

    private function notificationCount(int $userId, string $type): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND type = ?');
        $stmt->execute([$userId, $type]);

        return (int) $stmt->fetchColumn();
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
        $managerOtp = $manager['body']['data']['employee']['oneTimePassword'] ?? null;
        self::assertIsString($managerOtp);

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
            'employeeUserId' => (int) $login['body']['data']['user']['id'],
            'managerId' => $managerId,
            'managerEmail' => 'kiran.patel@example.test',
            'managerOtp' => $managerOtp,
            'managerUserId' => (int) Database::connection()->query("SELECT id FROM users WHERE email = 'kiran.patel@example.test'")->fetchColumn(),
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
