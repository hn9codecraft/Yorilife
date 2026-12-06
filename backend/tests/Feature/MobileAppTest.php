<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\AppAccountService;
use App\Services\AppClock;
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
        self::assertArrayHasKey('submitDeadline', $month['body']['data']['month']);
        self::assertNull($month['body']['data']['month']['submitDeadline']);
        self::assertTrue($month['body']['data']['month']['canSubmit'] ?? false);
    }

    public function testSubmitWritesBonusCalcWithoutTouchingExtraQty(): void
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
        self::assertTrue($products['body']['data']['products'][0]['canEdit']);

        $saved = $mobile->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
            'secQty' => '10.00',
            'closingStock' => '4.00',
        ], $headers, false);
        self::assertSame(200, $saved['status'], $saved['raw']);
        self::assertSame('draft', $saved['body']['data']['entry']['status'] ?? null);
        self::assertSame(0, $this->bonusLineCount($fx['employeeId'], $productId), 'a draft is never written to Bonus Calc');

        $submitted = $mobile->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productId,
        ], $headers, false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);
        $entry = $submitted['body']['data']['entry'];
        self::assertSame('submitted', $entry['status'] ?? null);
        self::assertTrue($entry['canEdit'] ?? false);
        foreach (['approvedAt', 'rejectedAt', 'rejectReason', 'resubmitUntil', 'isLate', 'isEscalated', 'canResubmit'] as $gone) {
            self::assertArrayNotHasKey($gone, $entry);
        }
        $listed = $mobile->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $listed['status'], $listed['raw']);
        $match = $this->productRow($listed['body']['data']['products'], $productId);
        self::assertTrue($match['canEdit'] ?? false);
        self::assertTrue($match['entry']['canEdit'] ?? false);
        self::assertSame('submitted', $match['entry']['status'] ?? null);

        $pdo = Database::connection();
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines WHERE sales_employee_id = ? AND stockist_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['stockistId'], $productId]);
        $row = $line->fetch();
        self::assertNotFalse($row);
        self::assertSame('10.00', $row['sec_qty']);
        self::assertSame('4.00', $row['closing_stock']);
        self::assertNull($row['extra_qty']);
        self::assertSame(0, $this->notificationCount($fx['managerUserId'], 'entry_submitted'), 'submit no longer asks anyone to approve');
    }

    public function testSubmitIsAllowedLateInTheMonthWithNoWindowOrLock(): void
    {
        MonthClock::$fixedToday = '2026-12-28';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-28';

        $month = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        $payload = $month['body']['data']['month'];
        self::assertSame('2026-11-01', $payload['monthStart']);
        self::assertTrue($payload['canSubmit']);
        self::assertFalse($payload['readOnly']);
        self::assertNull($payload['submitDeadline']);
        self::assertSame(['enabled' => false, 'day' => 3], $payload['deadline']);
        foreach (['locked', 'approveDeadline', 'entryLockDate', 'deadlines', 'canApprove', 'escalationOpen', 'windows'] as $gone) {
            self::assertArrayNotHasKey($gone, $payload);
        }

        $late = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '1',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $late['status'], $late['raw']);
        self::assertSame('submitted', $late['body']['data']['entry']['status'] ?? null);
        self::assertSame(1, $this->bonusLineCount($fx['employeeId'], $fx['productIdB']));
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

    public function testMonthEndpointReturnsTheSubmitDeadlineDateWhenTheSwitchIsOn(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $fx['client']->submitDeadline = '7';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];

        $month = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        $payload = $month['body']['data']['month'];
        self::assertSame('2026-12-07', $payload['submitDeadline']);
        self::assertSame(['enabled' => true, 'day' => 7], $payload['deadline']);
        self::assertTrue($payload['canSubmit']);
        self::assertFalse($payload['readOnly']);

        $fx['client']->today = '2026-12-08';
        MonthClock::$fixedToday = '2026-12-08';
        $after = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $after['status'], $after['raw']);
        $payload = $after['body']['data']['month'];
        self::assertSame('2026-12-07', $payload['submitDeadline']);
        self::assertFalse($payload['canSubmit']);
        self::assertTrue($payload['readOnly']);
        $closed = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '1',
            'closingStock' => '1',
        ], $headers, false);
        self::assertError($closed, 409, 'submit_closed');
    }

    public function testAfterTheFifteenthThePreviousMonthStaysEditable(): void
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
        self::assertFalse($payload['readOnly'] ?? true);
        self::assertTrue($payload['canSubmit'] ?? false);

        $products = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $products['status'], $products['raw']);
        $match = $this->productRow($products['body']['data']['products'] ?? [], (int) $fx['productId']);
        self::assertTrue($match['canEdit'] ?? false);
        self::assertSame('6.00', $match['entry']['secQty'] ?? null);
        self::assertSame('2.00', $match['entry']['closingStock'] ?? null);

        $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '9',
            'closingStock' => '3',
        ], $headers, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        $submitted = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
        ], $headers, false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);
        self::assertSame('9.00', $submitted['body']['data']['entry']['secQty'] ?? null);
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

    public function testResubmitUpdatesBonusCalcAndKeepsExtraQty(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-03';

        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO bonus_calc_rows (financial_year, sales_employee_id, created_at, updated_at) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId']]);
        $pdo->prepare(
            'INSERT INTO bonus_calc_lines (financial_year, sales_employee_id, month, stockist_id, product_id, product_name, pts, scheme, sec_qty, extra_qty, closing_stock, created_at, updated_at)
             VALUES (?, ?, 11, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        )->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $fx['productId'], 'Yori Tablet', '70.00', '1+0', '1.00', '2.50', '1.00']);

        $first = $this->submitProduct($fx, $fx['productId'], '10', '4');
        self::assertSame('submitted', $first['status']);
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock, pts, scheme FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $row = $line->fetch();
        self::assertSame('10.00', $row['sec_qty']);
        self::assertSame('4.00', $row['closing_stock']);
        self::assertSame('2.50', $row['extra_qty']);
        self::assertSame('525.00', BonusCalcMath::sumSignedCents([
            BonusCalcMath::secSalesCents($row['sec_qty'], $row['scheme'], $row['pts'], $row['extra_qty']),
        ]));

        $again = $this->submitProduct($fx, $fx['productId'], '12', '5');
        self::assertSame((int) $first['id'], (int) $again['id']);
        self::assertSame('submitted', $again['status']);
        self::assertSame('12.00', $again['secQty']);
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $row = $line->fetch();
        self::assertSame('12.00', $row['sec_qty']);
        self::assertSame('5.00', $row['closing_stock']);
        self::assertSame('2.50', $row['extra_qty'], 'extra_qty is never touched');
        self::assertSame(1, $this->bonusLineCount($fx['employeeId'], $fx['productId']));

        $seen = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $seen['status'], $seen['raw']);
        $match = $this->productRow($seen['body']['data']['products'], (int) $fx['productId']);
        self::assertSame('submitted', $match['entry']['status'] ?? null);
        self::assertSame('12.00', $match['entry']['secQty'] ?? null);
        self::assertTrue($match['canEdit'] ?? false);
        self::assertTrue($match['entry']['canEdit'] ?? false);

        $draftOverSubmitted = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '1',
        ], $headers, false);
        self::assertError($draftOverSubmitted, 409, 'already_submitted');
    }

    public function testRepeatSubmitWithTheSameQuantitiesChangesNothingAndNewQuantitiesUpdate(): void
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

        $again = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '10.00',
            'closingStock' => '4.00',
        ], $headers, false);
        self::assertSame(200, $again['status'], $again['raw']);
        self::assertSame($entryId, (int) ($again['body']['data']['entry']['id'] ?? 0));
        self::assertSame('submitted', $again['body']['data']['entry']['status'] ?? null);

        $changed = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '11',
            'closingStock' => '4',
        ], $headers, false);
        self::assertSame(200, $changed['status'], $changed['raw']);
        self::assertSame($entryId, (int) ($changed['body']['data']['entry']['id'] ?? 0));
        self::assertSame('11.00', $changed['body']['data']['entry']['secQty'] ?? null);
        $line = Database::connection()->prepare('SELECT sec_qty FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        self::assertSame('11.00', $line->fetchColumn());
        self::assertSame(0, $this->notificationCount($fx['managerUserId'], 'entry_submitted'));
    }

    public function testManagerTeamViewIsReadOnlyAndHidesDraftFigures(): void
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
        self::assertSame(1, (int) ($members[0]['counts']['submitted'] ?? 0));
        self::assertSame(1, (int) ($members[0]['counts']['pending'] ?? 0));
        self::assertSame('pending', $members[0]['status'] ?? null);
        self::assertSame(['pending', 'submitted'], array_keys($members[0]['counts']));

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
        self::assertSame('submitted', $product['status'] ?? null);
        foreach (['canApprove', 'canReject', 'disabledReason', 'disabledCode', 'history', 'comments'] as $gone) {
            self::assertArrayNotHasKey($gone, $product);
        }
        self::assertArrayNotHasKey('canApproveEmployee', $detail['body']['data']);
        self::assertArrayNotHasKey('approveWindow', $detail['body']['data']);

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
        self::assertArrayNotHasKey('comments', $product);
    }

    public function testHomeSummaryFollowsTheRoleAndShowsTheDeadlineSwitch(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $month = $fx['client']->request('GET', '/api/mobile/v1/month', null, $headers, false);
        self::assertSame(200, $month['status'], $month['raw']);
        $data = $month['body']['data'];
        self::assertSame(['enabled' => false, 'day' => 3], $data['month']['deadline'] ?? null);
        self::assertNull($data['month']['submitDeadline']);
        self::assertTrue($data['month']['canSubmit']);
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

    public function testRemovedApprovalRoutesReturn404(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submitted = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $id = (int) $submitted['id'];

        self::assertError($manager['client']->request('POST', '/api/mobile/v1/entries/' . $id . '/approve', [], $manager['headers'], false), 404, 'not_found');
        self::assertError($manager['client']->request('POST', '/api/mobile/v1/entries/' . $id . '/reject', ['comment' => 'No'], $manager['headers'], false), 404, 'not_found');
        self::assertError($manager['client']->request('POST', '/api/mobile/v1/entries/bulk-approve', ['ids' => [$id]], $manager['headers'], false), 404, 'not_found');
        self::assertError($fx['admin']->request('POST', '/api/app/admin/entries/' . $id . '/approve', []), 404, 'not_found');
        self::assertError($fx['admin']->request('POST', '/api/app/admin/entries/' . $id . '/reject', ['comment' => 'No']), 404, 'not_found');
        self::assertError($fx['admin']->request('GET', '/api/app/admin/queue'), 404, 'not_found');
        self::assertError($manager['client']->request('GET', '/api/mobile/v1/entries/' . $id . '/comments', null, $manager['headers'], false), 404, 'not_found');
        self::assertError($manager['client']->request('POST', '/api/mobile/v1/entries/' . $id . '/comments', ['body' => 'Please check.'], $manager['headers'], false), 404, 'not_found');
        self::assertError($fx['admin']->request('GET', '/api/app/admin/entries/' . $id . '/comments'), 404, 'not_found');
        self::assertError($fx['admin']->request('POST', '/api/app/admin/entries/' . $id . '/comments', ['body' => 'Please check.']), 404, 'not_found');
        self::assertSame(0, $this->notificationCount($fx['employeeUserId'], 'entry_comment'));
        self::assertSame(0, $this->notificationCount($fx['managerUserId'], 'entry_comment'));

        $status = Database::connection()->prepare('SELECT status FROM app_month_entries WHERE id = ?');
        $status->execute([$id]);
        self::assertSame('submitted', $status->fetchColumn());
    }

    public function testDraftIsNeverWrittenToBonusCalc(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        foreach ([['5', null], ['5', '2'], [null, '3']] as [$sec, $closing]) {
            $body = ['stockistId' => $fx['stockistId'], 'productId' => $fx['productId']];
            if ($sec !== null) {
                $body['secQty'] = $sec;
            }
            if ($closing !== null) {
                $body['closingStock'] = $closing;
            }
            $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', $body, $headers, false);
            self::assertSame(200, $draft['status'], $draft['raw']);
            self::assertSame('draft', $draft['body']['data']['entry']['status'] ?? null);
        }
        self::assertSame(0, $this->bonusLineCount($fx['employeeId'], $fx['productId']));
        $rows = (int) Database::connection()->query('SELECT COUNT(*) FROM bonus_calc_lines WHERE sales_employee_id = ' . (int) $fx['employeeId'])->fetchColumn();
        self::assertSame(0, $rows);
    }

    public function testSubmitRequiresBothQuantitiesAndAllowsAPartialDraft(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];

        $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '5',
        ], $headers, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        self::assertSame('draft', $draft['body']['data']['entry']['status'] ?? null);
        self::assertNotNull($draft['body']['data']['entry']['secQty'] ?? null);
        self::assertNull($draft['body']['data']['entry']['closingStock'] ?? null);

        $own = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $own['status'], $own['raw']);
        $ownRow = null;
        foreach ($own['body']['data']['products'] ?? [] as $row) {
            if ((int) ($row['id'] ?? 0) === (int) $fx['productId']) {
                $ownRow = $row;
            }
        }
        self::assertNotNull($ownRow);
        self::assertSame('draft', $ownRow['entry']['status'] ?? null);
        self::assertSame($draft['body']['data']['entry']['secQty'], $ownRow['entry']['secQty'] ?? null);
        self::assertNull($ownRow['entry']['closingStock'] ?? null);

        $missingClosing = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '5',
        ], $headers, false);
        self::assertError($missingClosing, 422, 'validation_failed');
        self::assertArrayHasKey('closingStock', $missingClosing['body']['error']['details']['fields'] ?? []);

        $missingSec = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'closingStock' => '1',
        ], $headers, false);
        self::assertError($missingSec, 422, 'validation_failed');
        self::assertArrayHasKey('secQty', $missingSec['body']['error']['details']['fields'] ?? []);
    }

    public function testManagerTeamViewHidesDraftQuantities(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '8',
            'closingStock' => '3',
        ], $headers, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        self::assertSame('draft', $draft['body']['data']['entry']['status'] ?? null);
        self::assertNotNull($draft['body']['data']['entry']['secQty'] ?? null);
        self::assertNotNull($draft['body']['data']['entry']['closingStock'] ?? null);

        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $detail = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'], null, $manager['headers'], false);
        self::assertSame(200, $detail['status'], $detail['raw']);
        $product = null;
        foreach ($detail['body']['data']['stockists'][0]['products'] ?? [] as $row) {
            if ((int) ($row['id'] ?? 0) === (int) $fx['productId']) {
                $product = $row;
            }
        }
        self::assertNotNull($product);
        self::assertSame('draft', $product['entry']['status'] ?? null);
        self::assertSame('pending', $product['status'] ?? null);
        self::assertArrayHasKey('secQty', $product['entry']);
        self::assertArrayHasKey('closingStock', $product['entry']);
        self::assertNull($product['entry']['secQty']);
        self::assertNull($product['entry']['closingStock']);

        $own = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $own['status'], $own['raw']);
        $ownRow = null;
        foreach ($own['body']['data']['products'] ?? [] as $row) {
            if ((int) ($row['id'] ?? 0) === (int) $fx['productId']) {
                $ownRow = $row;
            }
        }
        self::assertNotNull($ownRow);
        self::assertSame('draft', $ownRow['entry']['status'] ?? null);
        self::assertSame($draft['body']['data']['entry']['secQty'], $ownRow['entry']['secQty'] ?? null);
        self::assertSame($draft['body']['data']['entry']['closingStock'], $ownRow['entry']['closingStock'] ?? null);
    }
    public function testBonusSummaryListsOnlyCompletedMonthsFromBonusCalcWithNullAsZero(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $this->seedBonusFigures($fx);
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];

        $res = $fx['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $headers, false);
        self::assertSame(200, $res['status'], $res['raw']);
        $data = $res['body']['data'];
        self::assertSame('2026-27', $data['financialYear']);
        self::assertFalse($data['isManager']);
        self::assertArrayNotHasKey('team', $data);
        self::assertSame([4, 5, 6, 7, 8, 9, 10, 11], $this->bonusMonthNumbers($res['body']));

        $byMonth = [];
        foreach ($data['months'] as $row) {
            $byMonth[$row['month']] = $row;
        }
        self::assertSame('Apr 2026', $byMonth[4]['label']);
        self::assertSame('2026-04-01', $byMonth[4]['monthStart']);
        self::assertSame('15.00', $byMonth[4]['secQty']);
        self::assertSame('3.00', $byMonth[4]['closingStock']);
        self::assertSame('0.00', $byMonth[5]['secQty']);
        self::assertSame('0.00', $byMonth[6]['secQty'], 'a line with nothing typed counts as 0');
        self::assertSame('0.00', $byMonth[6]['closingStock']);
        self::assertSame('Nov 2026', $byMonth[11]['label']);
        self::assertSame('3.50', $byMonth[11]['secQty']);
        self::assertSame('4.00', $byMonth[11]['closingStock']);
        // Closing Stock total is the plain sum of the months (3 + 4), not the last month.
        self::assertSame(['secQty' => '18.50', 'closingStock' => '7.00'], $data['totals']);
    }

    public function testBonusSummaryFollowsTheFinancialYearBoundary(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $this->seedBonusFigures($fx);
        $this->insertBonusLine('2027-28', $fx['employeeId'], 4, $fx['stockistId'], $fx['productId'], '7.00', '7.00');
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];

        // First day of a new FY: nothing is completed yet.
        $fx['client']->today = '2027-04-05';
        $april = $fx['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $headers, false);
        self::assertSame(200, $april['status'], $april['raw']);
        self::assertSame('2027-28', $april['body']['data']['financialYear']);
        self::assertSame([], $april['body']['data']['months']);
        self::assertSame(['secQty' => '0.00', 'closingStock' => '0.00'], $april['body']['data']['totals']);

        // March: the FY runs Apr..Feb as completed, March itself is still open.
        $fx['client']->today = '2027-03-10';
        $march = $fx['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $headers, false);
        self::assertSame(200, $march['status'], $march['raw']);
        self::assertSame('2026-27', $march['body']['data']['financialYear']);
        self::assertSame([4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2], $this->bonusMonthNumbers($march['body']));
        $months = $march['body']['data']['months'];
        self::assertSame('Jan 2027', $months[9]['label']);
        self::assertSame('2027-02-01', $months[10]['monthStart']);
        self::assertSame(['secQty' => '118.50', 'closingStock' => '107.00'], $march['body']['data']['totals']);
    }

    public function testManagerBonusSummaryListsTeamAndSelfOnlyWhenTheyHaveSales(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $this->seedBonusFigures($fx);
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $get = static fn (): array => $manager['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $manager['headers'], false);

        // No stockist and no Bonus Calc line of their own: only the team is listed.
        $res = $get();
        self::assertSame(200, $res['status'], $res['raw']);
        $data = $res['body']['data'];
        self::assertTrue($data['isManager']);
        self::assertCount(8, $data['months']);
        self::assertSame(['secQty' => '0.00', 'closingStock' => '0.00'], $data['totals']);
        self::assertCount(1, $data['team']['employees']);
        $row = $data['team']['employees'][0];
        self::assertSame($fx['employeeId'], $row['employeeId']);
        self::assertSame('Neha Desai', $row['name']);
        self::assertSame('BO-100', $row['code']);
        self::assertSame('BO', $row['designation']);
        self::assertFalse($row['isSelf']);
        self::assertSame('18.50', $row['secQty']);
        self::assertSame('7.00', $row['closingStock']);
        self::assertSame(['secQty' => '18.50', 'closingStock' => '7.00'], $data['team']['totals']);

        // An assigned stockist alone is enough to appear (with zeros).
        $managerStockist = $this->insertStockist($fx['managerId'], 'Manager Medico', 'STK-M');
        $withStockist = $get()['body']['data']['team'];
        self::assertCount(2, $withStockist['employees']);
        self::assertSame($fx['managerId'], $withStockist['employees'][0]['employeeId']);
        self::assertTrue($withStockist['employees'][0]['isSelf']);
        self::assertSame('0.00', $withStockist['employees'][0]['secQty']);
        self::assertFalse($withStockist['employees'][1]['isSelf']);

        // The manager's own lines add to their row, to their own list and to the team total.
        $this->insertBonusLine('2026-27', $fx['managerId'], 9, $managerStockist, $fx['productId'], '20.00', '5.00');
        $this->insertBonusLine('2026-27', $fx['managerId'], 12, $managerStockist, $fx['productId'], '500.00', '500.00');
        $final = $get()['body']['data'];
        self::assertSame(['secQty' => '20.00', 'closingStock' => '5.00'], $final['totals']);
        self::assertSame('20.00', $final['team']['employees'][0]['secQty']);
        self::assertSame('5.00', $final['team']['employees'][0]['closingStock']);
        self::assertSame(['secQty' => '38.50', 'closingStock' => '12.00'], $final['team']['totals']);
    }

    public function testManagerWithOnlyBonusLinesIsListedAsSelf(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        // The line only needs an existing stockist; the manager has none assigned.
        $this->insertBonusLine('2026-27', $fx['managerId'], 5, $fx['stockistId'], $fx['productId'], '8.00', '2.50');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');

        $res = $manager['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $manager['headers'], false);
        self::assertSame(200, $res['status'], $res['raw']);
        $team = $res['body']['data']['team'];
        self::assertSame($fx['managerId'], $team['employees'][0]['employeeId']);
        self::assertTrue($team['employees'][0]['isSelf']);
        self::assertSame('8.00', $team['employees'][0]['secQty']);
        self::assertSame('2.50', $team['employees'][0]['closingStock']);
        self::assertSame(['secQty' => '8.00', 'closingStock' => '2.50'], $team['totals']);
    }

    public function testBonusMonthsForOneEmployeeAreLimitedToSelfAndTeam(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $this->seedBonusFigures($fx);
        $peer = $fx['admin']->request('POST', '/api/sales-employees', [
            'firstName' => 'Asha',
            'lastName' => 'Mehta',
            'email' => 'asha.mehta@example.test',
            'employeeCode' => 'BO-200',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $peer['status'], $peer['raw']);
        $peerId = (int) $peer['body']['data']['employee']['id'];
        $this->insertBonusLine('2026-27', $peerId, 4, $fx['stockistId'], $fx['productId'], '500.00', '500.00');
        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $employeeHeaders = ['Authorization' => 'Bearer ' . $fx['token']];

        // The manager reads a team member: same shape as the employee's own list.
        $member = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'] . '/bonus-months', null, $manager['headers'], false);
        self::assertSame(200, $member['status'], $member['raw']);
        $data = $member['body']['data'];
        self::assertSame('2026-27', $data['financialYear']);
        self::assertSame($fx['employeeId'], $data['employee']['employeeId']);
        self::assertSame('Neha Desai', $data['employee']['name']);
        self::assertFalse($data['employee']['isSelf']);
        self::assertSame([4, 5, 6, 7, 8, 9, 10, 11], $this->bonusMonthNumbers($member['body']));
        self::assertSame('15.00', $data['months'][0]['secQty']);
        self::assertSame('3.00', $data['months'][0]['closingStock']);
        self::assertSame(['secQty' => '18.50', 'closingStock' => '7.00'], $data['totals']);

        // The manager reads their own list, but not someone outside the team.
        $self = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['managerId'] . '/bonus-months', null, $manager['headers'], false);
        self::assertSame(200, $self['status'], $self['raw']);
        self::assertTrue($self['body']['data']['employee']['isSelf']);
        self::assertSame('0.00', $self['body']['data']['totals']['secQty']);
        self::assertError($manager['client']->request('GET', '/api/mobile/v1/team/' . $peerId . '/bonus-months', null, $manager['headers'], false), 403, 'not_team');
        $summary = $manager['client']->request('GET', '/api/mobile/v1/summary/bonus', null, $manager['headers'], false);
        $listed = array_map(static fn (array $r): int => $r['employeeId'], $summary['body']['data']['team']['employees']);
        self::assertNotContains($peerId, $listed);
        self::assertSame('18.50', $summary['body']['data']['team']['totals']['secQty']);

        // An employee reads their own list; their manager's list and a peer's are off limits.
        $own = $fx['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'] . '/bonus-months', null, $employeeHeaders, false);
        self::assertSame(200, $own['status'], $own['raw']);
        self::assertTrue($own['body']['data']['employee']['isSelf']);
        self::assertError($fx['client']->request('GET', '/api/mobile/v1/team/' . $fx['managerId'] . '/bonus-months', null, $employeeHeaders, false), 403, 'not_team');
        self::assertError($fx['client']->request('GET', '/api/mobile/v1/team/' . $peerId . '/bonus-months', null, $employeeHeaders, false), 403, 'not_team');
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

    public function testOfficeEditReachesTheAppAndLeavesTheEntrySubmitted(): void
    {
        MonthClock::$fixedToday = '2026-12-07';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-07';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '10',
            'closingStock' => '4',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);

        // After the 15th: the Bonus Calc sheet has no entry lock any more.
        $fx['admin']->today = '2026-12-20';
        MonthClock::$fixedToday = '2026-12-20';
        $saved = $fx['admin']->request('PUT', '/api/bonus-calc/2026-27/' . $fx['employeeId'] . '/11', [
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
        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'office_edit'));

        $products = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $products['status'], $products['raw']);
        $match = $this->productRow($products['body']['data']['products'], (int) $fx['productId']);
        self::assertSame('12.00', $match['entry']['secQty'] ?? null);
        self::assertSame('5.00', $match['entry']['closingStock'] ?? null);
        self::assertSame('submitted', $match['entry']['status'] ?? null);
        self::assertNotNull($match['entry']['officeEditedAt'] ?? null);
        self::assertArrayNotHasKey('extraQty', $match['entry']);
    }

    public function testOldApprovedAndRejectedRowsMapToSubmittedOrPendingInTeamHomeAndAdminViews(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $productC = $this->insertProduct('Yori Drops', 'YOR-D');
        $pdo = Database::connection();
        $insert = $pdo->prepare(
            'INSERT INTO app_month_entries
                (financial_year, month, sales_employee_id, stockist_id, product_id, sec_qty, closing_stock, status,
                 submitted_at, approved_at, rejected_at, reject_reason, created_at, updated_at)
             VALUES (?, 11, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );
        // Approved (old flow) = Submitted. Rejected with both figures = Submitted. Rejected with one figure = Pending.
        $insert->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $fx['productId'], '10.00', '4.00', 'approved', gmdate('Y-m-d H:i:s'), null, null]);
        $insert->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $fx['productIdB'], '6.00', '1.00', 'rejected', null, gmdate('Y-m-d H:i:s'), 'Old reason']);
        $insert->execute(['2026-27', $fx['employeeId'], $fx['stockistId'], $productC, '2.00', null, 'rejected', null, gmdate('Y-m-d H:i:s'), 'Old reason']);

        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $fx['client']->today = '2026-12-03';
        $own = $fx['client']->request('GET', '/api/mobile/v1/stockists/' . $fx['stockistId'] . '/products', null, $headers, false);
        self::assertSame(200, $own['status'], $own['raw']);
        $ownRows = $own['body']['data']['products'];
        self::assertSame('submitted', $this->productRow($ownRows, (int) $fx['productId'])['entry']['status']);
        self::assertSame('submitted', $this->productRow($ownRows, (int) $fx['productIdB'])['entry']['status']);
        self::assertSame('draft', $this->productRow($ownRows, $productC)['entry']['status']);
        self::assertArrayNotHasKey('rejectReason', $this->productRow($ownRows, (int) $fx['productIdB'])['entry']);

        $manager = $this->fieldMobile($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        $home = $manager['client']->request('GET', '/api/mobile/v1/month', null, $manager['headers'], false);
        self::assertSame(200, $home['status'], $home['raw']);
        self::assertTrue($home['body']['data']['summary']['managesTeam']);
        $team = $manager['client']->request('GET', '/api/mobile/v1/team', null, $manager['headers'], false);
        self::assertSame(200, $team['status'], $team['raw']);
        $member = $team['body']['data']['members'][0];
        self::assertSame(['pending' => 1, 'submitted' => 2], $member['counts']);
        self::assertSame('pending', $member['status']);

        $detail = $manager['client']->request('GET', '/api/mobile/v1/team/' . $fx['employeeId'], null, $manager['headers'], false);
        self::assertSame(200, $detail['status'], $detail['raw']);
        $rows = $detail['body']['data']['stockists'][0]['products'];
        $approved = $this->productRow($rows, (int) $fx['productId']);
        self::assertSame('submitted', $approved['status']);
        self::assertSame('submitted', $approved['entry']['status']);
        self::assertSame('10.00', $approved['entry']['secQty']);
        self::assertSame('submitted', $this->productRow($rows, (int) $fx['productIdB'])['status']);
        $pending = $this->productRow($rows, $productC);
        self::assertSame('pending', $pending['status']);
        self::assertNull($pending['entry']['secQty']);
        self::assertNull($pending['entry']['closingStock']);

        $fx['admin']->today = '2026-12-03';
        $overview = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        self::assertSame(200, $overview['status'], $overview['raw']);
        $row = null;
        foreach ($overview['body']['data']['employees'] as $candidate) {
            if ((int) $candidate['employeeId'] === (int) $fx['employeeId']) {
                $row = $candidate;
            }
        }
        self::assertNotNull($row);
        self::assertSame(['pending' => 1, 'submitted' => 2], $row['counts']);
        self::assertSame('pending', $row['status']);
        $adminDetail = $fx['admin']->request('GET', '/api/app/admin/employees/' . $fx['employeeId'] . '/months/2026-27/11');
        self::assertSame(200, $adminDetail['status'], $adminDetail['raw']);
        $statuses = [];
        foreach ($adminDetail['body']['data']['stockists'][0]['products'] as $item) {
            $statuses[(int) $item['product']['id']] = $item['status'];
        }
        self::assertSame('submitted', $statuses[(int) $fx['productId']]);
        self::assertSame('submitted', $statuses[(int) $fx['productIdB']]);
        self::assertSame('pending', $statuses[$productC]);

        // Fixing the one-figure row by submitting both figures makes the month Submitted and writes Bonus Calc.
        $fixed = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $productC,
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $fixed['status'], $fixed['raw']);
        self::assertSame(1, $this->bonusLineCount($fx['employeeId'], $productC));
        $teamAfter = $manager['client']->request('GET', '/api/mobile/v1/team', null, $manager['headers'], false);
        self::assertSame('submitted', $teamAfter['body']['data']['members'][0]['status']);
    }

    public function testSuperAdminEditUpdatesTheEntryAndBonusCalcAndNotifiesEmployeeAndManager(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submitted = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $id = (int) $submitted['id'];
        $fx['admin']->today = '2026-12-03';

        $missing = $fx['admin']->request('PATCH', '/api/app/admin/entries/' . $id, ['secQty' => '12']);
        self::assertError($missing, 422, 'validation_failed');
        self::assertArrayHasKey('closingStock', $missing['body']['error']['details']['fields'] ?? []);

        $edited = $fx['admin']->request('PATCH', '/api/app/admin/entries/' . $id, ['secQty' => '12', 'closingStock' => '5.5']);
        self::assertSame(200, $edited['status'], $edited['raw']);
        self::assertTrue($edited['body']['data']['changed']);
        self::assertSame('12.00', $edited['body']['data']['entry']['secQty']);
        self::assertSame('5.50', $edited['body']['data']['entry']['closingStock']);
        self::assertSame('submitted', $edited['body']['data']['entry']['status']);
        self::assertNotNull($edited['body']['data']['entry']['officeEditedAt']);

        $pdo = Database::connection();
        $entry = $pdo->prepare('SELECT sec_qty, closing_stock, status FROM app_month_entries WHERE id = ?');
        $entry->execute([$id]);
        $row = $entry->fetch();
        self::assertSame('12.00', $row['sec_qty']);
        self::assertSame('5.50', $row['closing_stock']);
        self::assertSame('submitted', $row['status']);
        $line = $pdo->prepare('SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $bonus = $line->fetch();
        self::assertSame('12.00', $bonus['sec_qty']);
        self::assertSame('5.50', $bonus['closing_stock']);
        self::assertNull($bonus['extra_qty']);

        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'entry_edited_by_admin'));
        self::assertSame(1, $this->notificationCount($fx['managerUserId'], 'entry_edited_by_admin'));
        $audit = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE module = 'app' AND action = 'admin_edit' AND target_id = " . $id)->fetchColumn();
        self::assertSame(1, $audit);

        $fx['client']->today = '2026-12-03';
        $notes = $fx['client']->request('GET', '/api/mobile/v1/notifications', null, $headers, false);
        self::assertSame(200, $notes['status'], $notes['raw']);
        $notice = null;
        foreach ($notes['body']['data']['notifications'] as $note) {
            if ($note['type'] === 'entry_edited_by_admin') {
                $notice = $note;
            }
        }
        self::assertNotNull($notice);
        self::assertFalse($notice['read']);
        self::assertSame($id, $notice['payload']['entryId']);
        self::assertSame((int) $fx['employeeId'], $notice['payload']['salesEmployeeId']);
        self::assertSame('Neha Desai', $notice['payload']['employeeName']);
        self::assertSame('Yori Tablet', $notice['payload']['productName']);
        self::assertSame('Jay Medico', $notice['payload']['stockistName']);
        self::assertSame((int) $fx['stockistId'], $notice['payload']['stockistId']);
        self::assertSame('2026-27', $notice['payload']['financialYear']);
        self::assertSame(11, $notice['payload']['month']);
        self::assertSame('Nov 2026', $notice['payload']['monthLabel']);
        self::assertSame(['secQty' => '10.00', 'closingStock' => '4.00'], $notice['payload']['old']);
        self::assertSame(['secQty' => '12.00', 'closingStock' => '5.50'], $notice['payload']['new']);

        $managerNote = $pdo->prepare("SELECT payload FROM app_notifications WHERE user_id = ? AND type = 'entry_edited_by_admin' ORDER BY id DESC LIMIT 1");
        $managerNote->execute([$fx['managerUserId']]);
        $managerPayload = json_decode((string) $managerNote->fetchColumn(), true);
        self::assertIsArray($managerPayload);
        self::assertSame($id, $managerPayload['entryId']);
        self::assertSame((int) $fx['employeeId'], $managerPayload['salesEmployeeId']);
        self::assertSame((int) $fx['stockistId'], $managerPayload['stockistId']);
        self::assertSame((int) $fx['productId'], $managerPayload['productId']);

        $same = $fx['admin']->request('PATCH', '/api/app/admin/entries/' . $id, ['secQty' => '12.00', 'closingStock' => '5.50']);
        self::assertSame(200, $same['status'], $same['raw']);
        self::assertFalse($same['body']['data']['changed']);
        self::assertSame(1, $this->notificationCount($fx['employeeUserId'], 'entry_edited_by_admin'));

        $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '3',
        ], $headers, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        $notSubmitted = $fx['admin']->request('PATCH', '/api/app/admin/entries/' . (int) $draft['body']['data']['entry']['id'], ['secQty' => '1', 'closingStock' => '1']);
        self::assertError($notSubmitted, 409, 'not_submitted');
        self::assertError($fx['admin']->request('PATCH', '/api/app/admin/entries/999999', ['secQty' => '1', 'closingStock' => '1']), 404, 'not_found');
    }

    public function testOnlySuperAdminCanEditASubmittedEntry(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $submitted = $this->submitProduct($fx, $fx['productId'], '10', '4');
        $url = '/api/app/admin/entries/' . (int) $submitted['id'];
        $body = ['secQty' => '99', 'closingStock' => '99'];

        $office = $this->signedInAs('admin', 'office.editor@example.test');
        $office->today = '2026-12-03';
        self::assertError($office->request('PATCH', $url, $body), 403, 'forbidden');

        $manager = $this->fieldErp($fx['managerEmail'], $fx['managerOtp'], 'Manager-Field-Pass-26', '2026-12-03');
        self::assertError($manager->request('PATCH', $url, $body), 403, 'forbidden');

        $fx['client']->today = '2026-12-03';
        $employee = $fx['client']->request('PATCH', $url, $body, ['Authorization' => 'Bearer ' . $fx['token']], false);
        self::assertSame(403, $employee['status'], $employee['raw']);

        $still = Database::connection()->prepare('SELECT sec_qty FROM app_month_entries WHERE id = ?');
        $still->execute([(int) $submitted['id']]);
        self::assertSame('10.00', $still->fetchColumn());
        self::assertSame(0, $this->notificationCount($fx['employeeUserId'], 'entry_edited_by_admin'));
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

    private function bonusLineCount(int $employeeId, int $productId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ?');
        $stmt->execute([$employeeId, $productId]);

        return (int) $stmt->fetchColumn();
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

    private function insertBonusLine(string $year, int $employeeId, int $month, int $stockistId, int $productId, ?string $sec, ?string $closing): void
    {
        Database::connection()->prepare(
            'INSERT INTO bonus_calc_lines
                (financial_year, sales_employee_id, month, stockist_id, product_id, product_name, pts, scheme, sec_qty, closing_stock, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
        )->execute([$year, $employeeId, $month, $stockistId, $productId, 'Test product', '70.00', '1+0', $sec, $closing]);
    }

    /**
     * Neha's Bonus Calc lines for the bonus-summary tests. Today is 2026-12-03,
     * so FY 2026-27 has completed months Apr to Nov.
     *
     * @param array<string, mixed> $fx
     */
    private function seedBonusFigures(array $fx): void
    {
        $e = $fx['employeeId'];
        $s = $fx['stockistId'];
        $a = $fx['productId'];
        $b = $fx['productIdB'];
        $this->insertBonusLine('2026-27', $e, 4, $s, $a, '10.00', '2.00');
        $this->insertBonusLine('2026-27', $e, 4, $s, $b, '5.00', '1.00');
        $this->insertBonusLine('2026-27', $e, 6, $s, $a, null, null);
        $this->insertBonusLine('2026-27', $e, 11, $s, $a, '3.50', '4.00');
        $this->insertBonusLine('2026-27', $e, 11, $s, $b, null, null);
        // Current month, a future month of this FY and the previous FY must not count.
        $this->insertBonusLine('2026-27', $e, 12, $s, $a, '100.00', '100.00');
        $this->insertBonusLine('2026-27', $e, 3, $s, $a, '50.00', '50.00');
        $this->insertBonusLine('2025-26', $e, 3, $s, $a, '999.00', '999.00');
    }

    /**
     * @param array<string, mixed> $body
     * @return list<int>
     */
    private function bonusMonthNumbers(array $body): array
    {
        return array_map(static fn (array $m): int => (int) $m['month'], $body['data']['months']);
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
