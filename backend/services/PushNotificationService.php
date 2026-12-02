<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppNotificationRepository;

/**
 * Sends one Expo push per active device, unless the person muted that
 * category or push is not configured. Failures never remove the in-app row.
 */
final class PushNotificationService
{
    public function __construct(
        private readonly AppNotificationRepository $records = new AppNotificationRepository(),
        private readonly ExpoPushClient $expo = new ExpoPushClient(),
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{configured: bool, attempted: int, delivered: int, muted: bool}
     */
    public function notifyUser(int $userId, string $type, array $payload): array
    {
        $category = NotificationCatalog::category($type);
        if (!$this->records->pushEnabled($userId, $category)) {
            return ['configured' => ExpoPushClient::enabled(), 'attempted' => 0, 'delivered' => 0, 'muted' => true];
        }

        $tokens = $this->records->activePushTokens($userId);
        if ($tokens === []) {
            return ['configured' => ExpoPushClient::enabled(), 'attempted' => 0, 'delivered' => 0, 'muted' => false];
        }

        $copy = NotificationCatalog::pushCopy($type, $payload);
        $messages = [];
        foreach ($tokens as $row) {
            $token = (string) $row['token'];
            if (!self::looksLikeExpoToken($token)) {
                continue;
            }
            $messages[] = [
                'to' => $token,
                'title' => $copy['title'],
                'body' => $copy['body'],
                'sound' => 'default',
                'priority' => 'high',
                'data' => [
                    'type' => $type,
                    'payload' => $payload,
                ],
            ];
        }

        try {
            $result = $this->expo->send($messages);
        } catch (\Throwable) {
            return ['configured' => ExpoPushClient::enabled(), 'attempted' => count($messages), 'delivered' => 0, 'muted' => false];
        }

        if ($result['droppedTokens'] !== []) {
            $this->records->revokePushTokens($userId, $result['droppedTokens'], UtcTime::now());
        }

        return [
            'configured' => $result['configured'],
            'attempted' => $result['attempted'],
            'delivered' => $result['delivered'],
            'muted' => false,
        ];
    }

    public static function looksLikeExpoToken(string $token): bool
    {
        return str_starts_with($token, 'ExponentPushToken[') || str_starts_with($token, 'ExpoPushToken[');
    }
}
