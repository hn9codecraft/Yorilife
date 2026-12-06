<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Retired. The Yorilife Team app no longer has submit reminders, a missed
 * day-5 notice, day-11 escalation or a month-lock notice, so this daily job
 * does nothing. The file is kept (files are not deleted) and can be removed.
 */
final class AppDeadlineService
{
    /** @return array<string, int> */
    public function run(): array
    {
        return [];
    }
}
