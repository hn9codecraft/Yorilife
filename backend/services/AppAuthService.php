<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppNotificationRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Repositories\UserRepository;
use App\Utils\HttpException;

/**
 * Mobile login for Yorilife Team. Issues hashed ylt_ bearer tokens. No OTP
 * or authenticator step for field staff. A one-time password must be changed
 * before any other app endpoint can be used.
 */
final class AppAuthService
{
    private const INVALID_CREDENTIALS = 'The email or password is incorrect.';

    public function __construct(
        private readonly UserRepository $users = new UserRepository(),
        private readonly LoginAttemptRepository $attempts = new LoginAttemptRepository(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
        private readonly ApiTokenService $tokens = new ApiTokenService(),
        private readonly AppNotificationRepository $notifications = new AppNotificationRepository(),
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function login(array $input, string $ip): array
    {
        $errors = [];
        UserValidator::onlyFields($input, ['email', 'password', 'deviceName'], $errors);
        $email = UserValidator::email($input['email'] ?? null, $errors);
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '') {
            $errors['password'] = 'Enter your password.';
        } elseif (strlen($password) > 1024) {
            $errors['password'] = 'Password is too long.';
        }
        $deviceName = $this->deviceName($input['deviceName'] ?? 'Yorilife Team');
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        RequestContext::boot($ip);
        $identifierHash = hash('sha256', 'mobile:' . $email);
        $this->guardAgainstBruteForce($identifierHash, $ip);

        $account = $this->users->findForLogin($email);
        $valid = PasswordHasher::verify($password, $account['password_hash'] ?? null);
        if (!$valid) {
            $this->attempts->record($identifierHash, $ip, false);
            AuditLogger::record([
                'module' => 'app',
                'action' => 'login',
                'result' => 'failed',
                'details' => ['reason' => 'invalid_credentials'],
            ]);
            throw HttpException::unauthenticated(self::INVALID_CREDENTIALS, 'invalid_credentials');
        }

        $userId = (int) $account['id'];
        $user = $this->users->find($userId);
        if ($user === null || $user['status'] !== 'active') {
            $this->attempts->record($identifierHash, $ip, false);
            $locked = ($account['status'] ?? '') === 'locked';
            throw HttpException::forbidden(
                $locked
                    ? 'This account is locked. Contact your office.'
                    : 'This account is disabled. Contact your office.',
                $locked ? 'account_locked' : 'account_disabled',
            );
        }
        $employeeId = isset($user['sales_employee_id']) ? (int) $user['sales_employee_id'] : 0;
        $employee = $employeeId > 0 ? $this->employees->find($employeeId) : null;
        if ($employee === null) {
            $this->attempts->record($identifierHash, $ip, false);
            throw HttpException::forbidden('This login is not enabled for the Yorilife Team app.', 'not_app_user');
        }

        if (PasswordHasher::needsRehash($account['password_hash'])) {
            $this->users->updatePasswordHash($userId, PasswordHasher::hash($password));
        }
        $this->attempts->record($identifierHash, $ip, true);
        $this->attempts->clearFailures($identifierHash);
        $this->users->touchLastLogin($userId);

        $issued = $this->tokens->issue($userId, $deviceName, 90);
        RequestContext::setActor($user);
        AuditLogger::record([
            'module' => 'app',
            'action' => 'login',
            'result' => 'ok',
            'targetType' => 'user',
            'targetId' => $userId,
            'targetLabel' => $user['name'] ?? null,
            'details' => ['prefix' => $issued['apiToken']['prefix'] ?? null],
        ]);

        return [
            'token' => $issued['token'],
            'apiToken' => $issued['apiToken'],
            'mustChangePassword' => (int) ($user['must_change_password'] ?? 0) === 1,
            'user' => $this->presentMe($user, $employee),
        ];
    }

    public function logout(array $user, string $plainToken): void
    {
        $tokenId = null;
        if ($plainToken !== '' && str_starts_with($plainToken, 'ylt_')) {
            $row = (new \App\Repositories\ApiTokenRepository())->findByHash(hash('sha256', $plainToken));
            if ($row !== null && (int) $row['user_id'] === (int) $user['id']) {
                $tokenId = (int) $row['id'];
            }
        }
        $this->tokens->revokePlain($plainToken, (int) $user['id']);
        if ($tokenId !== null) {
            $this->notifications->revokePushTokensForApiToken((int) $user['id'], $tokenId, UtcTime::now());
        }
        AuditLogger::record([
            'module' => 'app',
            'action' => 'logout',
            'result' => 'ok',
            'targetType' => 'user',
            'targetId' => (int) $user['id'],
            'targetLabel' => $user['name'] ?? null,
        ]);
    }

    public function logoutDevice(array $user, array $input): array
    {
        $id = isset($input['tokenId']) && is_numeric($input['tokenId']) ? (int) $input['tokenId'] : 0;
        if ($id < 1) {
            throw HttpException::validation(['tokenId' => 'Choose a device to sign out.']);
        }
        $result = $this->tokens->revoke($user, $id);
        $this->notifications->revokePushTokensForApiToken((int) $user['id'], $id, UtcTime::now());

        return $result;
    }

    /** @return array<string, mixed> */
    public function me(array $user, array $employee): array
    {
        $fresh = $this->users->find((int) $user['id']) ?? $user;

        return $this->presentMe($fresh, $employee);
    }

    /**
     * @param array<string, mixed> $input { currentPassword, newPassword }
     */
    public function changePassword(array $user, array $input): array
    {
        $errors = [];
        UserValidator::onlyFields($input, ['currentPassword', 'newPassword'], $errors);
        $current = $input['currentPassword'] ?? null;
        if (!is_string($current) || $current === '') {
            $errors['currentPassword'] = 'Enter your current password.';
        }
        $new = UserValidator::newPassword($input['newPassword'] ?? null, $errors);
        if (isset($errors['password']) && !isset($errors['newPassword'])) {
            $errors['newPassword'] = $errors['password'];
            unset($errors['password']);
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $account = $this->users->findForLogin((string) $user['email']);
        if ($account === null || !PasswordHasher::verify($current, $account['password_hash'] ?? null)) {
            throw HttpException::validation(['currentPassword' => 'The current password is incorrect.']);
        }
        if (hash_equals($current, $new)) {
            throw HttpException::validation(['newPassword' => 'Choose a password that is different from the current one.']);
        }
        $this->users->updatePasswordHash((int) $user['id'], PasswordHasher::hash($new));
        $this->users->update((int) $user['id'], ['must_change_password' => 0]);
        (new AppOtpService())->clear((int) $user['id']);
        AuditLogger::record([
            'module' => 'app',
            'action' => 'password_change',
            'targetType' => 'user',
            'targetId' => (int) $user['id'],
            'targetLabel' => $user['name'] ?? null,
        ]);

        return ['mustChangePassword' => false];
    }

    /**
     * Request a reset. Always returns the same message. Office / Super Admin
     * then generates a new one-time password. There is no SMS or email provider yet.
     */
    public function requestPasswordReset(array $input, string $ip): array
    {
        $errors = [];
        UserValidator::onlyFields($input, ['email'], $errors);
        $email = UserValidator::email($input['email'] ?? null, $errors);
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $identifierHash = hash('sha256', 'mobile-reset:' . $email);
        $this->guardAgainstBruteForce($identifierHash, $ip);
        $this->attempts->record($identifierHash, $ip, false);

        $user = $this->users->findByEmail($email);
        $userId = null;
        if ($user !== null && isset($user['sales_employee_id']) && $user['sales_employee_id'] !== null) {
            $userId = (int) $user['id'];
        }
        $requestId = $this->notifications->insertResetRequest($email, $userId, $ip, UtcTime::now());
        if ($userId !== null) {
            $admins = $this->users->listActiveByRole('super_admin');
            $admins = array_merge($admins, $this->users->listActiveByRole('admin'));
            (new AppNotificationService())->notifyMany(
                array_map(static fn (array $row): int => (int) $row['id'], $admins),
                'password_reset_requested',
                ['requestId' => $requestId, 'emailDomain' => substr(strrchr($email, '@') ?: '@unknown', 1)],
            );
        }
        AuditLogger::record([
            'module' => 'app',
            'action' => 'password_reset_request',
            'result' => 'ok',
            'details' => ['matched' => $userId !== null],
        ]);

        return ['accepted' => true];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $employee
     * @return array<string, mixed>
     */
    public function presentMe(array $user, array $employee): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'mustChangePassword' => (int) ($user['must_change_password'] ?? 0) === 1,
            'employee' => [
                'id' => (int) $employee['id'],
                'firstName' => $employee['first_name'] ?? null,
                'lastName' => $employee['last_name'] ?? null,
                'name' => SalesEmployeeService::fullName(
                    isset($employee['first_name']) ? (string) $employee['first_name'] : null,
                    isset($employee['last_name']) ? (string) $employee['last_name'] : null,
                ) ?? ($employee['name'] ?? null),
                'employeeCode' => $employee['employee_code'] ?? null,
                'phone' => $employee['phone'] ?? null,
                'email' => $employee['email'] ?? null,
                'designation' => $employee['designation'] ?? null,
                'designationName' => SalesEmployeeService::designationFullName(isset($employee['designation']) ? (string) $employee['designation'] : null),
                'hasPhoto' => !empty($employee['photo_path']),
            ],
            'managesTeam' => $this->managesTeam($employee),
        ];
    }

    /**
     * Active device tokens for this login. The plaintext token is never returned.
     *
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function devices(array $user, ?int $currentTokenId): array
    {
        $now = UtcTime::now();
        $devices = [];
        foreach ((new ApiTokenService())->list($user) as $row) {
            if (($row['revokedAt'] ?? null) !== null) {
                continue;
            }
            $expires = isset($row['expiresAt']) && is_string($row['expiresAt']) ? $row['expiresAt'] : '';
            if ($expires !== '' && $expires <= UtcTime::iso($now)) {
                continue;
            }
            $devices[] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'lastUsedAt' => $row['lastUsedAt'] ?? null,
                'createdAt' => $row['createdAt'] ?? null,
                'expiresAt' => $row['expiresAt'] ?? null,
                'current' => $currentTokenId !== null && (int) $row['id'] === $currentTokenId,
            ];
        }

        return $devices;
    }

    /** @param array<string, mixed> $employee */
    private function managesTeam(array $employee): bool
    {
        $employeeId = (int) ($employee['id'] ?? 0);
        if ($employeeId < 1) {
            return false;
        }

        return (new AppApprover())->downwardTeamIds($employeeId) !== [];
    }

    private function deviceName(mixed $raw): string
    {
        if (!is_string($raw)) {
            return 'Yorilife Team';
        }
        $name = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
        if ($name === '' || mb_strlen($name) > 80) {
            return 'Yorilife Team';
        }

        return $name;
    }

    private function guardAgainstBruteForce(string $identifierHash, string $ip): void
    {
        $config = require dirname(__DIR__) . '/config/auth.php';
        $throttle = $config['throttle'];
        $window = SecurityPolicy::lockoutWindowMinutes();
        $byAccount = $this->attempts->recentFailures('identifier_hash', $identifierHash, $window);
        $byIp = $this->attempts->recentFailures('ip_address', $ip, $window);
        $limited = null;
        if ($byAccount['failures'] >= SecurityPolicy::lockoutMaxFailures()) {
            $limited = $byAccount['retry_after'];
        } elseif ($byIp['failures'] >= $throttle['max_failures_per_ip']) {
            $limited = $byIp['retry_after'];
        }
        if ($limited !== null) {
            throw new HttpException(
                429,
                'too_many_attempts',
                'Too many failed sign-in attempts. Please wait and try again.',
                ['retryAfterSeconds' => $limited],
                ['Retry-After' => (string) $limited],
            );
        }
    }
}
