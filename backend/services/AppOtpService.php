<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Utils\HttpException;
use PDO;

/**
 * Encrypts one-time app passwords at rest so Super Admin can reveal them
 * while must_change_password is still set. The key is a file under the
 * gitignored storage folder (not .env). Chosen passwords are never stored.
 */
final class AppOtpService
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly ?string $keyPath = null)
    {
    }

    public function store(int $userId, string $plain): void
    {
        $now = UtcTime::now();
        $cipher = $this->encrypt($plain);
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO app_one_time_secrets (user_id, ciphertext, created_at, updated_at)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([$userId, $cipher, $now, $now]);
    }

    public function clear(int $userId): void
    {
        Database::connection()->prepare('DELETE FROM app_one_time_secrets WHERE user_id = ?')->execute([$userId]);
    }

    public function hasStored(int $userId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM app_one_time_secrets WHERE user_id = ?');
        $stmt->execute([$userId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Super Admin only. Returns the stored one-time password when the user
     * still must change it. The value is not written to audit details.
     *
     * @param array<string, mixed> $actor
     * @return array{oneTimePassword: string, userId: int, salesEmployeeId: int}
     */
    public function reveal(array $actor, int $employeeId): array
    {
        if (($actor['role_slug'] ?? '') !== 'super_admin') {
            throw HttpException::forbidden('Only a Super Admin can reveal a one-time password.', 'not_super_admin');
        }
        $user = (new \App\Repositories\UserRepository())->findBySalesEmployeeId($employeeId)
            ?? throw HttpException::notFound('This employee has no app login.');
        if ((int) ($user['must_change_password'] ?? 0) !== 1) {
            throw new HttpException(409, 'password_already_set', 'This person has already chosen their own password. It cannot be shown.');
        }
        $plain = $this->plainForUser((int) $user['id']);
        if ($plain === null) {
            throw new HttpException(409, 'otp_not_stored', 'No one-time password is stored. Reset it to issue a new one.');
        }
        AuditLogger::record([
            'module' => 'app',
            'action' => 'otp_reveal',
            'targetType' => 'user',
            'targetId' => (int) $user['id'],
            'targetLabel' => $user['name'] ?? null,
            'details' => ['salesEmployeeId' => $employeeId],
        ]);
        EntityHistory::recordDiff(
            'user',
            (int) $user['id'],
            $user['name'] ?? null,
            ['One-time password' => 'hidden'],
            ['One-time password' => 'revealed'],
            isset($actor['id']) ? (int) $actor['id'] : null,
        );

        return [
            'oneTimePassword' => $plain,
            'userId' => (int) $user['id'],
            'salesEmployeeId' => $employeeId,
        ];
    }

    public function plainForUser(int $userId): ?string
    {
        $stmt = Database::connection()->prepare('SELECT ciphertext FROM app_one_time_secrets WHERE user_id = ?');
        $stmt->execute([$userId]);
        $cipher = $stmt->fetchColumn();
        if (!is_string($cipher) || $cipher === '') {
            return null;
        }
        try {
            return $this->decrypt($cipher);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Import one-time passwords from the bulk-provision CSV (employee_id, email, one_time_password).
     * Never logs or returns the passwords.
     *
     * @return array{imported: int, skipped: int, missing: int}
     */
    public function importCsv(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new HttpException(400, 'file_not_found', 'The one-time password file could not be read.');
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new HttpException(400, 'file_not_found', 'The one-time password file could not be read.');
        }
        $header = fgetcsv($handle);
        $imported = 0;
        $skipped = 0;
        $missing = 0;
        $users = new \App\Repositories\UserRepository();
        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || $row === false) {
                continue;
            }
            $map = $this->rowMap($header, $row);
            $employeeId = isset($map['employee_id']) && is_numeric($map['employee_id']) ? (int) $map['employee_id'] : 0;
            $email = isset($map['email']) ? mb_strtolower(trim((string) $map['email'])) : '';
            $password = isset($map['one_time_password']) ? (string) $map['one_time_password'] : '';
            if ($password === '') {
                $skipped++;
                continue;
            }
            $user = $employeeId > 0 ? $users->findBySalesEmployeeId($employeeId) : null;
            if ($user === null && $email !== '') {
                $user = $users->findByEmail($email);
            }
            if ($user === null) {
                $missing++;
                continue;
            }
            if ((int) ($user['must_change_password'] ?? 0) !== 1) {
                $skipped++;
                continue;
            }
            $this->store((int) $user['id'], $password);
            $imported++;
        }
        fclose($handle);

        return ['imported' => $imported, 'skipped' => $skipped, 'missing' => $missing];
    }

    /** @param list<string|null>|false $header @param list<string|null> $row @return array<string, string> */
    private function rowMap(array|false $header, array $row): array
    {
        $out = [];
        if (!is_array($header)) {
            return $out;
        }
        foreach ($header as $i => $name) {
            $key = is_string($name) ? strtolower(trim($name)) : '';
            if ($key !== '') {
                $out[$key] = (string) ($row[$i] ?? '');
            }
        }

        return $out;
    }

    private function encrypt(string $plain): string
    {
        $key = $this->key();
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || $tag === '') {
            throw new HttpException(500, 'otp_crypto_failed', 'The one-time password could not be stored.');
        }

        return base64_encode($iv) . '.' . base64_encode($tag) . '.' . base64_encode($cipher);
    }

    private function decrypt(string $stored): string
    {
        $parts = explode('.', $stored);
        if (count($parts) !== 3) {
            throw new \RuntimeException('malformed');
        }
        $iv = base64_decode($parts[0], true);
        $tag = base64_decode($parts[1], true);
        $cipher = base64_decode($parts[2], true);
        if ($iv === false || $tag === false || $cipher === false) {
            throw new \RuntimeException('malformed');
        }
        $plain = openssl_decrypt($cipher, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new \RuntimeException('decrypt');
        }

        return $plain;
    }

    private function key(): string
    {
        $path = $this->path();
        if (!is_file($path)) {
            $dir = dirname($path);
            if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new HttpException(500, 'otp_crypto_failed', 'The one-time password key could not be created.');
            }
            if (file_put_contents($path, random_bytes(32), LOCK_EX) === false) {
                throw new HttpException(500, 'otp_crypto_failed', 'The one-time password key could not be created.');
            }
            @chmod($path, 0600);
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || strlen($raw) < 32) {
            throw new HttpException(500, 'otp_crypto_failed', 'The one-time password key is not usable.');
        }

        return substr($raw, 0, 32);
    }

    private function path(): string
    {
        if ($this->keyPath !== null) {
            return $this->keyPath;
        }

        return dirname(__DIR__) . '/storage/app-otp.key';
    }
}
