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
        self::assertArrayNotHasKey('canApprove', $data['month']);
        $row = $this->rowByEmployee($data['employees'] ?? [], $fx['employeeId']);
        self::assertNotNull($row);
        self::assertSame('pending', $row['status']);
        self::assertSame(['pending' => 1, 'submitted' => 1], $row['counts']);
        self::assertSame(2, $row['slotCount']);
        self::assertArrayNotHasKey('isLate', $row);
        self::assertArrayNotHasKey('isEscalated', $row);

        $detail = $fx['admin']->request(
            'GET',
            '/api/app/admin/employees/' . $fx['employeeId'] . '/months/2026-27/11',
        );
        self::assertSame(200, $detail['status'], $detail['raw']);
        self::assertTrue($detail['body']['data']['canEdit']);
        self::assertSame(['total' => 2, 'pending' => 1, 'submitted' => 1], $detail['body']['data']['counts']);
        self::assertArrayNotHasKey('canApproveEmployee', $detail['body']['data']);
        self::assertArrayNotHasKey('approveWindow', $detail['body']['data']);
        $stockists = $detail['body']['data']['stockists'] ?? [];
        self::assertCount(1, $stockists);
        $products = $stockists[0]['products'] ?? [];
        self::assertCount(2, $products);
        $statuses = array_column($products, 'status');
        self::assertContains('submitted', $statuses);
        self::assertContains('pending', $statuses);
        $submitted = $this->productByStatus($products, 'submitted');
        self::assertSame('12.00', $submitted['entry']['secQty'] ?? null);
        self::assertSame($entryId, (int) $submitted['entry']['id']);
        self::assertTrue($submitted['canEdit']);
        self::assertFalse($submitted['entry']['canEdit']);
        foreach (['canApprove', 'canReject', 'disabledReason', 'history', 'comments'] as $gone) {
            self::assertArrayNotHasKey($gone, $submitted);
        }
        $pending = $this->productByStatus($products, 'pending');
        self::assertFalse($pending['canEdit']);
        self::assertNull($pending['entry']);

        self::assertError($fx['admin']->request('POST', '/api/app/admin/entries/' . $entryId . '/approve', []), 404, 'not_found');
    }

    public function testOverviewPendingFilterAndOldStatusesMapToPendingOrSubmitted(): void
    {
        MonthClock::$fixedToday = '2026-12-08';
        $fx = $this->seedFieldGraph();
        $fx['admin']->today = '2026-12-08';
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];

        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '4',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $entryA = (int) $submit['body']['data']['entry']['id'];

        $overview = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        self::assertSame(200, $overview['status'], $overview['raw']);
        $counts = $overview['body']['data']['counts'] ?? [];
        self::assertSame(['employees', 'pending', 'submitted', 'slots', 'productPending', 'productSubmitted'], array_keys($counts));
        self::assertSame($counts['employees'], $counts['pending'] + $counts['submitted']);
        $row = $this->rowByEmployee($overview['body']['data']['employees'] ?? [], $fx['employeeId']);
        self::assertSame('pending', $row['status']);

        $pending = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=pending');
        self::assertNotNull($this->rowByEmployee($pending['body']['data']['employees'] ?? [], $fx['employeeId']));
        $submittedOnly = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=submitted');
        self::assertNull($this->rowByEmployee($submittedOnly['body']['data']['employees'] ?? [], $fx['employeeId']));

        $draft = $fx['client']->request('PUT', '/api/mobile/v1/entries', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
            'secQty' => '2',
            'closingStock' => '0',
        ], $headers, false);
        self::assertSame(200, $draft['status'], $draft['raw']);
        $afterDraft = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        $row = $this->rowByEmployee($afterDraft['body']['data']['employees'] ?? [], $fx['employeeId']);
        self::assertSame('pending', $row['status'], 'a draft is Pending');
        self::assertSame(['pending' => 1, 'submitted' => 1], $row['counts']);

        $submitB = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productIdB'],
        ], $headers, false);
        self::assertSame(200, $submitB['status'], $submitB['raw']);
        $entryB = (int) $submitB['body']['data']['entry']['id'];

        $bothSubmitted = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        $row = $this->rowByEmployee($bothSubmitted['body']['data']['employees'] ?? [], $fx['employeeId']);
        self::assertSame('submitted', $row['status']);
        $pendingGone = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=pending');
        self::assertNull($this->rowByEmployee($pendingGone['body']['data']['employees'] ?? [], $fx['employeeId']));
        $submittedFilter = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01&status=submitted');
        self::assertNotNull($this->rowByEmployee($submittedFilter['body']['data']['employees'] ?? [], $fx['employeeId']));

        // Rows left by the old approval flow: approved = Submitted, rejected with both figures = Submitted.
        $pdo = Database::connection();
        $pdo->prepare("UPDATE app_month_entries SET status = 'approved', approved_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$entryA]);
        $pdo->prepare("UPDATE app_month_entries SET status = 'rejected', rejected_at = UTC_TIMESTAMP(), reject_reason = 'Old' WHERE id = ?")->execute([$entryB]);
        $old = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        $row = $this->rowByEmployee($old['body']['data']['employees'] ?? [], $fx['employeeId']);
        self::assertSame('submitted', $row['status']);
        self::assertSame(['pending' => 0, 'submitted' => 2], $row['counts']);

        // A rejected row missing a figure is Pending.
        $pdo->prepare('UPDATE app_month_entries SET closing_stock = NULL WHERE id = ?')->execute([$entryB]);
        $partial = $fx['admin']->request('GET', '/api/app/admin/overview?monthStart=2026-11-01');
        $row = $this->rowByEmployee($partial['body']['data']['employees'] ?? [], $fx['employeeId']);
        self::assertSame('pending', $row['status']);
        $detail = $fx['admin']->request('GET', '/api/app/admin/employees/' . $fx['employeeId'] . '/months/2026-27/11');
        $products = $detail['body']['data']['stockists'][0]['products'];
        $pendingItem = $this->productByStatus($products, 'pending');
        self::assertSame($entryB, (int) $pendingItem['entry']['id']);
        self::assertNull($pendingItem['entry']['secQty'], 'pending figures are hidden');
        self::assertSame('draft', $pendingItem['entry']['status']);
        $approvedItem = $this->productByStatus($products, 'submitted');
        self::assertSame('submitted', $approvedItem['entry']['status']);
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
    public function testSuperAdminSameValueEditSyncsADivergedBonusCalcLineWithoutNotifyingOrAuditing(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedFieldGraph();
        $fx['client']->today = '2026-12-03';
        $headers = ['Authorization' => 'Bearer ' . $fx['token']];
        $submit = $fx['client']->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $fx['stockistId'],
            'productId' => $fx['productId'],
            'secQty' => '28',
            'closingStock' => '5',
        ], $headers, false);
        self::assertSame(200, $submit['status'], $submit['raw']);
        $id = (int) $submit['body']['data']['entry']['id'];

        $pdo = Database::connection();
        // Simulate an old pre-sync submit: the entry is 28/5 but Bonus Calc still has other figures.
        $pdo->prepare(
            'UPDATE bonus_calc_lines SET sec_qty = ?, extra_qty = ?, closing_stock = ?
             WHERE sales_employee_id = ? AND product_id = ? AND month = 11',
        )->execute(['159.00', '2.00', '98.00', $fx['employeeId'], $fx['productId']]);
        $pdo->prepare('UPDATE app_month_entries SET office_edited_at = ? WHERE id = ?')
            ->execute(['2026-11-20 10:00:00', $id]);
        $officeEditedAt = $pdo->prepare('SELECT office_edited_at FROM app_month_entries WHERE id = ?');
        $officeEditedAt->execute([$id]);
        $unchangedEditedAt = $officeEditedAt->fetchColumn();
        self::assertNotFalse($unchangedEditedAt);

        $employeeUserId = (int) $pdo->query("SELECT id FROM users WHERE email = 'neha.desai@example.test'")->fetchColumn();
        $managerUserId = (int) $pdo->query("SELECT id FROM users WHERE email = 'kiran.patel@example.test'")->fetchColumn();
        $notesBefore = (int) $pdo->query("SELECT COUNT(*) FROM app_notifications WHERE type = 'entry_edited_by_admin'")->fetchColumn();
        $auditBefore = (int) $pdo->query(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'app' AND action = 'admin_edit' AND target_id = {$id}",
        )->fetchColumn();
        $entryHistoryBefore = (int) $pdo->query(
            "SELECT COUNT(*) FROM entity_changes WHERE entity_type = 'app_month_entry' AND entity_id = {$id}",
        )->fetchColumn();

        $fx['admin']->today = '2026-12-03';
        $same = $fx['admin']->request('PATCH', '/api/app/admin/entries/' . $id, [
            'secQty' => '28',
            'closingStock' => '5',
        ]);
        self::assertSame(200, $same['status'], $same['raw']);
        self::assertFalse($same['body']['data']['changed']);
        self::assertSame('28.00', $same['body']['data']['entry']['secQty']);
        self::assertSame('5.00', $same['body']['data']['entry']['closingStock']);

        $line = $pdo->prepare(
            'SELECT sec_qty, extra_qty, closing_stock FROM bonus_calc_lines
             WHERE sales_employee_id = ? AND product_id = ? AND month = 11',
        );
        $line->execute([$fx['employeeId'], $fx['productId']]);
        $bonus = $line->fetch();
        self::assertSame('28.00', $bonus['sec_qty']);
        self::assertSame('5.00', $bonus['closing_stock']);
        self::assertSame('2.00', $bonus['extra_qty'], 'Extra Qty stays as the office left it');

        $entry = $pdo->prepare('SELECT sec_qty, closing_stock, office_edited_at FROM app_month_entries WHERE id = ?');
        $entry->execute([$id]);
        $row = $entry->fetch();
        self::assertSame('28.00', $row['sec_qty']);
        self::assertSame('5.00', $row['closing_stock']);
        self::assertSame($unchangedEditedAt, $row['office_edited_at']);

        self::assertSame($notesBefore, (int) $pdo->query("SELECT COUNT(*) FROM app_notifications WHERE type = 'entry_edited_by_admin'")->fetchColumn());
        self::assertSame(0, (int) $pdo->query(
            "SELECT COUNT(*) FROM app_notifications WHERE type = 'entry_edited_by_admin' AND user_id IN ({$employeeUserId}, {$managerUserId})",
        )->fetchColumn());
        self::assertSame($auditBefore, (int) $pdo->query(
            "SELECT COUNT(*) FROM audit_logs WHERE module = 'app' AND action = 'admin_edit' AND target_id = {$id}",
        )->fetchColumn());
        self::assertSame($entryHistoryBefore, (int) $pdo->query(
            "SELECT COUNT(*) FROM entity_changes WHERE entity_type = 'app_month_entry' AND entity_id = {$id}",
        )->fetchColumn());
    }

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
