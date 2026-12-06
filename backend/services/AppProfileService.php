<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppProfileRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Repositories\UserRepository;
use App\Utils\Env;
use App\Utils\HttpException;

/**
 * Employees can request changes to ERP profile fields (applied only after
 * office approval) and can upload their own photo directly.
 */
final class AppProfileService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const SUPERSEDED_COMMENT = 'Replaced by a newer request from the app.';

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(
        private readonly AppProfileRepository $records = new AppProfileRepository(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
        private readonly UserRepository $users = new UserRepository(),
        private readonly AppNotificationService $notifications = new AppNotificationService(),
    ) {
    }

    public static function storageRoot(): string
    {
        $configured = Env::get('APP_PHOTO_STORAGE_PATH', '');
        $root = is_string($configured) && $configured !== '' ? $configured : dirname(__DIR__) . '/storage/app-photos';

        return rtrim(str_replace('\\', '/', $root), '/');
    }

    /** @param array<string, mixed> $employee */
    public function view(array $user, array $employee): array
    {
        $pending = $this->records->pendingForEmployee((int) $employee['id']);

        return [
            'profile' => (new AppAuthService())->presentMe($user, $employee)['employee'],
            'pendingRequest' => $pending !== null ? $this->presentRequest($pending) : null,
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $input
     */
    public function requestChange(array $user, array $employee, array $input): array
    {
        $errors = [];
        Input::onlyFields($input, ['firstName', 'lastName', 'phone', 'email'], $errors);
        $allowed = ['firstName' => 'first_name', 'lastName' => 'last_name', 'phone' => 'phone', 'email' => 'email'];
        $fields = [];
        foreach ($allowed as $api => $column) {
            if (!array_key_exists($api, $input)) {
                continue;
            }
            $raw = $input[$api];
            if ($raw === null) {
                $fields[$api] = null;
                continue;
            }
            if (!is_string($raw)) {
                $errors[$api] = 'Enter text.';
                continue;
            }
            $value = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
            $max = $api === 'email' ? 254 : ($api === 'phone' ? 30 : 150);
            if (mb_strlen($value) > $max) {
                $errors[$api] = "Must be {$max} characters or fewer.";
                continue;
            }
            if ($api === 'email' && $value !== '' && !filter_var(mb_strtolower($value), FILTER_VALIDATE_EMAIL)) {
                $errors[$api] = 'Enter a valid email address.';
                continue;
            }
            $fields[$api] = $api === 'email' && $value !== '' ? mb_strtolower($value) : ($value === '' ? null : $value);
        }
        if ($fields === []) {
            $errors['_'] = 'Choose at least one field to change.';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $current = [
            'firstName' => $employee['first_name'] ?? null,
            'lastName' => $employee['last_name'] ?? null,
            'phone' => $employee['phone'] ?? null,
            'email' => $employee['email'] ?? null,
        ];
        $snapshots = [];
        foreach ($fields as $api => $to) {
            $snapshots[$api] = ['from' => $current[$api] ?? null, 'to' => $to];
        }
        // An employee may change their mind while the office has not reviewed yet:
        // the newest request replaces (supersedes) the one still waiting.
        $now = UtcTime::now();
        $replaced = $this->records->supersedePending(
            (int) $employee['id'],
            self::SUPERSEDED_COMMENT,
            $now,
        );
        try {
            $id = $this->records->insertRequest((int) $employee['id'], (int) $user['id'], $snapshots, $now);
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, 'request_pending', 'A profile change is already waiting for office approval.');
            }
            throw $e;
        }
        $admins = array_merge($this->users->listActiveByRole('super_admin'), $this->users->listActiveByRole('admin'));
        $this->notifications->notifyMany(
            array_map(static fn (array $row): int => (int) $row['id'], $admins),
            'profile_change_requested',
            ['requestId' => $id, 'salesEmployeeId' => (int) $employee['id']],
        );
        AuditLogger::record([
            'module' => 'app',
            'action' => 'profile_change_request',
            'targetType' => 'app_profile_change_request',
            'targetId' => $id,
            'details' => $replaced !== [] ? ['replacedRequestIds' => $replaced] : null,
        ]);

        return $this->presentRequest($this->records->findRequest($id) ?? []);
    }

    /** @param array<string, mixed> $actor */
    public function approveRequest(array $actor, int $id): array
    {
        Authorization::authorize($actor, 'app.admin');
        $request = $this->records->findRequest($id) ?? throw HttpException::notFound('Request not found.');
        if ($request['status'] !== 'pending') {
            throw new HttpException(409, 'not_pending', 'This request has already been reviewed.');
        }
        $fields = $this->decodeFields($request['fields'] ?? []);
        $mapped = [];
        foreach (['firstName' => 'firstName', 'lastName' => 'lastName', 'phone' => 'phone', 'email' => 'email'] as $api => $serviceKey) {
            if (array_key_exists($api, $fields)) {
                $mapped[$serviceKey] = $this->requestedValue($fields[$api]);
            }
        }
        if ($mapped !== []) {
            (new SalesEmployeeService())->update((int) $request['sales_employee_id'], $mapped);
        }
        $now = UtcTime::now();
        $this->records->updateRequest($id, [
            'status' => 'approved',
            'reviewed_by' => (int) $actor['id'],
            'reviewed_at' => $now,
            'updated_at' => $now,
        ]);
        $this->notifications->notify((int) $request['user_id'], 'profile_change_approved', ['requestId' => $id]);
        AuditLogger::record([
            'module' => 'app',
            'action' => 'profile_change_approve',
            'targetType' => 'app_profile_change_request',
            'targetId' => $id,
        ]);

        return $this->presentRequest($this->records->findRequest($id) ?? $request);
    }

    /** @param array<string, mixed> $actor */
    public function rejectRequest(array $actor, int $id, array $input): array
    {
        Authorization::authorize($actor, 'app.admin');
        $request = $this->records->findRequest($id) ?? throw HttpException::notFound('Request not found.');
        if ($request['status'] !== 'pending') {
            throw new HttpException(409, 'not_pending', 'This request has already been reviewed.');
        }
        $comment = isset($input['comment']) && is_string($input['comment']) ? trim($input['comment']) : '';
        $now = UtcTime::now();
        $this->records->updateRequest($id, [
            'status' => 'rejected',
            'review_comment' => $comment !== '' ? $comment : null,
            'reviewed_by' => (int) $actor['id'],
            'reviewed_at' => $now,
            'updated_at' => $now,
        ]);
        $this->notifications->notify((int) $request['user_id'], 'profile_change_rejected', ['requestId' => $id]);
        AuditLogger::record([
            'module' => 'app',
            'action' => 'profile_change_reject',
            'targetType' => 'app_profile_change_request',
            'targetId' => $id,
        ]);

        return $this->presentRequest($this->records->findRequest($id) ?? $request);
    }

    /** @return list<array<string, mixed>> */
    public function pendingList(array $actor): array
    {
        return $this->listRequests($actor, 'pending');
    }

    /** @return list<array<string, mixed>> */
    public function listRequests(array $actor, ?string $status = null): array
    {
        Authorization::authorize($actor, 'app.admin');
        $normalized = is_string($status) ? strtolower(trim($status)) : null;
        if ($normalized === '' || $normalized === 'all') {
            $normalized = null;
        }
        if ($normalized !== null && !in_array($normalized, ['pending', 'approved', 'rejected'], true)) {
            throw HttpException::validation(['status' => 'Choose pending, approved, rejected, or all.']);
        }

        return array_map($this->presentRequest(...), $this->records->listRequests($normalized));
    }

    /**
     * @param array<string, mixed> $employee
     * @param array<string, mixed>|null $upload one $_FILES entry
     */
    public function uploadPhoto(array $employee, ?array $upload): array
    {
        $content = $this->readUpload($upload);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: '';
        if (!isset(self::TYPES[$mime])) {
            throw HttpException::validation(['photo' => 'Upload a JPEG or PNG photo.']);
        }
        $ext = self::TYPES[$mime];
        $root = self::storageRoot();
        if (!is_dir($root) && !mkdir($root, 0770, true) && !is_dir($root)) {
            throw new HttpException(500, 'storage_failed', 'The photo could not be stored.');
        }
        $relative = (int) $employee['id'] . '.' . $ext;
        $path = $root . '/' . $relative;
        foreach (['jpg', 'png'] as $old) {
            $prev = $root . '/' . (int) $employee['id'] . '.' . $old;
            if (is_file($prev) && $prev !== $path) {
                @unlink($prev);
            }
        }
        if (file_put_contents($path, $content) === false) {
            throw new HttpException(500, 'storage_failed', 'The photo could not be stored.');
        }
        $this->records->setPhotoPath((int) $employee['id'], $relative, UtcTime::now());
        AuditLogger::record([
            'module' => 'app',
            'action' => 'photo_upload',
            'targetType' => 'sales_employee',
            'targetId' => (int) $employee['id'],
        ]);

        return ['hasPhoto' => true];
    }

    /**
     * The employee's own saved photo as a data URL so the app can show it after
     * a restart (React Native web cannot send a bearer header on <Image>).
     *
     * @param array<string, mixed> $employee
     * @return array{dataUrl: string|null}
     */
    public function photoData(array $employee): array
    {
        $path = $this->photoAbsolutePath($employee);
        if ($path === null) {
            return ['dataUrl' => null];
        }
        $content = file_get_contents($path);
        if ($content === false || $content === '' || strlen($content) > self::MAX_BYTES) {
            return ['dataUrl' => null];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: '';
        if (!isset(self::TYPES[$mime])) {
            return ['dataUrl' => null];
        }

        return ['dataUrl' => 'data:' . $mime . ';base64,' . base64_encode($content)];
    }

    public function photoAbsolutePath(array $employee): ?string
    {
        $relative = $employee['photo_path'] ?? null;
        if (!is_string($relative) || $relative === '' || str_contains($relative, '..') || str_contains($relative, '/')) {
            // stored as "{id}.jpg" only
            if (!is_string($relative) || $relative === '' || str_contains($relative, '..')) {
                return null;
            }
        }
        $path = self::storageRoot() . '/' . $relative;

        return is_file($path) ? $path : null;
    }

    /** @param array<string, mixed>|null $upload */
    private function readUpload(?array $upload): string
    {
        if ($upload === null || !isset($upload['tmp_name'], $upload['error'], $upload['size'])) {
            throw HttpException::validation(['photo' => 'Choose a photo to upload.']);
        }
        if ((int) $upload['error'] !== UPLOAD_ERR_OK) {
            throw HttpException::validation(['photo' => 'The photo could not be uploaded.']);
        }
        if ((int) $upload['size'] > self::MAX_BYTES) {
            throw HttpException::validation(['photo' => 'Photos must be 5 MB or smaller.']);
        }
        $tmp = (string) $upload['tmp_name'];
        if (!is_uploaded_file($tmp) && !is_file($tmp)) {
            throw HttpException::validation(['photo' => 'Choose a photo to upload.']);
        }
        $content = file_get_contents($tmp);
        if ($content === false || $content === '') {
            throw HttpException::validation(['photo' => 'Choose a photo to upload.']);
        }
        if (strlen($content) > self::MAX_BYTES) {
            throw HttpException::validation(['photo' => 'Photos must be 5 MB or smaller.']);
        }

        return $content;
    }

    /** @param array<string, mixed> $row */
    public function presentRequest(array $row): array
    {
        $raw = $this->decodeFields($row['fields'] ?? []);
        $fields = [];
        $changes = [];
        $labels = [
            'firstName' => 'First name',
            'lastName' => 'Last name',
            'phone' => 'Phone',
            'email' => 'Email',
        ];
        $fallback = [
            'firstName' => $row['first_name'] ?? null,
            'lastName' => $row['last_name'] ?? null,
            'phone' => $row['employee_phone'] ?? null,
            'email' => $row['employee_email'] ?? null,
        ];
        foreach ($raw as $api => $value) {
            if (!is_string($api)) {
                continue;
            }
            $from = is_array($value) && array_key_exists('from', $value) ? $value['from'] : ($fallback[$api] ?? null);
            $to = $this->requestedValue($value);
            $fields[$api] = $to;
            $changes[] = [
                'field' => $api,
                'label' => $labels[$api] ?? $api,
                'from' => $from,
                'to' => $to,
            ];
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'salesEmployeeId' => (int) ($row['sales_employee_id'] ?? 0),
            'status' => $row['status'] ?? null,
            'fields' => $fields,
            'changes' => $changes,
            'reviewComment' => $row['review_comment'] ?? null,
            'createdAt' => UtcTime::iso($row['created_at'] ?? null),
            'reviewedAt' => UtcTime::iso(isset($row['reviewed_at']) && $row['reviewed_at'] !== null ? (string) $row['reviewed_at'] : null),
            'employeeName' => SalesEmployeeService::fullName(
                isset($row['first_name']) ? (string) $row['first_name'] : null,
                isset($row['last_name']) ? (string) $row['last_name'] : null,
            ),
            'employeeCode' => $row['employee_code'] ?? null,
        ];
    }

    private function requestedValue(mixed $value): mixed
    {
        if (is_array($value) && array_key_exists('to', $value)) {
            $to = $value['to'];

            return $to === null ? '' : $to;
        }

        return $value ?? '';
    }

    /** @return array<string, mixed> */
    private function decodeFields(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
