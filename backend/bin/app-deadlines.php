<?php

declare(strict_types=1);

/*
 * Yorilife Team deadline job. Run once a day in the India morning
 * (Windows Task Scheduler or cron), for example at 06:00 IST:
 *
 *   php bin/app-deadlines.php
 *
 * Sends day-3 and day-5 submit reminders, notifies Super Admin of missed
 * day-5 submissions, escalates unapproved items from 00:00 IST on day 11,
 * and sends the month-lock notice once on or after the 15th. Safe to run
 * again the same day: each event is recorded once.
 */

use App\Services\AppDeadlineService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
restore_exception_handler();

try {
    $result = (new AppDeadlineService())->run();
    fwrite(STDOUT, sprintf(
        "[%s UTC] remindersDay3: %d, remindersDay5: %d, missedSubmit: %d, escalated: %d, monthLocked: %d (month %s / %s)\n",
        gmdate('Y-m-d H:i:s'),
        $result['remindersDay3'],
        $result['remindersDay5'],
        $result['missedSubmit'],
        $result['escalated'],
        $result['monthLocked'],
        $result['financialYear'],
        $result['month'],
    ));
} catch (Throwable $e) {
    fwrite(STDERR, 'App deadlines failed: ' . $e->getMessage() . "\n");
    exit(1);
}
