<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ExpoPushClient;
use App\Services\NotificationCatalog;
use PHPUnit\Framework\TestCase;

final class NotificationDeliveryTest extends TestCase
{
    protected function tearDown(): void
    {
        ExpoPushClient::$transport = null;
        unset($_ENV['EXPO_PUSH_ENABLED'], $_ENV['EXPO_ACCESS_TOKEN']);
        putenv('EXPO_PUSH_ENABLED');
        putenv('EXPO_ACCESS_TOKEN');
        parent::tearDown();
    }

    public function testPushStaysOffUntilItIsConfigured(): void
    {
        unset($_ENV['EXPO_PUSH_ENABLED']);
        $called = false;
        ExpoPushClient::$transport = static function () use (&$called): array {
            $called = true;

            return ['status' => 200, 'body' => '{"data":[]}'];
        };
        $result = (new ExpoPushClient())->send([['to' => 'ExponentPushToken[abc]', 'body' => 'Hi']]);
        self::assertFalse($result['configured']);
        self::assertFalse($called);
        self::assertSame(['push_not_configured'], $result['errors']);
    }

    public function testADeadDeviceTokenIsReportedAndAGoodTicketCounts(): void
    {
        $_ENV['EXPO_PUSH_ENABLED'] = 'true';
        ExpoPushClient::$transport = static function (array $messages): array {
            TestCase::assertSame('ExponentPushToken[live]', $messages[0]['to']);
            TestCase::assertArrayNotHasKey('password', $messages[0]);

            return [
                'status' => 200,
                'body' => json_encode([
                    'data' => [
                        ['status' => 'ok', 'id' => 'ticket-1'],
                        ['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']],
                    ],
                ], JSON_THROW_ON_ERROR),
            ];
        };
        $result = (new ExpoPushClient())->send([
            ['to' => 'ExponentPushToken[live]', 'title' => 'Yorilife Team', 'body' => 'An entry was approved.'],
            ['to' => 'ExponentPushToken[dead]', 'title' => 'Yorilife Team', 'body' => 'An entry was approved.'],
        ]);
        self::assertTrue($result['configured']);
        self::assertSame(2, $result['attempted']);
        self::assertSame(1, $result['delivered']);
        self::assertSame(['ExponentPushToken[dead]'], $result['droppedTokens']);
    }

    public function testRejectionPushNamesTheResubmitDateAndNeverAPassword(): void
    {
        $copy = NotificationCatalog::pushCopy('entry_rejected', ['resubmitUntil' => '2026-12-15']);
        self::assertStringContainsString('2026-12-15', $copy['body']);
        self::assertStringNotContainsString('password', strtolower($copy['body']));
        $reset = NotificationCatalog::pushCopy('password_reset_completed', []);
        self::assertStringNotContainsString('oneTime', $reset['body']);
        $comment = NotificationCatalog::pushCopy('entry_comment', [
            'authorName' => 'Kiran Patel',
            'productName' => 'Yori Syrup',
            'snippet' => 'Please check the closing stock once more.',
        ]);
        self::assertStringContainsString('Kiran Patel', $comment['body']);
        self::assertStringContainsString('Yori Syrup', $comment['body']);
        self::assertStringContainsString('closing stock', $comment['body']);
        self::assertSame('entries', NotificationCatalog::category('entry_approved'));
        self::assertSame('deadlines', NotificationCatalog::category('month_locked'));
        self::assertContains('entry_submitted', NotificationCatalog::ERP_TYPES);
        self::assertNotContains('reminder_day3', NotificationCatalog::ERP_TYPES);
    }
}
