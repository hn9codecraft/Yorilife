<?php

declare(strict_types=1);

namespace App\Repositories;

final class AppProfileRepository extends Repository
{
    /** @param array<string, mixed> $fields */
    public function insertRequest(int $employeeId, int $userId, array $fields, string $now): int
    {
        return $this->insertRow('app_profile_change_requests', [
            'sales_employee_id' => $employeeId,
            'user_id' => $userId,
            'status' => 'pending',
            'fields' => json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function findRequest(int $id): ?array
    {
        return $this->one(
            'SELECT r.*, e.first_name, e.last_name, e.employee_code, e.email AS employee_email,
                    e.phone AS employee_phone
             FROM app_profile_change_requests r
             JOIN sales_employees e ON e.id = r.sales_employee_id
             WHERE r.id = ?',
            [$id],
        );
    }

    /** @return list<array<string, mixed>> */
    public function pendingRequests(): array
    {
        return $this->listRequests('pending');
    }

    /** @return list<array<string, mixed>> */
    public function listRequests(?string $status = null): array
    {
        $sql = 'SELECT r.*, e.first_name, e.last_name, e.employee_code, e.email AS employee_email,
                       e.phone AS employee_phone
                FROM app_profile_change_requests r
                JOIN sales_employees e ON e.id = r.sales_employee_id
                WHERE 1 = 1';
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'all') {
            $sql .= ' AND r.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY r.id DESC';

        return $this->many($sql, $params);
    }

    public function pendingForEmployee(int $employeeId): ?array
    {
        return $this->one(
            'SELECT * FROM app_profile_change_requests
             WHERE sales_employee_id = ? AND status = \'pending\'
             ORDER BY id DESC LIMIT 1',
            [$employeeId],
        );
    }

    /**
     * Close every request still waiting for this employee so a newer one can
     * take its place. Returns the ids that were closed.
     *
     * @return list<int>
     */
    public function supersedePending(int $employeeId, string $comment, string $now): array
    {
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->many(
                'SELECT id FROM app_profile_change_requests WHERE sales_employee_id = ? AND status = \'pending\'',
                [$employeeId],
            ),
        );
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $this->pdo()->prepare(
            "UPDATE app_profile_change_requests
             SET status = 'rejected', review_comment = ?, reviewed_at = ?, updated_at = ?
             WHERE status = 'pending' AND id IN ($marks)"
        )->execute([$comment, $now, $now, ...$ids]);

        return $ids;
    }

    /** @param array<string, mixed> $fields */
    public function updateRequest(int $id, array $fields): void
    {
        $this->updateRow('app_profile_change_requests', $id, $fields);
    }

    public function setPhotoPath(int $employeeId, string $path, string $now): void
    {
        $this->pdo()->prepare('UPDATE sales_employees SET photo_path = ?, updated_at = ? WHERE id = ?')
            ->execute([$path, $now, $employeeId]);
    }
}
