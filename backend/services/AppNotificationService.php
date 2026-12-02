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

    /**
     * Stores the in-app row, then tries push. A repeated dedupe key is a no-op
     * (no second row, no second push). Push errors never undo the row.
     *
     * @param array<string, mixed> $payload
     */
    public function notify(int $userId, string $type, array $payload = [], ?string $dedupeKey = null): int
    {
        if ($userId < 1) {
            return 0;
        }
        if ($dedupeKey !== null && $dedupeKey !== '' && $this->records->existsDedupe($userId, $dedupeKey)) {
            return 0;
        }
        $now = UtcTime::now();
        try {
            $id = $this->records->insert($userId, $type, $payload, $now, $dedupeKey !== '' ? $dedupeKey : null);
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return 0;
            }
            throw $e;
        }
        try {
            $this->push->notifyUser($userId, $type, $payload);
        } catch (\Throwable) {
            // The in-app row is the record of the event. Push is best-effort.
        }

        return $id;
    }

    /**
     * @param list<int> $userIds
     * @param array<string, mixed> $payload
     */
    public function notifyMany(array $userIds, string $type, array $payload = [], ?string $dedupeKey = null): void
    {
        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            if ($userId > 0) {
                $this->notify($userId, $type, $payload, $dedupeKey);
            }
        }
    }

    /**
     * @param list<string>|null $types
     * @return list<array<string, mixed>>
     */
    public function list(array $user, array $query, ?array $types = null): array
    {
        $unread = isset($query['unread']) && (string) $query['unread'] === '1';
        $limit = isset($query['limit']) && is_numeric($query['limit']) ? (int) $query['limit'] : 50;
        $rows = $this->records->listForUser((int) $user['id'], $limit, $unread, $types);

        return array_map($this->present(...), $rows);
    }

    /** @param list<string>|null $types */
    public function unreadCount(array $user, ?array $types = null): int
    {
        return $this->records->unreadCount((int) $user['id'], $types);
    }

    public function markRead(array $user, int $id): array
    {
        $this->records->markRead((int) $user['id'], $id, UtcTime::now());

        return ['id' => $id, 'read' => true];
    }

    /** @param list<string>|null $types */
    public function markAllRead(array $user, ?array $types = null): array
    {
        $count = $this->records->markAllRead((int) $user['id'], UtcTime::now(), $types);

        return ['read' => $count];
    }

    /** @return list<array{category: string, pushEnabled: bool}> */
    public function preferences(array $user): array
    {
        $muted = [];
        foreach ($this->records->preferences((int) $user['id']) as $row) {
            if ((int) $row['push_enabled'] !== 1) {
                $muted[(string) $row['category']] = true;
            }
        }
        $out = [];
        foreach (array_keys(NotificationCatalog::CATEGORIES) as $category) {
            $out[] = ['category' => $category, 'pushEnabled' => !isset($muted[$category])];
        }

        return $out;
    }

    /** @param array<string, mixed> $input */
    public function savePreference(array $user, array $input): array
    {
        $errors = [];
        Input::onlyFields($input, ['category', 'pushEnabled'], $errors);
        $category = is_string($input['category'] ?? null) ? $input['category'] : '';
        if (!isset(NotificationCatalog::CATEGORIES[$category])) {
            $errors['category'] = 'Choose a notification category.';
        }
        if (!is_bool($input['pushEnabled'] ?? null)) {
            $errors['pushEnabled'] = 'Choose whether push is on.';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $this->records->savePreference((int) $user['id'], $category, (bool) $input['pushEnabled'], UtcTime::now());

        return ['category' => $category, 'pushEnabled' => (bool) $input['pushEnabled']];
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
