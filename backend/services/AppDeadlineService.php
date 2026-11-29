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
            $userId = (int) $employee['user_id'];
            $this->notifications->notify($userId, $kind, [
                'financialYear' => $open['financialYear'],
                'month' => $open['month'],
                'submitDeadline' => AppClock::submitDeadlineDate($open['monthStart']),
            ]);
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
            $rows = $this->entries->forEmployeeMonth($open['financialYear'], $employeeId, $open['month']);
            $submitted = 0;
            foreach ($rows as $row) {
                if (in_array($row['status'], ['submitted', 'approved'], true)) {
                    $submitted++;
                }
            }
            // Missed if they have no submitted/approved products at all.
            if ($submitted > 0) {
                $this->entries->recordDeadlineEvent($kind, $open['financialYear'], $open['month'], $employeeId, null, UtcTime::now());
                continue;
            }
            $this->notifications->notifyMany($superIds, $kind, [
                'salesEmployeeId' => $employeeId,
                'financialYear' => $open['financialYear'],
                'month' => $open['month'],
            ]);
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
            $this->entries->update($entryId, [
                'is_escalated' => 1,
                'escalated_at' => $now,
                'updated_at' => $now,
            ]);
            $this->entries->recordDeadlineEvent('escalated', $open['financialYear'], $open['month'], (int) $row['sales_employee_id'], $entryId, $now);
            $this->notifications->notifyMany($superIds, 'entry_escalated', [
                'entryId' => $entryId,
                'salesEmployeeId' => (int) $row['sales_employee_id'],
                'financialYear' => $open['financialYear'],
                'month' => (int) $row['month'],
            ]);
            $approver = $this->approvers->resolve((int) $row['sales_employee_id']);
            if ($approver['kind'] === 'manager') {
                $this->notifications->notifyMany(
                    array_map(static fn (array $u): int => (int) $u['id'], $approver['users']),
                    'entry_escalated_manager',
                    ['entryId' => $entryId],
                );
            }
            $count++;
        }

        return $count;
    }
}
