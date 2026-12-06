<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\MonthClock;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/**
 * End-to-end QA pass of the no-approval flow (6 Dec 2026), mobile and ERP
 * together, against the test database only: login, month, products, draft,
 * submit, resubmit, team, Bonus summary, notifications, App Administration,
 * Super Admin edit, removed routes and the Bonus Calc sheet with no day-15 lock.
 */
final class NoApprovalFlowQaTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        MonthClock::$fixedToday = null;
        parent::tearDown();
    }

    public function testMobileAndErpFlowEndToEnd(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seed();
        $phone = $fx['phone'];
        $h = $fx['headers'];
        $admin = $fx['admin'];
        $a = $fx['productA'];
        $b = $fx['productB'];
        $s = $fx['stockistId'];
        $e = $fx['employeeId'];

        // Month and products.
        $month = $phone->request('GET', '/api/mobile/v1/month', null, $h, false);
        self::assertSame(200, $month['status'], $month['raw']);
        self::assertSame('2026-11-01', $month['body']['data']['month']['monthStart']);
        self::assertNull($month['body']['data']['month']['submitDeadline']);
        self::assertTrue($month['body']['data']['month']['canSubmit']);
        $products = $phone->request('GET', '/api/mobile/v1/stockists/' . $s . '/products', null, $h, false);
        self::assertSame(200, $products['status'], $products['raw']);
        self::assertCount(2, $products['body']['data']['products']);
        foreach ($products['body']['data']['products'] as $row) {
            self::assertTrue($row['canEdit']);
            self::assertNull($row['entry']);
            self::assertArrayNotHasKey('comments', $row);
        }

        // Draft with one value is kept and never reaches Bonus Calc.
        $draft = $phone->request('PUT', '/api/mobile/v1/entries', ['stockistId' => $s, 'productId' => $b, 'secQty' => '3'], $h, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        self::assertSame('draft', $draft['body']['data']['entry']['status']);
        $draftId = (int) $draft['body']['data']['entry']['id'];
        self::assertNull($this->bonusLine($e, $b));

        // Submit needs both values.
        $missing = $phone->request('POST', '/api/mobile/v1/entries/submit', ['stockistId' => $s, 'productId' => $a, 'secQty' => '10'], $h, false);
        self::assertError($missing, 422, 'validation_failed');
        self::assertSame(['closingStock'], array_keys($missing['body']['error']['details']['fields']));
        $submit = $phone->request('POST', '/api/mobile/v1/entries/submit', ['stockistId' => $s, 'productId' => $a, 'secQty' => '10', 'closingStock' => '4'], $h, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entry = $submit['body']['data']['entry'];
        $entryId = (int) $entry['id'];
        self::assertSame('submitted', $entry['status']);
        self::assertTrue($entry['canEdit']);
        self::assertSame(['10.00', '4.00', null], $this->bonusLine($e, $a));
        self::assertSame(0, $this->notes($fx['managerUserId'], 'entry_submitted'));

        // Draft over a submitted product is refused; resubmit updates Bonus Calc.
        self::assertError($phone->request('PUT', '/api/mobile/v1/entries', ['stockistId' => $s, 'productId' => $a, 'secQty' => '1'], $h, false), 409, 'already_submitted');
        $resubmit = $phone->request('POST', '/api/mobile/v1/entries/submit', ['stockistId' => $s, 'productId' => $a, 'secQty' => '11', 'closingStock' => '4'], $h, false);
        self::assertSame(200, $resubmit['status'], $resubmit['raw']);
        self::assertSame($entryId, (int) $resubmit['body']['data']['entry']['id']);
        self::assertSame(['11.00', '4.00', null], $this->bonusLine($e, $a));

        // Manager: team list and read-only detail with draft values hidden.
        $manager = $this->fieldMobile('kiran.qa@example.test', $fx['managerOtp']);
        $team = $manager['client']->request('GET', '/api/mobile/v1/team', null, $manager['headers'], false);
        self::assertSame(200, $team['status'], $team['raw']);
        self::assertSame(['pending' => 1, 'submitted' => 1], $team['body']['data']['members'][0]['counts']);
        self::assertSame('pending', $team['body']['data']['members'][0]['status']);
        $detail = $manager['client']->request('GET', '/api/mobile/v1/team/' . $e, null, $manager['headers'], false);
        self::assertSame(200, $detail['status'], $detail['raw']);
        self::assertTrue($detail['body']['data']['readOnly']);
        $rows = [];
        foreach ($detail['body']['data']['stockists'][0]['products'] as $row) {
            self::assertFalse($row['canEdit']);
            self::assertArrayNotHasKey('comments', $row);
            $rows[(int) $row['id']] = $row;
        }
        self::assertSame('submitted', $rows[$a]['status']);
        self::assertSame('11.00', $rows[$a]['entry']['secQty']);
        self::assertFalse($rows[$a]['entry']['canEdit']);
        self::assertSame('pending', $rows[$b]['status']);
        self::assertNull($rows[$b]['entry']['secQty'], 'draft values are hidden from managers');

        // Bonus summary (employee) and bonus-months (manager on employee) read bonus_calc_lines.
        $summary = $phone->request('GET', '/api/mobile/v1/summary/bonus', null, $h, false);
        self::assertSame(200, $summary['status'], $summary['raw']);
        self::assertSame('11.00', $this->monthQty($summary['body']['data']['months'], 11));
        $months = $manager['client']->request('GET', '/api/mobile/v1/team/' . $e . '/bonus-months', null, $manager['headers'], false);
        self::assertSame(200, $months['status'], $months['raw']);
        self::assertSame('11.00', $this->monthQty($months['body']['data']['months'], 11));

        // ERP overview and detail match the phone and bonus_calc_lines.
        $overview = $admin->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        self::assertSame(200, $overview['status'], $overview['raw']);
        $row = $this->employeeRow($overview['body']['data']['employees'], $e);
        self::assertSame(['pending' => 1, 'submitted' => 1], $row['counts']);
        self::assertSame('pending', $row['status']);
        self::assertNotNull($this->employeeRow($admin->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=pending')['body']['data']['employees'], $e));
        self::assertNull($this->employeeRow($admin->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=submitted')['body']['data']['employees'], $e));
        $erp = $admin->request('GET', '/api/app/admin/employees/' . $e . '/months/2026-27/11');
        self::assertSame(200, $erp['status'], $erp['raw']);
        self::assertTrue($erp['body']['data']['canEdit']);
        self::assertSame(['total' => 2, 'pending' => 1, 'submitted' => 1], $erp['body']['data']['counts']);
        $items = [];
        foreach ($erp['body']['data']['stockists'][0]['products'] as $item) {
            self::assertArrayNotHasKey('comments', $item);
            $items[(int) $item['product']['id']] = $item;
        }
        self::assertSame('submitted', $items[$a]['status']);
        self::assertTrue($items[$a]['canEdit']);
        self::assertSame($this->bonusLine($e, $a)[0], $items[$a]['entry']['secQty']);
        self::assertSame($this->bonusLine($e, $a)[1], $items[$a]['entry']['closingStock']);
        self::assertSame('pending', $items[$b]['status']);
        self::assertFalse($items[$b]['canEdit']);
        self::assertNull($items[$b]['entry']['secQty']);

        $office = $this->signedInAs('admin', 'office.qa@example.test');
        $office->today = '2026-12-03';
        $officeDetail = $office->request('GET', '/api/app/admin/employees/' . $e . '/months/2026-27/11');
        self::assertSame(200, $officeDetail['status'], $officeDetail['raw']);
        self::assertFalse($officeDetail['body']['data']['canEdit']);
        foreach ($officeDetail['body']['data']['stockists'][0]['products'] as $item) {
            self::assertFalse($item['canEdit'], 'only Super Admin can edit');
        }

        // Super Admin PATCH: 422, 403, 404, 409, 200 changed true then false.
        $url = '/api/app/admin/entries/' . $entryId;
        self::assertError($admin->request('PATCH', $url, ['secQty' => '12']), 422, 'validation_failed');
        self::assertError($office->request('PATCH', $url, ['secQty' => '12', 'closingStock' => '5']), 403, 'forbidden');
        $byPhone = $phone->request('PATCH', $url, ['secQty' => '12', 'closingStock' => '5'], $h, false);
        self::assertSame(403, $byPhone['status'], $byPhone['raw']);
        self::assertError($admin->request('PATCH', '/api/app/admin/entries/999999', ['secQty' => '1', 'closingStock' => '1']), 404, 'not_found');
        self::assertError($admin->request('PATCH', '/api/app/admin/entries/' . $draftId, ['secQty' => '1', 'closingStock' => '1']), 409, 'not_submitted');
        $edit = $admin->request('PATCH', $url, ['secQty' => '12', 'closingStock' => '5']);
        self::assertSame(200, $edit['status'], $edit['raw']);
        self::assertTrue($edit['body']['data']['changed']);
        self::assertSame(['12.00', '5.00', null], $this->bonusLine($e, $a));
        $same = $admin->request('PATCH', $url, ['secQty' => '12.00', 'closingStock' => '5']);
        self::assertSame(200, $same['status'], $same['raw']);
        self::assertFalse($same['body']['data']['changed']);

        // Both phones list exactly one entry_edited_by_admin with the ids.
        foreach ([[$phone, $h], [$manager['client'], $manager['headers']]] as [$client, $headers]) {
            $list = $client->request('GET', '/api/mobile/v1/notifications', null, $headers, false);
            self::assertSame(200, $list['status'], $list['raw']);
            $found = array_values(array_filter($list['body']['data']['notifications'], static fn (array $n): bool => $n['type'] === 'entry_edited_by_admin'));
            self::assertCount(1, $found);
            $payload = $found[0]['payload'];
            self::assertSame([$entryId, $e, $s, $a], [$payload['entryId'], $payload['salesEmployeeId'], $payload['stockistId'], $payload['productId']]);
            self::assertSame(['secQty' => '11.00', 'closingStock' => '4.00'], $payload['old']);
            self::assertSame(['secQty' => '12.00', 'closingStock' => '5.00'], $payload['new']);
        }

        // Removed routes.
        $mh = $manager['headers'];
        $mc = $manager['client'];
        self::assertError($mc->request('POST', '/api/mobile/v1/entries/' . $entryId . '/approve', [], $mh, false), 404, 'not_found');
        self::assertError($mc->request('POST', '/api/mobile/v1/entries/' . $entryId . '/reject', ['comment' => 'x'], $mh, false), 404, 'not_found');
        self::assertError($mc->request('POST', '/api/mobile/v1/entries/bulk-approve', ['ids' => [$entryId]], $mh, false), 404, 'not_found');
        self::assertError($mc->request('GET', '/api/mobile/v1/entries/' . $entryId . '/comments', null, $mh, false), 404, 'not_found');
        self::assertError($mc->request('POST', '/api/mobile/v1/entries/' . $entryId . '/comments', ['body' => 'x'], $mh, false), 404, 'not_found');
        self::assertError($admin->request('GET', '/api/app/admin/queue'), 404, 'not_found');
        self::assertError($admin->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []), 404, 'not_found');
        self::assertError($admin->request('POST', '/api/app/admin/entries/' . $entryId . '/reject', ['comment' => 'x']), 404, 'not_found');
        self::assertError($admin->request('GET', '/api/app/admin/entries/' . $entryId . '/comments'), 404, 'not_found');
        self::assertError($admin->request('POST', '/api/app/admin/entries/' . $entryId . '/comments', ['body' => 'x']), 404, 'not_found');

        // Bonus Calc sheet after the 15th: saves (no 409 month_locked) and reaches the app entry.
        MonthClock::$fixedToday = '2026-12-20';
        $admin->today = '2026-12-20';
        $sheet = $admin->request('GET', '/api/bonus-calc/2026-27/' . $e . '/11');
        self::assertSame(200, $sheet['status'], $sheet['raw']);
        self::assertArrayNotHasKey('locked', $sheet['body']['data']);
        self::assertArrayNotHasKey('entryDeadline', $sheet['body']['data']);
        $saved = $admin->request('PUT', '/api/bonus-calc/2026-27/' . $e . '/11', [
            'lines' => [['stockistId' => $s, 'productId' => $a, 'secQty' => '13', 'extraQty' => '2', 'closingStock' => '6']],
        ]);
        self::assertSame(200, $saved['status'], $saved['raw']);
        self::assertSame(['13.00', '6.00', '2.00'], $this->bonusLine($e, $a));
        self::assertSame(1, $this->notes($fx['employeeUserId'], 'office_edit'));
        $phone->today = '2026-12-20';
        $after = $phone->request('GET', '/api/mobile/v1/stockists/' . $s . '/products', null, $h, false);
        $rowA = array_values(array_filter($after['body']['data']['products'], static fn (array $p): bool => (int) $p['id'] === $a))[0];
        self::assertSame('13.00', $rowA['entry']['secQty']);
        self::assertSame('submitted', $rowA['entry']['status']);
        self::assertTrue($rowA['canEdit'], 'the app stays open after the 15th');
        // October was closed on 16 Nov under the old rule; it now saves too.
        $october = $admin->request('PUT', '/api/bonus-calc/2026-27/' . $e . '/10', [
            'lines' => [['stockistId' => $s, 'productId' => $a, 'secQty' => '1', 'closingStock' => '1']],
        ]);
        self::assertSame(200, $october['status'], $october['raw']);
    }

    /** @return array<string, mixed> */
    private function seed(): array
    {
        $admin = $this->signedInAs('super_admin', 'qa.boss@example.test');
        $admin->today = '2026-12-03';
        $manager = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Kiran', 'lastName' => 'Qa', 'email' => 'kiran.qa@example.test', 'employeeCode' => 'ABM-QA', 'designation' => 'ABM',
        ]);
        self::assertSame(201, $manager['status'], $manager['raw']);
        $managerId = (int) $manager['body']['data']['employee']['id'];
        $employee = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Neha', 'lastName' => 'Qa', 'email' => 'neha.qa@example.test', 'employeeCode' => 'BO-QA', 'designation' => 'BO',
            'managers' => ['ABM' => $managerId],
        ]);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $employeeId = (int) $employee['body']['data']['employee']['id'];
        $pdo = Database::connection();
        $ids = [];
        foreach ([['QA Tablet', 'QA-T'], ['QA Syrup', 'QA-S']] as [$name, $code]) {
            $pdo->prepare(
                "INSERT INTO products (name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, created_at, updated_at)
                 VALUES (?, ?, '10x10', 100, 80, 70, '1+0', 70, '2026-04-01', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            )->execute([$name, $code]);
            $ids[] = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO stockists (name, code, assigned_employee_id, created_at, updated_at) VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
            ->execute(['QA Medico', 'STK-QA', $employeeId]);
        $stockistId = (int) $pdo->lastInsertId();
        $phone = $this->fieldMobile('neha.qa@example.test', $employee['body']['data']['employee']['oneTimePassword']);

        return [
            'admin' => $admin,
            'phone' => $phone['client'],
            'headers' => $phone['headers'],
            'employeeId' => $employeeId,
            'employeeUserId' => (int) $pdo->query("SELECT id FROM users WHERE email = 'neha.qa@example.test'")->fetchColumn(),
            'managerUserId' => (int) $pdo->query("SELECT id FROM users WHERE email = 'kiran.qa@example.test'")->fetchColumn(),
            'managerOtp' => $manager['body']['data']['employee']['oneTimePassword'],
            'stockistId' => $stockistId,
            'productA' => $ids[0],
            'productB' => $ids[1],
        ];
    }

    /** @return array{client: ApiClient, headers: array<string, string>} */
    private function fieldMobile(string $email, string $otp): array
    {
        $client = new ApiClient();
        $client->today = '2026-12-03';
        $login = $client->request('POST', '/api/mobile/v1/auth/login', ['email' => $email, 'password' => $otp, 'deviceName' => 'QA Phone'], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $headers = ['Authorization' => 'Bearer ' . $login['body']['data']['token']];
        $changed = $client->request('POST', '/api/mobile/v1/auth/change-password', ['currentPassword' => $otp, 'newPassword' => 'Qa-Field-Pass-2026'], $headers, false);
        self::assertSame(200, $changed['status'], $changed['raw']);

        return ['client' => $client, 'headers' => $headers];
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string}|null sec, closing, extra */
    private function bonusLine(int $employeeId, int $productId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT sec_qty, closing_stock, extra_qty FROM bonus_calc_lines WHERE sales_employee_id = ? AND product_id = ? AND month = 11');
        $stmt->execute([$employeeId, $productId]);
        $row = $stmt->fetch();

        return $row === false ? null : [$row['sec_qty'], $row['closing_stock'], $row['extra_qty']];
    }

    private function notes(int $userId, string $type): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND type = ?');
        $stmt->execute([$userId, $type]);

        return (int) $stmt->fetchColumn();
    }

    /** @param list<array<string, mixed>> $months */
    private function monthQty(array $months, int $month): ?string
    {
        foreach ($months as $row) {
            if ((int) $row['month'] === $month) {
                return $row['secQty'];
            }
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>|null
     */
    private function employeeRow(array $rows, int $employeeId): ?array
    {
        foreach ($rows as $row) {
            if ((int) $row['employeeId'] === $employeeId) {
                return $row;
            }
        }

        return null;
    }
}
