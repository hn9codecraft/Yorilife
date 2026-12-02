<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppNotificationRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Utils\HttpException;

/**
 * Auto-creates a field_staff login when a sales employee is added with an
 * email, shows a one-time password to the office, and revokes access when
 * the employee leaves. Existing office logins are never auto-linked.
 */
final class AppAccountService
{
    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly AppNotificationRepository $notifications = new AppNotificationRepository(),
    ) {
    }

    /**
     * Create a login if this employee has an email and none exists yet.
     * Returns the one-time password, or null when no account was created.
     */
    public function provisionForEmployee(int $employeeId): ?string
    {
        $employee = (new \App\Repositories\SalesEmployeeRepository())->find($employeeId);
        if ($employee === null) {
            return null;
        }
        $email = $this->employeeEmail($employee);
        if ($email === null) {
            return null;
        }
        $existing = $this->users->findBySalesEmployeeId($employeeId);
        if ($existing !== null) {
            return null;
        }

        $byEmail = $this->users->findByEmail($email);
        if ($byEmail !== null) {
            if (isset($byEmail['sales_employee_id']) && $byEmail['sales_employee_id'] !== null && (int) $byEmail['sales_employee_id'] !== $employeeId) {
                throw HttpException::validation(['email' => 'This email already belongs to another app login.']);
            }
            if (($byEmail['role_slug'] ?? '') !== 'field_staff' || $byEmail['sales_employee_id'] !== null) {
                throw HttpException::validation(['email' => 'This email already belongs to an office login. Use a different email for the app account.']);
            }
            $this->users->update((int) $byEmail['id'], [
                'sales_employee_id' => $employeeId,
                'must_change_password' => 1,
                'name' => $this->employeeName($employee),
            ]);

            return null;
        }

        $roleId = $this->fieldStaffRoleId();
        $password = self::oneTimePassword();
        $userId = $this->users->createAppUser(
            $this->employeeName($employee),
            $email,
            PasswordHasher::hash($password),
            $roleId,
            $employeeId,
        );
        (new AppOtpService())->store($userId, $password);
        AuditLogger::record([
            'module' => 'app',
            'action' => 'account_create',
            'targetType' => 'user',
            'targetId' => $userId,
            'targetLabel' => $this->employeeName($employee),
            'details' => ['salesEmployeeId' => $employeeId, 'emailDomain' => self::emailDomain($email)],
        ]);

        return $password;
    }

    /**
     * Create logins for every active sales employee who has a valid email
     * and no linked login yet. Office-login email clashes are skipped (never
     * auto-linked). Returns one-time passwords for newly created accounts
     * only — callers must not print them.
     *
     * @return array{
     *   provisioned: list<array{employeeId: int, employeeCode: ?string, name: string, email: string, oneTimePassword: string}>,
     *   skipped: list<array{employeeId: int, employeeCode: ?string, name: string, email: string, reason: string}>,
     *   alreadyHadLogin: int,
     *   noEmail: int
     * }
     */
    public function provisionMissingActiveEmployees(): array
    {
        $provisioned = [];
        $skipped = [];
        $alreadyHadLogin = 0;
        $noEmail = 0;
        $employees = (new \App\Repositories\SalesEmployeeRepository())->all();
        foreach ($employees as $employee) {
            $employeeId = (int) $employee['id'];
            $email = $this->employeeEmail($employee);
            $name = $this->employeeName($employee);
            $code = isset($employee['employee_code']) && $employee['employee_code'] !== ''
                ? (string) $employee['employee_code']
                : null;
            if ($email === null) {
                $noEmail++;
                continue;
            }
            if ($this->users->findBySalesEmployeeId($employeeId) !== null) {
                $alreadyHadLogin++;
                continue;
            }
            try {
                $password = $this->provisionForEmployee($employeeId);
            } catch (HttpException $e) {
                $fields = $e->details['fields'] ?? [];
                $reason = is_array($fields) && isset($fields['email']) && is_string($fields['email'])
                    ? $fields['email']
                    : $e->getMessage();
                $skipped[] = [
                    'employeeId' => $employeeId,
                    'employeeCode' => $code,
                    'name' => $name,
                    'email' => $email,
                    'reason' => $reason,
                ];
                continue;
            } catch (\Throwable $e) {
                $skipped[] = [
                    'employeeId' => $employeeId,
                    'employeeCode' => $code,
                    'name' => $name,
                    'email' => $email,
                    'reason' => 'Could not create a login for this employee.',
                ];
                unset($e);
                continue;
            }
            if ($password === null) {
                // Linked an existing unused field_staff row, or a race created one.
                $alreadyHadLogin++;
                continue;
            }
            $provisioned[] = [
                'employeeId' => $employeeId,
                'employeeCode' => $code,
                'name' => $name,
                'email' => $email,
                'oneTimePassword' => $password,
            ];
        }

        return [
            'provisioned' => $provisioned,
            'skipped' => $skipped,
            'alreadyHadLogin' => $alreadyHadLogin,
            'noEmail' => $noEmail,
        ];
    }

    /**
     * Office / Super Admin reset: new one-time password, force change, revoke tokens.
     *
     * @return array{oneTimePassword: string, userId: int}
     */
    public function resetOneTimePassword(int $employeeId, array $actor): array
    {
        if (!Authorization::can($actor, 'app.admin') && !Authorization::can($actor, 'sales_office.manage')) {
            throw HttpException::forbidden();
        }
        $employee = (new \App\Repositories\SalesEmployeeRepository())->find($employeeId)
            ?? throw HttpException::notFound('Employee not found.');
        $user = $this->users->findBySalesEmployeeId($employeeId);
        if ($user === null) {
            $created = $this->provisionForEmployee($employeeId);
            if ($created === null) {
                throw HttpException::validation(['email' => 'Add an email address for this employee before creating an app login.']);
            }
            $user = $this->users->findBySalesEmployeeId($employeeId)
                ?? throw HttpException::notFound('App login could not be created.');

            return ['oneTimePassword' => $created, 'userId' => (int) $user['id']];
        }
        $password = self::oneTimePassword();
        $this->users->updatePasswordHash((int) $user['id'], PasswordHasher::hash($password));
        $this->users->update((int) $user['id'], ['must_change_password' => 1, 'status' => 'active']);
        (new AppOtpService())->store((int) $user['id'], $password);
        try {
            (new AppNotificationService())->notify((int) $user['id'], 'password_reset_completed', [
                'salesEmployeeId' => $employeeId,
            ]);
        } catch (\Throwable) {
            // The new password is already stored. The notice can be missed; the password is not put in it.
        }
        AccessRevoker::revoke((int) $user['id']);
        $this->notifications->revokePushTokensForUser((int) $user['id'], UtcTime::now());
        AuditLogger::record([
            'module' => 'app',
            'action' => 'password_reset',
            'targetType' => 'user',
            'targetId' => (int) $user['id'],
            'targetLabel' => $user['name'] ?? $this->employeeName($employee),
            'details' => ['reason' => 'office_reset'],
        ]);

        return ['oneTimePassword' => $password, 'userId' => (int) $user['id']];
    }

    /** Close the login when the employee leaves. Data and the user row are kept. */
    public function revokeForEmployee(int $employeeId): void
    {
        $user = $this->users->findBySalesEmployeeId($employeeId);
        if ($user === null) {
            return;
        }
        if ($user['status'] !== 'disabled') {
            $this->users->update((int) $user['id'], ['status' => 'disabled']);
        }
        $retiredEmail = sprintf('left.%d.%d@yorilife.invalid', (int) $user['id'], $employeeId);
        if (strcasecmp((string) ($user['email'] ?? ''), $retiredEmail) !== 0) {
            $this->users->update((int) $user['id'], ['email' => $retiredEmail]);
        }
        AccessRevoker::revoke((int) $user['id']);
        $this->notifications->revokePushTokensForUser((int) $user['id'], UtcTime::now());
        AuditLogger::record([
            'module' => 'app',
            'action' => 'account_revoke',
            'targetType' => 'user',
            'targetId' => (int) $user['id'],
            'targetLabel' => $user['name'] ?? null,
            'details' => ['reason' => 'employee_left'],
        ]);
        try {
            (new AppNotificationService())->notify((int) $user['id'], 'login_closed', [
                'salesEmployeeId' => $employeeId,
            ]);
        } catch (\Throwable) {
            // Notification is best-effort; revocation already happened.
        }
    }

    /** Keep the linked user's email/name in step when the employee record changes. */
    public function syncFromEmployee(int $employeeId, ?string $previousEmail = null): ?string
    {
        $employee = (new \App\Repositories\SalesEmployeeRepository())->find($employeeId);
        if ($employee === null) {
            return null;
        }
        $user = $this->users->findBySalesEmployeeId($employeeId);
        $email = $this->employeeEmail($employee);
        if ($user === null) {
            return $this->provisionForEmployee($employeeId);
        }
        $fields = ['name' => $this->employeeName($employee)];
        if ($email !== null && strcasecmp($email, (string) $user['email']) !== 0) {
            if ($this->users->emailExists($email, (int) $user['id'])) {
                throw HttpException::validation(['email' => 'This email already belongs to another login.']);
            }
            $fields['email'] = $email;
        }
        $this->users->update((int) $user['id'], $fields);
        unset($previousEmail);

        return null;
    }

    public static function oneTimePassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbol = '!@#$%*?';
        $all = $upper . $lower . $digits . $symbol;
        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbol[random_int(0, strlen($symbol) - 1)],
        ];
        for ($i = 0; $i < 12; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /** @param array<string, mixed> $employee */
    private function employeeEmail(array $employee): ?string
    {
        $email = trim((string) ($employee['email'] ?? ''));
        if ($email === '') {
            return null;
        }
        $email = mb_strtolower($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** @param array<string, mixed> $employee */
    private function employeeName(array $employee): string
    {
        $name = SalesEmployeeService::fullName(
            isset($employee['first_name']) ? (string) $employee['first_name'] : null,
            isset($employee['last_name']) ? (string) $employee['last_name'] : null,
        );
        if ($name !== null) {
            return $name;
        }
        $fallback = trim((string) ($employee['name'] ?? ''));
        if ($fallback !== '') {
            return $fallback;
        }
        $code = trim((string) ($employee['employee_code'] ?? ''));

        return $code !== '' ? $code : 'Field employee';
    }

    private function fieldStaffRoleId(): int
    {
        $roles = new RoleRepository();
        if (method_exists($roles, 'findBySlug')) {
            $row = $roles->findBySlug('field_staff');
            if (is_array($row) && isset($row['id'])) {
                return (int) $row['id'];
            }
        }
        $pdo = \App\Database\Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM roles WHERE slug = ?');
        $stmt->execute(['field_staff']);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new HttpException(500, 'role_missing', 'The field_staff role has not been created.');
        }

        return (int) $id;
    }

    private static function emailDomain(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? 'unknown' : substr($email, $at + 1);
    }
}
