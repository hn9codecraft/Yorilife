<?php

declare(strict_types=1);

namespace App\Repositories;

final class AppNotificationRepository extends Repository
{
    public function insert(int $userId, string $type, array $payload, string $now): int
    {
        return $this->insertRow('app_notifications', [
            'user_id' => $userId,
            'type' => $type,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function listForUser(int $userId, int $limit = 50, bool $unreadOnly = false): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT id, user_id, type, payload, read_at, created_at
                FROM app_notifications WHERE user_id = ?';
        $params = [$userId];
        if ($unreadOnly) {
            $sql .= ' AND read_at IS NULL';
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;

        return $this->many($sql, $params);
    }

    public function markRead(int $userId, int $id, string $now): bool
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE app_notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL',
        );
        $stmt->execute([$now, $id, $userId]);

        return $stmt->rowCount() > 0;
    }

    public function markAllRead(int $userId, string $now): int
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE app_notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL',
        );
        $stmt->execute([$now, $userId]);

        return $stmt->rowCount();
    }

    public function upsertPushToken(int $userId, string $token, string $platform, ?string $deviceName, ?int $apiTokenId, string $now): int
    {
        $existing = $this->one('SELECT id, user_id FROM app_push_tokens WHERE token = ?', [$token]);
        if ($existing !== null) {
            $this->updateRow('app_push_tokens', (int) $existing['id'], [
                'user_id' => $userId,
                'platform' => $platform,
                'device_name' => $deviceName,
                'api_token_id' => $apiTokenId,
                'last_seen_at' => $now,
                'revoked_at' => null,
            ]);

            return (int) $existing['id'];
        }

        return $this->insertRow('app_push_tokens', [
            'user_id' => $userId,
            'token' => $token,
            'platform' => $platform,
            'device_name' => $deviceName,
            'api_token_id' => $apiTokenId,
            'last_seen_at' => $now,
            'created_at' => $now,
        ]);
    }

    public function revokePushToken(int $userId, string $token, string $now): bool
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE app_push_tokens SET revoked_at = ? WHERE token = ? AND user_id = ? AND revoked_at IS NULL',
        );
        $stmt->execute([$now, $token, $userId]);

        return $stmt->rowCount() > 0;
    }

    /** @return list<array<string, mixed>> */
    public function activePushTokens(int $userId): array
    {
        return $this->many(
            'SELECT id, token, platform, device_name FROM app_push_tokens
             WHERE user_id = ? AND revoked_at IS NULL',
            [$userId],
        );
    }

    public function revokePushTokensForUser(int $userId, string $now): int
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE app_push_tokens SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL',
        );
        $stmt->execute([$now, $userId]);

        return $stmt->rowCount();
    }

    public function insertResetRequest(string $email, ?int $userId, ?string $ip, string $now): int
    {
        return $this->insertRow('app_password_reset_requests', [
            'email' => $email,
            'user_id' => $userId,
            'status' => 'pending',
            'requested_ip' => $ip,
            'created_at' => $now,
        ]);
    }

    public function findResetRequest(int $id): ?array
    {
        return $this->one('SELECT * FROM app_password_reset_requests WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function pendingResetRequests(): array
    {
        return $this->listResetRequests('pending');
    }

    /** @return list<array<string, mixed>> */
    public function listResetRequests(?string $status = null): array
    {
        $sql = "SELECT r.*, u.name AS user_name, u.sales_employee_id,
                       TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))) AS employee_name
                FROM app_password_reset_requests r
                LEFT JOIN users u ON u.id = r.user_id
                LEFT JOIN sales_employees e ON e.id = u.sales_employee_id
                WHERE 1 = 1";
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'all') {
            $sql .= ' AND r.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY r.id DESC';

        return $this->many($sql, $params);
    }

    public function completeResetRequest(int $id, int $actorId, string $now): void
    {
        $this->updateRow('app_password_reset_requests', $id, [
            'status' => 'completed',
            'completed_at' => $now,
            'completed_by' => $actorId,
        ]);
    }
}
