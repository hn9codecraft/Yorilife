<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppNotificationRepository;
use App\Utils\HttpException;

/**
 * In-app notifications. The API returns a type (code/key) and a payload of
 * identifiers, not localised sentence text. The app will render EN/GU/HI.
 */
final class AppNotificationService
{
    public function __construct(
        private readonly AppNotificationRepository $records = new AppNotificationRepository(),
        private readonly PushNotificationService $push = new PushNotificationService(),
    ) {
    }

    /** @param array<string, mixed> $payload */
    public function notify(int $userId, string $type, array $payload = []): int
    {
        $now = UtcTime::now();
        $id = $this->records->insert($userId, $type, $payload, $now);
        $this->push->notifyUser($userId, $type, $payload);

        return $id;
    }

    /** @param list<int> $userIds */
    public function notifyMany(array $userIds, string $type, array $payload = []): void
    {
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            if ($userId > 0) {
                $this->notify($userId, $type, $payload);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public function list(array $user, array $query): array
    {
        $unread = isset($query['unread']) && (string) $query['unread'] === '1';
        $limit = isset($query['limit']) && is_numeric($query['limit']) ? (int) $query['limit'] : 50;
        $rows = $this->records->listForUser((int) $user['id'], $limit, $unread);

        return array_map($this->present(...), $rows);
    }

    public function markRead(array $user, int $id): array
    {
        $this->records->markRead((int) $user['id'], $id, UtcTime::now());

        return ['id' => $id, 'read' => true];
    }

    public function markAllRead(array $user): array
    {
        $count = $this->records->markAllRead((int) $user['id'], UtcTime::now());

        return ['read' => $count];
    }

    public function registerPushToken(array $user, array $input, ?int $apiTokenId = null): array
    {
        $errors = [];
        Input::onlyFields($input, ['token', 'platform', 'deviceName'], $errors);
        $token = is_string($input['token'] ?? null) ? trim($input['token']) : '';
        if ($token === '' || strlen($token) > 255) {
            $errors['token'] = 'Enter a push token.';
        }
        $platform = is_string($input['platform'] ?? null) ? strtolower(trim($input['platform'])) : 'unknown';
        if (!in_array($platform, ['ios', 'android', 'unknown'], true)) {
            $errors['platform'] = 'Platform must be ios, android or unknown.';
        }
        $deviceName = null;
        if (isset($input['deviceName']) && is_string($input['deviceName'])) {
            $deviceName = trim(preg_replace('/\s+/u', ' ', $input['deviceName']) ?? '') ?: null;
            if ($deviceName !== null && mb_strlen($deviceName) > 80) {
                $errors['deviceName'] = 'Device name must be 80 characters or fewer.';
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $id = $this->records->upsertPushToken((int) $user['id'], $token, $platform, $deviceName, $apiTokenId, UtcTime::now());

        return ['id' => $id, 'registered' => true];
    }

    public function forgetPushToken(array $user, array $input): array
    {
        $token = is_string($input['token'] ?? null) ? trim($input['token']) : '';
        if ($token === '') {
            throw HttpException::validation(['token' => 'Enter a push token.']);
        }
        $this->records->revokePushToken((int) $user['id'], $token, UtcTime::now());

        return ['revoked' => true];
    }

    /** @param array<string, mixed> $row */
    public function present(array $row): array
    {
        $payload = $row['payload'] ?? [];
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : [];
        }

        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'payload' => $payload,
            'read' => $row['read_at'] !== null,
            'readAt' => UtcTime::iso(isset($row['read_at']) && $row['read_at'] !== null ? (string) $row['read_at'] : null),
            'createdAt' => UtcTime::iso($row['created_at'] ?? null),
        ];
    }
}
