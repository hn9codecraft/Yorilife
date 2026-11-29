<?php

declare(strict_types=1);

/*
 * One-off (or later repeatable) provision of Yorilife Team app logins for
 * active sales employees who have a valid email and no login yet.
 *
 *   php bin/provision-app-logins.php
 *
 * Target database comes from .env, or DB_DATABASE (same as migrate.php).
 * One-time passwords are written only to a file under backups/ and are
 * never printed. Emails that already belong to an office login are skipped.
 */

use App\Database\Database;
use App\Services\AppAccountService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
restore_exception_handler();

$dbConfig = require dirname(__DIR__) . '/config/database.php';
$database = (string) $dbConfig['database'];
fwrite(STDOUT, sprintf("Database: %s@%s:%d/%s\n", $dbConfig['username'], $dbConfig['host'], $dbConfig['port'], $database));

$repoRoot = dirname(__DIR__, 2);
$backupDir = $repoRoot . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "Could not create the backups folder.\n");
    exit(1);
}

$stamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d-His');
$safeDb = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $database) ?: 'database';
$outPath = $backupDir . DIRECTORY_SEPARATOR . 'ye24-app-logins-' . $safeDb . '-' . $stamp . '.csv';

try {
    $result = (new AppAccountService())->provisionMissingActiveEmployees();
} catch (Throwable $e) {
    fwrite(STDERR, 'Provisioning failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$handle = fopen($outPath, 'xb');
if ($handle === false) {
    fwrite(STDERR, "Could not create the password file.\n");
    exit(1);
}

fwrite($handle, "employee_id,employee_code,name,email,one_time_password\n");
foreach ($result['provisioned'] as $row) {
    fputcsv($handle, [
        $row['employeeId'],
        $row['employeeCode'] ?? '',
        $row['name'],
        $row['email'],
        $row['oneTimePassword'],
    ]);
}
fclose($handle);

fwrite(STDOUT, 'Already had a login: ' . $result['alreadyHadLogin'] . "\n");
fwrite(STDOUT, 'No valid email (skipped silently): ' . $result['noEmail'] . "\n");
fwrite(STDOUT, 'Provisioned: ' . count($result['provisioned']) . "\n");
fwrite(STDOUT, 'Skipped (email clash): ' . count($result['skipped']) . "\n");
foreach ($result['skipped'] as $row) {
    fwrite(STDOUT, sprintf("  - %s (employee #%d, %s): %s\n", $row['email'], $row['employeeId'], $row['name'], $row['reason']));
}
fwrite(STDOUT, 'One-time passwords written to: ' . $outPath . "\n");
fwrite(STDOUT, "Do not commit that file. Passwords are not printed here.\n");
