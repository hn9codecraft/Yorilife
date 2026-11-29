<?php

declare(strict_types=1);

/*
 * Import one-time passwords from a bulk-provision CSV into encrypted storage.
 * Passwords are never printed.
 *
 *   php bin/import-app-otps.php path\to\file.csv
 */

use App\Services\AppOtpService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
restore_exception_handler();

$path = $argv[1] ?? '';
if ($path === '') {
    fwrite(STDERR, "Usage: php bin/import-app-otps.php <csv-path>\n");
    exit(1);
}

try {
    $result = (new AppOtpService())->importCsv($path);
} catch (Throwable $e) {
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, 'Imported: ' . $result['imported'] . "\n");
fwrite(STDOUT, 'Skipped: ' . $result['skipped'] . "\n");
fwrite(STDOUT, 'No matching login: ' . $result['missing'] . "\n");
