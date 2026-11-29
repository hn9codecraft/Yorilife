<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppNotificationRepository;

/**
 * Expo push plumbing. Tokens are stored and a send() hook exists, but v1
 * does not call Expo — it records a stub result so later we can flip this
 * on without changing callers.
 */
final class PushNotificationService
{
    public function __construct(private readonly AppNotificationRepository $records = new AppNotificationRepository())
    {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{attempted: int, stubbed: int}
     */
    public function notifyUser(int $userId, string $type, array $payload): array
    {
        $tokens = $this->records->activePushTokens($userId);
        foreach ($tokens as $row) {
            $this->send((string) $row['token'], (string) $row['platform'], $type, $payload);
        }

        return ['attempted' => count($tokens), 'stubbed' => count($tokens)];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, stubbed: bool, reason: string}
     */
    public function send(string $token, string $platform, string $type, array $payload): array
    {
        unset($token, $platform, $type, $payload);

        // Stub: no network call. Replace this with the Expo Push API later.
        return ['ok' => true, 'stubbed' => true, 'reason' => 'push_not_configured'];
    }
}
