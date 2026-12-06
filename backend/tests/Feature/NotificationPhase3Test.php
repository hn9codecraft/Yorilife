<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\AppNotificationService;
use App\Services\AnnouncementService;
use App\Services\ExpoPushClient;
use App\Services\MonthClock;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;

/**
 * Phase 3: who is told what. There is no approval step and no deadline job any
 * more, so a submit sends no approval, reminder or escalation notice; old rows
 * of those types stay readable.
 */
final class NotificationPhase3Test extends FeatureTestCase
{
    protected function tearDown(): void
    {
        MonthClock::$fixedToday = null;
        ExpoPushClient::$transport = null;
        unset($_ENV['EXPO_PUSH_ENABLED']);
        putenv('EXPO_PUSH_ENABLED');
        parent::tearDown();
    }

    public function testSubmitSendsNoApprovalReminderOrEscalationNotices(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $fx = $this->seedPair();
        $retired = [
            'entry_submitted', 'entry_approved', 'entry_rejected', 'entry_escalated', 'entry_escalated_manager',
            'reminder_day3', 'reminder_day5', 'missed_submit', 'month_locked',
        ];
        $placeholders = implode(',', array_fill(0, count($retired), '?'));
        $stmt = Database::connection()->prepare("SELECT COUNT(*) FROM app_notifications WHERE type IN ({$placeholders})");
        $stmt->execute($retired);
        self::assertSame(0, (int) $stmt->fetchColumn(), 'no retired notice type is created');
        self::assertSame(0, $this->countNotes($fx['managerUserId'], 'entry_submitted'));
        self::assertSame(0, $this->countNotes($fx['adminId'], 'entry_submitted'));
        self::assertSame(0, $this->countNotes($fx['openUserId'], 'reminder_day3'));
        self::assertSame(0, $this->countNotes($fx['doneUserId'], 'entry_approved'));

        $line = Database::connection()->prepare('SELECT COUNT(*) FROM bonus_calc_lines WHERE sales_employee_id = ? AND month = 11');
        $line->execute([$fx['doneEmployeeId']]);
        self::assertSame(1, (int) $line->fetchColumn(), 'the submit went straight to Bonus Calc');
    }

    public function testMutedPushStillStoresTheInAppRow(): void
    {
        $userId = $this->createUser('push.mute@example.test', 'field_staff');
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO app_push_tokens (user_id, token, platform, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())',
        )->execute([$userId, 'ExponentPushToken[phase3mute]', 'android']);

        $_ENV['EXPO_PUSH_ENABLED'] = 'true';
        $sent = [];
        ExpoPushClient::$transport = static function (array $messages) use (&$sent): array {
            $sent[] = $messages;

            return ['status' => 200, 'body' => json_encode(['data' => [['status' => 'ok', 'id' => 't']]], JSON_THROW_ON_ERROR)];
        };

        $service = new AppNotificationService();
        $first = $service->notify($userId, 'entry_edited_by_admin', ['entryId' => 1]);
        self::assertGreaterThan(0, $first);
        self::assertCount(1, $sent);
        self::assertSame('ExponentPushToken[phase3mute]', $sent[0][0]['to']);

        $service->savePreference(['id' => $userId], ['category' => 'entries', 'pushEnabled' => false]);
        $second = $service->notify($userId, 'entry_comment', ['entryId' => 1, 'commentId' => 2]);
        self::assertGreaterThan(0, $second);
        self::assertCount(1, $sent, 'a muted category is not pushed');
        self::assertSame(2, $this->countNotes($userId, 'entry_edited_by_admin') + $this->countNotes($userId, 'entry_comment'));

        $again = $service->notify($userId, 'entry_edited_by_admin', ['entryId' => 9], 'entry_edited_by_admin:test');
        $duplicate = $service->notify($userId, 'entry_edited_by_admin', ['entryId' => 9], 'entry_edited_by_admin:test');
        self::assertGreaterThan(0, $again);
        self::assertSame(0, $duplicate);
        self::assertSame(2, $this->countNotes($userId, 'entry_edited_by_admin'));
        self::assertCount(1, $sent, 'a muted duplicate is not pushed either');
    }

    public function testAdminEditNoticeReachesThePhoneAndOldOfficeNoticesStayReadable(): void
    {
        MonthClock::$fixedToday = '2026-12-03';
        $admin = $this->signedInAs('super_admin', 'bell.boss@example.test');
        $admin->today = '2026-12-03';
        $employee = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Lata',
            'lastName' => 'Shah',
            'email' => 'lata.shah@example.test',
            'employeeCode' => 'BO-BELL',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $employeeId = (int) $employee['body']['data']['employee']['id'];
        $otp = $employee['body']['data']['employee']['oneTimePassword'];
        $productId = $this->insertProduct('Bell Tablet', 'BELL-T');
        $stockistId = $this->insertStockist($employeeId, 'Bell Medico', 'STK-BELL');

        $phone = new ApiClient();
        $phone->today = '2026-12-03';
        $login = $phone->request('POST', '/api/mobile/v1/auth/login', [
            'email' => 'lata.shah@example.test',
            'password' => $otp,
            'deviceName' => 'Bell Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $token = $login['body']['data']['token'];
        $userId = (int) $login['body']['data']['user']['id'];
        $headers = ['Authorization' => 'Bearer ' . $token];
        $phone->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'Field-Staff-Pass-26',
        ], $headers, false);
        $submitted = $phone->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $stockistId,
            'productId' => $productId,
            'secQty' => '4',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);
        $entryId = (int) $submitted['body']['data']['entry']['id'];

        $bell = $admin->request('GET', '/api/notifications');
        self::assertSame(200, $bell['status'], $bell['raw']);
        $types = array_column($bell['body']['data']['notifications'], 'type');
        self::assertNotContains('entry_submitted', $types, 'no "waiting for approval" notice any more');
        self::assertNotContains('reminder_day3', $types);

        $admin->today = '2026-12-20';
        MonthClock::$fixedToday = '2026-12-20';
        $edited = $admin->request('PATCH', '/api/app/admin/entries/' . $entryId, [
            'secQty' => '5',
            'closingStock' => '1',
        ]);
        self::assertSame(200, $edited['status'], $edited['raw']);
        $note = $this->payload($userId, 'entry_edited_by_admin');
        self::assertSame($entryId, $note['entryId']);
        self::assertSame(['secQty' => '4.00', 'closingStock' => '1.00'], $note['old']);
        self::assertSame(['secQty' => '5.00', 'closingStock' => '1.00'], $note['new']);
        self::assertSame('Bell Tablet', $note['productName']);
        self::assertSame('Bell Medico', $note['stockistName']);

        $id = (int) Database::connection()->query(
            "SELECT id FROM app_notifications WHERE user_id = {$userId} AND type = 'entry_edited_by_admin' ORDER BY id DESC LIMIT 1",
        )->fetchColumn();
        $read = $phone->request('POST', '/api/mobile/v1/notifications/' . $id . '/read', [], $headers, false);
        self::assertSame(200, $read['status'], $read['raw']);
        $list = $phone->request('GET', '/api/mobile/v1/notifications?unread=1', null, $headers, false);
        self::assertSame(200, $list['status'], $list['raw']);
        self::assertSame(0, $list['body']['data']['unreadCount']);

        // A notice left by the old approval flow is still listed and can be marked read.
        $bossId = (int) Database::connection()->query("SELECT id FROM users WHERE email = 'bell.boss@example.test'")->fetchColumn();
        Database::connection()->prepare(
            "INSERT INTO app_notifications (user_id, type, payload, created_at) VALUES (?, 'entry_submitted', ?, UTC_TIMESTAMP())",
        )->execute([$bossId, json_encode(['entryId' => $entryId], JSON_THROW_ON_ERROR)]);
        $officeId = (int) Database::connection()->lastInsertId();
        $oldBell = $admin->request('GET', '/api/notifications');
        self::assertContains($officeId, array_column($oldBell['body']['data']['notifications'], 'id'));
        $marked = $admin->request('POST', '/api/notifications/' . $officeId . '/read', []);
        self::assertSame(200, $marked['status'], $marked['raw']);
        $after = $admin->request('GET', '/api/notifications?unread=1');
        $still = array_column($after['body']['data']['notifications'], 'id');
        self::assertNotContains($officeId, $still);

        $prefs = $phone->request('PUT', '/api/mobile/v1/notification-preferences', [
            'category' => 'entries',
            'pushEnabled' => false,
        ], $headers, false);
        self::assertSame(200, $prefs['status'], $prefs['raw']);
        self::assertFalse($prefs['body']['data']['pushEnabled']);
        $listed = $phone->request('GET', '/api/mobile/v1/notification-preferences', null, $headers, false);
        $entries = null;
        foreach ($listed['body']['data']['preferences'] as $row) {
            if ($row['category'] === 'entries') {
                $entries = $row['pushEnabled'];
            }
        }
        self::assertFalse($entries);

        $phone->request('POST', '/api/mobile/v1/push-tokens', [
            'token' => 'ExponentPushToken[bellphone]',
            'platform' => 'android',
            'deviceName' => 'Bell Phone',
        ], $headers, false);
        $phone->request('POST', '/api/mobile/v1/auth/logout', [], $headers, false);
        $active = Database::connection()->query(
            "SELECT COUNT(*) FROM app_push_tokens WHERE token = 'ExponentPushToken[bellphone]' AND revoked_at IS NULL",
        )->fetchColumn();
        self::assertSame(0, (int) $active);
    }

    public function testAnnouncementAndPasswordResetNotifyOnce(): void
    {
        $admin = $this->signedInAs('super_admin', 'note.boss@example.test');
        $employee = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Rina',
            'lastName' => 'Joshi',
            'email' => 'rina.joshi@example.test',
            'employeeCode' => 'BO-NOTE',
            'designation' => 'BO',
        ]);
        self::assertSame(201, $employee['status'], $employee['raw']);
        $userId = (int) Database::connection()->query("SELECT id FROM users WHERE email = 'rina.joshi@example.test'")->fetchColumn();

        $created = $admin->request('POST', '/api/announcements', [
            'title' => 'December collection',
            'bodyHtml' => '<p>Please read this notice.</p>',
            'audienceAll' => true,
        ]);
        self::assertSame(201, $created['status'], $created['raw']);
        $id = (int) $created['body']['data']['announcement']['id'];
        $published = $admin->request('POST', "/api/announcements/{$id}/publish", []);
        self::assertSame(200, $published['status'], $published['raw']);
        self::assertSame(1, $this->countNotes($userId, 'announcement_published'));
        $payload = $this->payload($userId, 'announcement_published');
        self::assertSame($id, $payload['announcementId']);
        self::assertSame('December collection', $payload['title']);

        (new AnnouncementService())->tick();
        (new AnnouncementService())->tick();
        self::assertSame(1, $this->countNotes($userId, 'announcement_published'));

        $scheduled = $admin->request('POST', '/api/announcements', [
            'title' => 'Scheduled notice',
            'bodyHtml' => '<p>Later today.</p>',
            'audienceAll' => true,
        ]);
        $scheduledId = (int) $scheduled['body']['data']['announcement']['id'];
        $future = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
        $admin->request('POST', "/api/announcements/{$scheduledId}/publish", ['publishAt' => $future]);
        self::assertSame(1, $this->countNotes($userId, 'announcement_published'));
        Database::connection()->prepare('UPDATE announcements SET publish_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$scheduledId]);
        $tick = (new AnnouncementService())->tick();
        self::assertContains($scheduledId, $tick['published']);
        self::assertSame(2, $this->countNotes($userId, 'announcement_published'));
        (new AnnouncementService())->tick();
        self::assertSame(2, $this->countNotes($userId, 'announcement_published'));

        $forgot = (new ApiClient())->request('POST', '/api/mobile/v1/auth/forgot-password', [
            'email' => 'rina.joshi@example.test',
        ], [], false);
        self::assertSame(200, $forgot['status'], $forgot['raw']);
        $requestId = (int) Database::connection()->query(
            "SELECT id FROM app_password_reset_requests WHERE email = 'rina.joshi@example.test' ORDER BY id DESC LIMIT 1",
        )->fetchColumn();
        $done = $admin->request('POST', '/api/app/admin/reset-requests/' . $requestId . '/complete', []);
        self::assertSame(200, $done['status']);
        $reset = $this->payload($userId, 'password_reset_completed');
        self::assertArrayNotHasKey('oneTimePassword', $reset);
        self::assertArrayNotHasKey('password', $reset);
        self::assertSame(1, $this->countNotes($userId, 'password_reset_completed'));
    }

    /** @return array<string, int> */
    private function seedPair(): array
    {
        $admin = $this->signedInAs('super_admin', 'deadline.boss@example.test');
        $admin->today = '2026-12-03';
        $manager = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Kiran',
            'lastName' => 'Patel',
            'email' => 'kiran.deadline@example.test',
            'employeeCode' => 'ABM-DL',
            'designation' => 'ABM',
        ]);
        self::assertSame(201, $manager['status'], $manager['raw']);
        $managerId = (int) $manager['body']['data']['employee']['id'];

        $open = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Neha',
            'lastName' => 'Open',
            'email' => 'neha.open@example.test',
            'employeeCode' => 'BO-OPEN',
            'designation' => 'BO',
            'managers' => ['ABM' => $managerId],
        ]);
        self::assertSame(201, $open['status'], $open['raw']);
        $openId = (int) $open['body']['data']['employee']['id'];

        $done = $admin->request('POST', '/api/sales-employees', [
            'firstName' => 'Neha',
            'lastName' => 'Done',
            'email' => 'neha.done@example.test',
            'employeeCode' => 'BO-DONE',
            'designation' => 'BO',
            'managers' => ['ABM' => $managerId],
        ]);
        self::assertSame(201, $done['status'], $done['raw']);
        $doneId = (int) $done['body']['data']['employee']['id'];

        $productId = $this->insertProduct('Open Tablet', 'OPEN-T');
        $this->insertStockist($openId, 'Open Medico', 'STK-OPEN');
        $doneStockist = $this->insertStockist($doneId, 'Done Medico', 'STK-DONE');

        $this->submitAs($done['body']['data']['employee']['oneTimePassword'], 'neha.done@example.test', $doneStockist, $productId);

        return [
            'adminId' => (int) Database::connection()->query("SELECT id FROM users WHERE email = 'deadline.boss@example.test'")->fetchColumn(),
            'managerUserId' => (int) Database::connection()->query("SELECT id FROM users WHERE email = 'kiran.deadline@example.test'")->fetchColumn(),
            'openUserId' => (int) Database::connection()->query("SELECT id FROM users WHERE email = 'neha.open@example.test'")->fetchColumn(),
            'doneUserId' => (int) Database::connection()->query("SELECT id FROM users WHERE email = 'neha.done@example.test'")->fetchColumn(),
            'openEmployeeId' => $openId,
            'doneEmployeeId' => $doneId,
            'managerId' => $managerId,
        ];
    }

    private function submitAs(string $otp, string $email, int $stockistId, int $productId): void
    {
        $phone = new ApiClient();
        $phone->today = '2026-12-03';
        $login = $phone->request('POST', '/api/mobile/v1/auth/login', [
            'email' => $email,
            'password' => $otp,
            'deviceName' => 'Deadline Phone',
        ], [], false);
        self::assertSame(200, $login['status'], $login['raw']);
        $headers = ['Authorization' => 'Bearer ' . $login['body']['data']['token']];
        $phone->request('POST', '/api/mobile/v1/auth/change-password', [
            'currentPassword' => $otp,
            'newPassword' => 'Field-Staff-Pass-26',
        ], $headers, false);
        $submitted = $phone->request('POST', '/api/mobile/v1/entries/submit', [
            'stockistId' => $stockistId,
            'productId' => $productId,
            'secQty' => '2',
            'closingStock' => '1',
        ], $headers, false);
        self::assertSame(200, $submitted['status'], $submitted['raw']);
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

    private function countNotes(int $userId, string $type): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM app_notifications WHERE user_id = ? AND type = ?');
        $stmt->execute([$userId, $type]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed> */
    private function payload(int $userId, string $type): array
    {
        $stmt = Database::connection()->prepare('SELECT payload FROM app_notifications WHERE user_id = ? AND type = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$userId, $type]);
        $raw = $stmt->fetchColumn();
        self::assertIsString($raw);
        $decoded = json_decode($raw, true);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
