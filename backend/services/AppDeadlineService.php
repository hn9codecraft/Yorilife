<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppEntryRepository;
use App\Repositories\UserRepository;

/**
 * Daily scheduler work: day-3 and day-5 morning reminders, missed day-5
 * notice to Super Admin, and day-11 escalation of unapproved submissions.
 */
final class AppDeadlineService
{
    public function __construct(
        private readonly AppEntryRepository $entries = new AppEntryRepository(),
        private readonly UserRepository $users = new UserRepository(),
        private readonly AppNotificationService $notifications = new AppNotificationService(),
        private readonly AppApprover $approvers = new AppApprover(),
    ) {
    }

    /** @return array<string, int> */
    public function run(): array
    {
        $open = AppClock::openMonth();
        $today = MonthClock::today()->format('Y-m-d');
        $report = [
            'remindersDay3' => 0,
            'remindersDay5' => 0,
            'missedSubmit' => 0,
            'escalated' => 0,
            'monthLocked' => 0,
        ];
        if ($today === AppClock::reminderDay3Date($open['monthStart'])) {
            $report['remindersDay3'] = $this->remindIncomplete($open, 'reminder_day3');
        }
        if ($today === AppClock::submitDeadlineDate($open['monthStart'])) {
            $report['remindersDay5'] = $this->remindIncomplete($open, 'reminder_day5');
        }
        if ($today > AppClock::submitDeadlineDate($open['monthStart']) && !MonthClock::isEntryLocked($open['financialYear'], $open['month'])) {
            $report['missedSubmit'] = $this->flagMissedSubmissions($open);
        }
        if (AppClock::shouldEscalate($open['monthStart'])) {
            $report['escalated'] = $this->escalate($open);
        }
        $lockDate = MonthClock::entryDeadline($open['financialYear'], $open['month']);
        if ($today >= $lockDate) {
            $report['monthLocked'] = $this->notifyMonthLock($open, $today > $lockDate);
        }

        return $report + ['financialYear' => $open['financialYear'], 'month' => $open['month'], 'today' => $today];
    }

    /**
     * @param array<string, mixed> $open
     */
    private function remindIncomplete(array $open, string $kind): int
    {
        $sent = 0;
        foreach ($this->entries->activeEmployeesWithEmail() as $employee) {
            $employeeId = (int) $employee['id'];
            if ($this->entries->recordedDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null)) {
                continue;
            }
            if (!$this->stillNeedsSubmit($open, $employeeId)) {
                continue;
            }
            $userId = (int) $employee['user_id'];
            $this->notifications->notify($userId, $kind, [
                'financialYear' => $open['financialYear'],
                'month' => $open['month'],
                'submitDeadline' => AppClock::submitDeadlineDate($open['monthStart']),
            ], $kind . ':' . $open['financialYear'] . ':' . $open['month']);
            $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null, UtcTime::now());
            $sent++;
        }

        return $sent;
    }

    /**
     * @param array<string, mixed> $open
     */
    private function flagMissedSubmissions(array $open): int
    {
        $kind = 'missed_submit';
        $sent = 0;
        $supers = $this->users->listActiveByRole('super_admin');
        $superIds = array_map(static fn (array $row): int => (int) $row['id'], $supers);
        foreach ($this->entries->activeEmployeesWithEmail() as $employee) {
            $employeeId = (int) $employee['id'];
            if ($this->entries->recordedDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null)) {
                continue;
            }
            if (!$this->hasAssignedWork($open, $employeeId) || $this->submittedOrApprovedCount($open, $employeeId) > 0) {
                $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null, UtcTime::now());
                continue;
            }
            $this->notifications->notifyMany($superIds, $kind, [
                'salesEmployeeId' => $employeeId,
                'financialYear' => $open['financialYear'],
                'month' => $open['month'],
            ], $kind . ':' . $open['financialYear'] . ':' . $open['month'] . ':' . $employeeId);
            $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null, UtcTime::now());
            $sent++;
        }

        return $sent;
    }

    /**
     * @param array<string, mixed> $open
     */
    private function escalate(array $open): int
    {
        $count = 0;
        $now = UtcTime::now();
        $supers = $this->users->listActiveByRole('super_admin');
        $superIds = array_map(static fn (array $row): int => (int) $row['id'], $supers);
        foreach ($this->entries->submittedForMonth($open['financialYear'], $open['month']) as $row) {
            if ($row['status'] !== 'submitted' || (int) $row['is_escalated'] === 1) {
                continue;
            }
            $entryId = (int) $row['id'];
            $payload = [
                'entryId' => $entryId,
                'salesEmployeeId' => (int) $row['sales_employee_id'],
                'financialYear' => $open['financialYear'],
                'month' => (int) $row['month'],
            ];
            $this->notifications->notifyMany($superIds, 'entry_escalated', $payload, 'entry_escalated:' . $entryId);
            $approver = $this->approvers->resolve((int) $row['sales_employee_id']);
            if ($approver['kind'] === 'manager') {
                $this->notifications->notifyMany(
                    array_map(static fn (array $u): int => (int) $u['id'], $approver['users']),
                    'entry_escalated_manager',
                    $payload,
                    'entry_escalated_manager:' . $entryId,
                );
            }
            $this->entries->update($entryId, [
                'is_escalated' => 1,
                'escalated_at' => $now,
                'updated_at' => $now,
            ]);
            $this->entries->recordDeadlineEvent('escalated', $open['financialYear'], $open['month'], (int) $row['sales_employee_id'], $entryId, $now);
            $count++;
        }

        return $count;
    }

    /**
     * One notice per app login, plus one for each Super Admin, the first time
     * the job runs on or after the 15th. The 15th is still open (locked is
     * false). From the 16th the same notice, if it was missed, says the month
     * is locked. A second run the same month does not send again.
     *
     * @param array<string, mixed> $open
     */
    private function notifyMonthLock(array $open, bool $locked): int
    {
        $kind = 'month_locked';
        $sent = 0;
        $payload = [
            'financialYear' => $open['financialYear'],
            'month' => $open['month'],
            'lockDate' => MonthClock::entryDeadline($open['financialYear'], $open['month']),
            'locked' => $locked,
        ];
        $key = $kind . ':' . $open['financialYear'] . ':' . $open['month'];
        foreach ($this->entries->activeEmployeesWithEmail() as $employee) {
            $employeeId = (int) $employee['id'];
            if ($this->entries->recordedDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null)) {
                continue;
            }
            $this->notifications->notify((int) $employee['user_id'], $kind, $payload, $key);
            $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null, UtcTime::now());
            $sent++;
        }
        if (!$this->entries->recordedDeadlineEvent($kind, $open['financialYear'], $open['month'], null, null)) {
            $supers = $this->users->listActiveByRole('super_admin');
            $this->notifications->notifyMany(
                array_map(static fn (array $row): int => (int) $row['id'], $supers),
                $kind,
                $payload,
                $key,
            );
            $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], null, null, UtcTime::now());
            $sent += count($supers);
        }

        return $sent;
    }

    /** @param array<string, mixed> $open */
    private function stillNeedsSubmit(array $open, int $employeeId): bool
    {
        if (!$this->hasAssignedWork($open, $employeeId)) {
            return false;
        }
        $slots = count($this->entries->activeProductsForMonth($open['monthStart'])) * count($this->entries->assignedStockists($employeeId));

        return $this->submittedOrApprovedCount($open, $employeeId) < $slots;
    }

    /** @param array<string, mixed> $open */
    private function hasAssignedWork(array $open, int $employeeId): bool
    {
        return $this->entries->activeProductsForMonth($open['monthStart']) !== []
            && $this->entries->assignedStockists($employeeId) !== [];
    }

    /** @param array<string, mixed> $open */
    private function submittedOrApprovedCount(array $open, int $employeeId): int
    {
        $count = 0;
        foreach ($this->entries->forEmployeeMonth($open['financialYear'], $employeeId, $open['month']) as $row) {
            if (in_array($row['status'], ['submitted', 'approved'], true)) {
                $count++;
            }
        }

        return $count;
    }
}
