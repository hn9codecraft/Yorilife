<?php

declare(strict_types=1);

/*
 * Retired. The Yorilife Team app no longer sends submit reminders, missed
 * deadline notices, escalations or month-lock notices, so this daily job does
 * nothing. Remove it from Windows Task Scheduler or cron. The file is kept
 * (files are not deleted) and can be removed.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

fwrite(STDOUT, "App deadline job is retired: nothing to do.\n");
