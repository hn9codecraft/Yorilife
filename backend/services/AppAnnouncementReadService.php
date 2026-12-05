<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Utils\HttpException;

/**
 * Read-only published announcements for the app.
 *
 * Company-wide posts are visible to every app login. A post that names an
 * ERP user, or an employee-list person whose email matches an app login,
 * is visible to that login. Publishing copies the matching app user onto
 * the recipient list so the phone and the notification bell stay in step.
 */
final class AppAnnouncementReadService
{
    /** @return list<array<string, mixed>> */
    public function list(array $user): array
    {
        $now = UtcTime::now();
        $stmt = Database::connection()->prepare(
            "SELECT a.id, a.title, a.body_text, a.type, a.priority, a.is_pinned, a.published_at, a.expires_at
             FROM announcements a
             WHERE a.deleted_at IS NULL AND a.status = 'published'
               AND (a.expires_at IS NULL OR a.expires_at > ?)
               AND (
                    a.audience_all = 1
                    OR EXISTS (
                        SELECT 1 FROM announcement_recipients r
                        WHERE r.announcement_id = a.id AND r.recipient_type = 'user' AND r.recipient_id = ?
                    )
               )
             ORDER BY a.is_pinned DESC, a.published_at DESC, a.id DESC",
        );
        $stmt->execute([$now, (int) $user['id']]);
        $rows = $stmt->fetchAll() ?: [];

        return array_map($this->present(...), $rows);
    }

    public function detail(array $user, int $id): array
    {
        foreach ($this->list($user) as $row) {
            if ($row['id'] === $id) {
                $full = Database::connection()->prepare(
                    'SELECT id, title, body_html, body_text, type, priority, is_pinned, published_at, expires_at
                     FROM announcements WHERE id = ?',
                );
                $full->execute([$id]);
                $record = $full->fetch() ?: null;
                if ($record === false || $record === null) {
                    break;
                }

                return $this->present($record, true);
            }
        }

        throw HttpException::notFound('Announcement not found.');
    }

    /** @param array<string, mixed> $row */
    private function present(array $row, bool $full = false): array
    {
        $item = [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'type' => $row['type'],
            'priority' => $row['priority'],
            'pinned' => (int) ($row['is_pinned'] ?? 0) === 1,
            'publishedAt' => UtcTime::iso($row['published_at'] ?? null),
            'expiresAt' => UtcTime::iso(isset($row['expires_at']) && $row['expires_at'] !== null ? (string) $row['expires_at'] : null),
            'excerpt' => mb_substr(trim((string) ($row['body_text'] ?? '')), 0, 240),
        ];
        if ($full) {
            $item['bodyHtml'] = $row['body_html'] ?? null;
            $item['bodyText'] = $row['body_text'] ?? null;
        }

        return $item;
    }
}
