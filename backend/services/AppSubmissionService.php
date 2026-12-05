<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppEntryRepository;
use App\Repositories\BonusCalcRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Utils\HttpException;
use PDOException;

/**
 * Draft, submit, approve and reject of Sec. Qty + Closing Stock at the
 * bonus_calc_lines grain. Approved figures are written onto bonus_calc_lines
 * without touching extra_qty. The 15th ERP lock still applies.
 */
final class AppSubmissionService
{
    public function __construct(
        private readonly AppEntryRepository $entries = new AppEntryRepository(),
        private readonly BonusCalcRepository $bonus = new BonusCalcRepository(),
        private readonly AppApprover $approvers = new AppApprover(),
        private readonly AppNotificationService $notifications = new AppNotificationService(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
    ) {
    }

    /**
     * Counts for the Home boxes. Team counts are included only for a manager.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $employee
     * @return array<string, mixed>
     */
    public function homeSummary(array $actor, array $employee): array
    {
        $employeeId = (int) ($employee['id'] ?? ($actor['sales_employee_id'] ?? 0));
        $ownStockists = $employeeId > 0 ? count($this->entries->assignedStockists($employeeId)) : 0;
        $ownEntries = $employeeId > 0 ? $this->entries->countForEmployee($employeeId) : 0;
        $teamIds = $employeeId > 0 ? $this->approvers->downwardTeamIds($employeeId) : [];
        $summary = [
            'managesTeam' => $teamIds !== [],
            'ownStockists' => $ownStockists,
            'hasOwnSales' => $ownStockists > 0 || $ownEntries > 0,
        ];
        if ($teamIds !== []) {
            $summary['teamEmployees'] = count($teamIds);
            $summary['teamStockists'] = $this->entries->countStockistsForEmployees($teamIds);
        }

        return $summary;
    }

    /** @param array<string, mixed> $employee */
    public function stockists(array $employee): array
    {
        $rows = $this->entries->assignedStockists((int) $employee['id']);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'code' => $row['code'],
        ], $rows);
    }

    /**
     * @param array<string, mixed> $employee
     * @return array<string, mixed>
     */
    public function productsForStockist(array $employee, int $stockistId): array
    {
        $open = AppClock::openMonth();
        if (!$this->entries->stockistAssignedTo($stockistId, (int) $employee['id'])) {
            throw HttpException::notFound('Stockist not found.');
        }
        $products = $this->withRates($this->entries->activeProductsForMonth($open['monthStart']), $open);
        $existing = $this->index($this->entries->forEmployeeMonth($open['financialYear'], (int) $employee['id'], $open['month'], $stockistId));
        $items = [];
        foreach ($products as $product) {
            $entry = $existing[(int) $product['id']] ?? null;
            $items[] = $this->presentProduct($product, $entry, $open);
        }

        return [
            'month' => AppClock::monthPayload(),
            'stockistId' => $stockistId,
            'products' => $items,
        ];
    }

    /**
     * Save a draft (or update a rejected product) for the open month.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $input
     */
    public function saveDraft(array $user, array $employee, array $input): array
    {
        $open = AppClock::openMonth();
        $parsed = $this->parseLine($input);
        $row = $this->withSlot(
            $open['financialYear'],
            (int) $employee['id'],
            $open['month'],
            $parsed['stockistId'],
            $parsed['productId'],
            function (?array $current) use ($employee, $open, $parsed): array {
                $this->assertCanEdit($employee, $current, $open, $parsed['stockistId'], $parsed['productId']);
                $now = UtcTime::now();
                if ($current === null) {
                    try {
                        $id = $this->entries->insert([
                            'financial_year' => $open['financialYear'],
                            'month' => $open['month'],
                            'sales_employee_id' => (int) $employee['id'],
                            'stockist_id' => $parsed['stockistId'],
                            'product_id' => $parsed['productId'],
                            'sec_qty' => $parsed['secQty'],
                            'closing_stock' => $parsed['closingStock'],
                            'status' => 'draft',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } catch (PDOException $e) {
                        if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                            throw $e;
                        }
                        $current = $this->lockedSlot($open, (int) $employee['id'], $parsed);
                        $this->assertCanEdit($employee, $current, $open, $parsed['stockistId'], $parsed['productId']);
                        $id = (int) $current['id'];
                        $this->entries->update($id, $this->draftFields($current, $parsed, $now));
                    }
                } else {
                    $id = (int) $current['id'];
                    $this->entries->update($id, $this->draftFields($current, $parsed, $now));
                }

                return $this->entries->find($id) ?? throw HttpException::notFound('Entry not found.');
            },
        );

        return $this->presentEntry($row, $open);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $input
     */
    public function submit(array $user, array $employee, array $input): array
    {
        $open = AppClock::openMonth();
        $parsed = $this->parseLine($input, true);
        $outcome = $this->withSlot(
            $open['financialYear'],
            (int) $employee['id'],
            $open['month'],
            $parsed['stockistId'],
            $parsed['productId'],
            function (?array $current) use ($user, $employee, $open, $parsed): array {
                if (MonthClock::isEntryLocked($open['financialYear'], $open['month'])) {
                    throw new HttpException(409, 'month_locked', 'This month is locked.');
                }
                $sec = $parsed['secQty'] ?? ($current === null ? null : $this->qty($current['sec_qty'] ?? null));
                $closing = $parsed['closingStock'] ?? ($current === null ? null : $this->qty($current['closing_stock'] ?? null));
                if ($current !== null && ($current['status'] ?? '') === 'submitted') {
                    if ($this->sameQty($sec, $this->qty($current['sec_qty'] ?? null)) && $this->sameQty($closing, $this->qty($current['closing_stock'] ?? null))) {
                        return ['entry' => $current, 'fresh' => false];
                    }
                    throw new HttpException(409, 'already_submitted', 'This product has already been submitted.');
                }
                $this->assertCanEdit($employee, $current, $open, $parsed['stockistId'], $parsed['productId']);
                if ($sec === null || $closing === null) {
                    $qtyErrors = [];
                    if ($sec === null) {
                        $qtyErrors['secQty'] = 'Enter Sec. Qty to submit.';
                    }
                    if ($closing === null) {
                        $qtyErrors['closingStock'] = 'Enter Closing Stock to submit.';
                    }
                    throw HttpException::validation($qtyErrors);
                }
                $now = UtcTime::now();
                $fields = [
                    'sec_qty' => $sec,
                    'closing_stock' => $closing,
                    'status' => 'submitted',
                    'submitted_at' => $now,
                    'submitted_by' => (int) $user['id'],
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                    'updated_at' => $now,
                ];
                if ($current === null) {
                    try {
                        $id = $this->entries->insert($fields + [
                            'financial_year' => $open['financialYear'],
                            'month' => $open['month'],
                            'sales_employee_id' => (int) $employee['id'],
                            'stockist_id' => $parsed['stockistId'],
                            'product_id' => $parsed['productId'],
                            'is_late' => 0,
                            'is_escalated' => 0,
                            'created_at' => $now,
                        ]);
                    } catch (PDOException $e) {
                        if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                            throw $e;
                        }
                        $current = $this->lockedSlot($open, (int) $employee['id'], $parsed);
                        if (($current['status'] ?? '') === 'submitted') {
                            if ($this->sameQty($sec, $this->qty($current['sec_qty'] ?? null)) && $this->sameQty($closing, $this->qty($current['closing_stock'] ?? null))) {
                                return ['entry' => $current, 'fresh' => false];
                            }
                            throw new HttpException(409, 'already_submitted', 'This product has already been submitted.');
                        }
                        $this->assertCanEdit($employee, $current, $open, $parsed['stockistId'], $parsed['productId']);
                        $id = (int) $current['id'];
                        $this->entries->update($id, $fields);
                    }
                } else {
                    $id = (int) $current['id'];
                    $this->entries->update($id, $fields);
                }
                $entry = $this->entries->find($id) ?? throw HttpException::notFound('Entry not found.');
                $this->entries->recordEvent($id, 'submitted', (int) $user['id'], 'employee', null, $now);

                return ['entry' => $entry, 'fresh' => true];
            },
        );
        $entry = $outcome['entry'];
        if ($outcome['fresh']) {
            $approver = $this->approvers->resolve((int) $employee['id']);
            $this->notifications->notifyMany(
                array_map(static fn (array $row): int => (int) $row['id'], $approver['users']),
                'entry_submitted',
                [
                    'entryId' => (int) $entry['id'],
                    'salesEmployeeId' => (int) $employee['id'],
                    'stockistId' => $parsed['stockistId'],
                    'productId' => $parsed['productId'],
                    'financialYear' => $open['financialYear'],
                    'month' => $open['month'],
                ],
            );
            AuditLogger::record([
                'module' => 'app',
                'action' => 'submit',
                'targetType' => 'app_month_entry',
                'targetId' => (int) $entry['id'],
                'details' => ['stockistId' => $parsed['stockistId'], 'productId' => $parsed['productId']],
            ]);
        }

        return $this->presentEntry($entry, $open);
    }

    /**
     * Downward team for the signed-in manager, open month only.
     * An employee with no reports gets an empty list. Numbers are not included here.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function team(array $actor): array
    {
        $open = AppClock::openMonth();
        $actorEmployeeId = isset($actor['sales_employee_id']) ? (int) $actor['sales_employee_id'] : 0;
        $ids = $actorEmployeeId > 0 ? $this->approvers->downwardTeamIds($actorEmployeeId) : [];
        $products = $this->entries->activeProductsForMonth($open['monthStart']);
        $members = [];
        foreach ($ids as $id) {
            $employee = $this->employees->find($id);
            if ($employee === null) {
                continue;
            }
            $members[] = $this->presentTeamEmployee($employee) + $this->statusCounts($id, $open, $products);
        }
        usort($members, static fn (array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));

        return [
            'month' => AppClock::monthPayload(),
            'members' => $members,
        ];
    }

    /**
     * Read-only stockists and products for one person on the caller's team.
     * canEdit is always false: a manager never changes the employee's numbers.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function teamMember(array $actor, int $employeeId): array
    {
        $actorEmployeeId = isset($actor['sales_employee_id']) ? (int) $actor['sales_employee_id'] : 0;
        if ($actorEmployeeId === $employeeId) {
            throw HttpException::forbidden('Open your own entries from the Entry tab.', 'own_entry');
        }
        if (!$this->approvers->canViewTeamMember($actor, $employeeId)) {
            throw HttpException::forbidden('You can only view your team.', 'not_team');
        }
        $employee = $this->employees->find($employeeId) ?? throw HttpException::notFound('Employee not found.');
        $open = AppClock::openMonth();
        $products = $this->withRates($this->entries->activeProductsForMonth($open['monthStart']), $open);
        $entries = [];
        foreach ($this->entries->forEmployeeMonth($open['financialYear'], $employeeId, $open['month']) as $row) {
            $entries[(int) $row['stockist_id'] . ':' . (int) $row['product_id']] = $row;
        }
        $approval = $this->teamApprovalContext($actor, $employeeId, $open['monthStart']);
        $histories = $this->historyFor(array_map(static fn (array $row): int => (int) $row['id'], array_values($entries)));
        $groups = [];
        foreach ($this->entries->assignedStockists($employeeId) as $stockist) {
            $items = [];
            foreach ($products as $product) {
                $entry = $entries[(int) $stockist['id'] . ':' . (int) $product['id']] ?? null;
                $item = $this->presentProduct($product, $entry, $open);
                $item['canEdit'] = false;
                if (is_array($item['entry']) && $item['entry'] !== []) {
                    $item['entry']['canEdit'] = false;
                }
                $item['history'] = $histories[(int) ($entry['id'] ?? 0)] ?? [];
                $items[] = $item + $this->teamActionState($actor, $approval, (string) ($entry['status'] ?? 'missing'), $open['monthStart']);
            }
            $groups[] = [
                'id' => (int) $stockist['id'],
                'name' => $stockist['name'],
                'code' => $stockist['code'] ?? null,
                'products' => $items,
            ];
        }

        return [
            'month' => AppClock::monthPayload(),
            'employee' => $this->presentTeamEmployee($employee),
            'readOnly' => true,
            'canApproveEmployee' => $approval['canApprovePerson'] && $approval['window']['open'],
            'approveWindow' => $approval['window'],
            'stockists' => $groups,
        ];
    }

    /**
     * Who may approve this employee's open month from the app, and whether the
     * window is open. Same rules as the ERP approval detail (AppAdminService).
     *
     * @param array<string, mixed> $actor
     * @return array{canApprovePerson: bool, isImmediateApprover: bool, escalated: bool, window: array{open: bool, reason: ?string, label: string}}
     */
    private function teamApprovalContext(array $actor, int $employeeId, string $monthStart): array
    {
        $escalated = AppClock::shouldEscalate($monthStart);
        $permitted = Authorization::can($actor, 'app.approve') || Authorization::can($actor, 'app.admin');
        $canApprovePerson = $permitted && $this->approvers->canApprove($actor, $employeeId, $escalated);
        $isImmediate = $permitted && ($canApprovePerson || $this->approvers->canApprove($actor, $employeeId, false));

        return [
            'canApprovePerson' => $canApprovePerson,
            'isImmediateApprover' => $isImmediate,
            'escalated' => $escalated,
            'window' => AppAdminService::approveWindow($monthStart, $escalated),
        ];
    }

    /**
     * canApprove / canReject / disabledReason for one product on the Team
     * member screen. disabledCode is a stable code the app translates:
     * not_submitted, not_approver, approve_window_closed, month_locked, escalated.
     *
     * @param array<string, mixed> $actor
     * @param array{canApprovePerson: bool, isImmediateApprover: bool, escalated: bool, window: array{open: bool, reason: ?string, label: string}} $approval
     * @return array{canApprove: bool, canReject: bool, disabledReason: ?string, disabledCode: ?string}
     */
    private function teamActionState(array $actor, array $approval, string $status, string $monthStart): array
    {
        $act = AppAdminService::actionState($actor, $approval['canApprovePerson'], $approval['window'], $status, $monthStart, $approval['escalated']);
        $code = null;
        $reason = $act['reason'];
        if (!$act['canApprove']) {
            if ($status !== 'submitted') {
                $code = 'not_submitted';
            } elseif (!$approval['canApprovePerson'] && $approval['escalated'] && $approval['isImmediateApprover']) {
                // From day 11 the month is escalated: only Super Admin can still act.
                $code = 'escalated';
                $reason = 'Day 10 has passed. Only Super Admin can approve this month now.';
            } elseif (!$approval['canApprovePerson']) {
                $code = 'not_approver';
            } else {
                $code = (string) ($approval['window']['reason'] ?? 'approve_window_closed');
            }
        }

        return [
            'canApprove' => $act['canApprove'],
            'canReject' => $act['canReject'],
            'disabledReason' => $reason,
            'disabledCode' => $code,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function approve(array $actor, int $entryId): array
    {
        $entry = $this->entries->find($entryId) ?? throw HttpException::notFound('Entry not found.');
        $monthStart = MonthClock::monthStart((string) $entry['financial_year'], (int) $entry['month']);
        if (MonthClock::isEntryLocked((string) $entry['financial_year'], (int) $entry['month'])) {
            throw new HttpException(409, 'month_locked', 'This month is locked. Figures can no longer be approved.');
        }
        if ($entry['status'] !== 'submitted') {
            throw new HttpException(409, 'not_submittable', 'Only submitted figures can be approved.');
        }
        $escalated = (int) $entry['is_escalated'] === 1 || AppClock::shouldEscalate($monthStart);
        if (!$this->approvers->canApprove($actor, (int) $entry['sales_employee_id'], $escalated)) {
            throw HttpException::forbidden('You cannot approve this submission.', 'not_approver');
        }
        if (!AppClock::canManagerApprove($monthStart, $escalated)) {
            throw new HttpException(409, 'approve_window_closed', 'The approval window for this month is not open.');
        }
        $now = UtcTime::now();
        $entry = $this->entries->transaction(function () use ($actor, $entryId, $now): array {
            $locked = $this->entries->findForUpdate($entryId) ?? throw HttpException::notFound('Entry not found.');
            if ($locked['status'] !== 'submitted') {
                throw new HttpException(409, 'not_submittable', 'Only submitted figures can be approved.');
            }
            $this->entries->update($entryId, [
                'status' => 'approved',
                'approved_at' => $now,
                'approved_by' => (int) $actor['id'],
                'updated_at' => $now,
            ]);
            $this->entries->recordEvent($entryId, 'approved', (int) $actor['id'], self::approverRole($actor), null, $now);
            $locked['status'] = 'approved';
            $this->writeToBonusCalc($locked, $actor);

            return $locked;
        });
        $employeeUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId((int) $entry['sales_employee_id']);
        if ($employeeUser !== null) {
            $this->notifications->notify((int) $employeeUser['id'], 'entry_approved', [
                'entryId' => $entryId,
                'stockistId' => (int) $entry['stockist_id'],
                'productId' => (int) $entry['product_id'],
                'financialYear' => $entry['financial_year'],
                'month' => (int) $entry['month'],
            ]);
        }
        AuditLogger::record([
            'module' => 'app',
            'action' => 'approve',
            'targetType' => 'app_month_entry',
            'targetId' => $entryId,
        ]);

        return $this->presentEntry($this->entries->find($entryId), AppClock::describe($monthStart));
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function reject(array $actor, int $entryId, array $input): array
    {
        $entry = $this->entries->find($entryId) ?? throw HttpException::notFound('Entry not found.');
        $monthStart = MonthClock::monthStart((string) $entry['financial_year'], (int) $entry['month']);
        if (MonthClock::isEntryLocked((string) $entry['financial_year'], (int) $entry['month'])) {
            throw new HttpException(409, 'month_locked', 'This month is locked. Figures can no longer be rejected.');
        }
        if ($entry['status'] !== 'submitted') {
            throw new HttpException(409, 'not_submittable', 'Only submitted figures can be rejected.');
        }
        $escalated = (int) $entry['is_escalated'] === 1 || AppClock::shouldEscalate($monthStart);
        if (!$this->approvers->canApprove($actor, (int) $entry['sales_employee_id'], $escalated)) {
            throw HttpException::forbidden('You cannot reject this submission.', 'not_approver');
        }
        if (!AppClock::canManagerApprove($monthStart, $escalated)) {
            throw new HttpException(409, 'approve_window_closed', 'The approval window for this month is not open.');
        }
        $comment = isset($input['comment']) && is_string($input['comment']) ? trim($input['comment']) : '';
        if ($comment === '' || mb_strlen($comment) > 1000) {
            throw HttpException::validation(['comment' => 'Enter a comment of 1 to 1000 characters explaining the rejection.']);
        }
        $today = MonthClock::today()->format('Y-m-d');
        $until = AppClock::resubmitUntilDate($today, $monthStart);
        $now = UtcTime::now();
        $this->entries->transaction(function () use ($entryId, $actor, $comment, $until, $now): void {
            $locked = $this->entries->findForUpdate($entryId) ?? throw HttpException::notFound('Entry not found.');
            if ($locked['status'] !== 'submitted') {
                throw new HttpException(409, 'not_submittable', 'Only submitted figures can be rejected.');
            }
            $this->entries->update($entryId, [
                'status' => 'rejected',
                'rejected_at' => $now,
                'rejected_by' => (int) $actor['id'],
                'reject_reason' => $comment,
                'resubmit_until' => $until,
                'updated_at' => $now,
            ]);
            $this->entries->addComment($entryId, (int) $actor['id'], $comment, $now);
            $this->entries->recordEvent($entryId, 'rejected', (int) $actor['id'], self::approverRole($actor), $comment, $now);
        });
        $employeeUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId((int) $entry['sales_employee_id']);
        if ($employeeUser !== null) {
            $this->notifications->notify((int) $employeeUser['id'], 'entry_rejected', [
                'entryId' => $entryId,
                'stockistId' => (int) $entry['stockist_id'],
                'productId' => (int) $entry['product_id'],
                'financialYear' => $entry['financial_year'],
                'month' => (int) $entry['month'],
                'resubmitUntil' => $until,
            ]);
        }
        AuditLogger::record([
            'module' => 'app',
            'action' => 'reject',
            'targetType' => 'app_month_entry',
            'targetId' => $entryId,
        ]);

        return $this->presentEntry($this->entries->find($entryId), AppClock::describe($monthStart));
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function addComment(array $actor, int $entryId, array $input): array
    {
        $entry = $this->entries->find($entryId) ?? throw HttpException::notFound('Entry not found.');
        $actorEmployeeId = isset($actor['sales_employee_id']) ? (int) $actor['sales_employee_id'] : 0;
        $isOwner = $actorEmployeeId > 0 && $actorEmployeeId === (int) $entry['sales_employee_id'];
        $canSee = $isOwner || $this->approvers->canViewTeamMember($actor, (int) $entry['sales_employee_id']);
        if (!$canSee) {
            throw HttpException::forbidden();
        }
        $body = isset($input['body']) && is_string($input['body']) ? trim($input['body']) : '';
        if ($body === '' || mb_strlen($body) > 2000) {
            throw HttpException::validation(['body' => 'Enter a comment of 1 to 2000 characters.']);
        }
        $id = $this->entries->addComment($entryId, (int) $actor['id'], $body, UtcTime::now());
        $notice = $this->commentNotice($actor, $entry, $id, $body);
        if ($isOwner) {
            $approver = $this->approvers->resolve((int) $entry['sales_employee_id']);
            $this->notifications->notifyMany(
                array_map(static fn (array $row): int => (int) $row['id'], $approver['users']),
                'entry_comment',
                $notice,
            );
        } else {
            $employeeUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId((int) $entry['sales_employee_id']);
            if ($employeeUser !== null) {
                $this->notifications->notify((int) $employeeUser['id'], 'entry_comment', $notice);
            }
        }

        return $this->presentComments($entryId);
    }

    public function comments(array $actor, int $entryId): array
    {
        $entry = $this->entries->find($entryId) ?? throw HttpException::notFound('Entry not found.');
        $actorEmployeeId = isset($actor['sales_employee_id']) ? (int) $actor['sales_employee_id'] : 0;
        $isOwner = $actorEmployeeId > 0 && $actorEmployeeId === (int) $entry['sales_employee_id'];
        if (!$isOwner && !$this->approvers->canViewTeamMember($actor, (int) $entry['sales_employee_id'])) {
            throw HttpException::forbidden();
        }

        return $this->presentComments($entryId);
    }

    /** @return list<array<string, mixed>> */
    public function queue(array $actor): array
    {
        if (!Authorization::can($actor, 'app.approve') && !Authorization::can($actor, 'app.admin')) {
            throw HttpException::forbidden();
        }
        $open = AppClock::openMonth();
        $rows = $this->entries->submittedForMonth($open['financialYear'], $open['month']);
        $out = [];
        foreach ($rows as $row) {
            if ($row['status'] !== 'submitted') {
                continue;
            }
            $escalated = (int) $row['is_escalated'] === 1 || AppClock::shouldEscalate($open['monthStart']);
            if (!$this->approvers->canApprove($actor, (int) $row['sales_employee_id'], $escalated)) {
                continue;
            }
            $out[] = $this->presentEntry($row, $open);
        }

        return $out;
    }

    /**
     * Called after an office Bonus Calc edit of Sec. Qty or Closing Stock.
     * Notifies the employee; no re-approval is required.
     *
     * @param array<string, mixed>|null $actor
     */
    public function onOfficeEdit(string $year, int $employeeId, int $month, int $stockistId, int $productId, ?string $oldSec, ?string $newSec, ?string $oldClosing, ?string $newClosing, ?array $actor): void
    {
        if ($oldSec === $newSec && $oldClosing === $newClosing) {
            return;
        }
        $entry = $this->entries->findSlot($year, $employeeId, $month, $stockistId, $productId);
        if ($entry === null || $entry['status'] !== 'approved') {
            return;
        }
        $this->entries->update((int) $entry['id'], [
            'sec_qty' => $newSec,
            'closing_stock' => $newClosing,
            'office_edited_at' => UtcTime::now(),
            'office_edited_by' => isset($actor['id']) ? (int) $actor['id'] : null,
            'updated_at' => UtcTime::now(),
        ]);
        $employeeUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId($employeeId);
        if ($employeeUser !== null) {
            $this->notifications->notify((int) $employeeUser['id'], 'office_edit', [
                'entryId' => (int) $entry['id'],
                'stockistId' => $stockistId,
                'productId' => $productId,
                'financialYear' => $year,
                'month' => $month,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $open
     * @param array{stockistId: int, productId: int, secQty: ?string, closingStock: ?string} $parsed
     * @return array<string, mixed>
     */
    private function lockedSlot(array $open, int $employeeId, array $parsed): array
    {
        return $this->entries->findSlotForUpdate(
            $open['financialYear'],
            $employeeId,
            $open['month'],
            $parsed['stockistId'],
            $parsed['productId'],
        ) ?? throw HttpException::notFound('Entry not found.');
    }

    /**
     * @param array<string, mixed>|null $current
     * @param array{stockistId: int, productId: int, secQty: ?string, closingStock: ?string} $parsed
     * @return array<string, mixed>
     */
    private function draftFields(?array $current, array $parsed, string $now): array
    {
        $fields = [
            'sec_qty' => $parsed['secQty'] ?? $this->qty($current['sec_qty'] ?? null),
            'closing_stock' => $parsed['closingStock'] ?? $this->qty($current['closing_stock'] ?? null),
            'updated_at' => $now,
        ];
        $status = $current['status'] ?? 'draft';
        if ($status === 'rejected' || $status === 'draft') {
            $fields['status'] = $status;
        }

        return $fields;
    }

    /**
     * @param callable(?array<string, mixed>): mixed $work
     */
    private function withSlot(string $year, int $employeeId, int $month, int $stockistId, int $productId, callable $work): mixed
    {
        $run = function () use ($year, $employeeId, $month, $stockistId, $productId, $work): mixed {
            $current = $this->entries->findSlotForUpdate($year, $employeeId, $month, $stockistId, $productId);

            return $work($current);
        };
        try {
            return $this->entries->transaction($run);
        } catch (PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? 0);
            if ($code === 1213 || $code === 1205) {
                return $this->entries->transaction($run);
            }
            throw $e;
        }
    }

    private function sameQty(?string $left, ?string $right): bool
    {
        return $this->canonQty($left) === $this->canonQty($right);
    }

    private function canonQty(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (preg_match('/^\d+(\.\d{1,2})?$/', $value) !== 1) {
            return $value;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @param array<string, mixed> $employee
     * @return array{id: int, name: ?string, employeeCode: mixed, designation: mixed}
     */
    private function presentTeamEmployee(array $employee): array
    {
        $name = SalesEmployeeService::fullName(
            isset($employee['first_name']) ? (string) $employee['first_name'] : null,
            isset($employee['last_name']) ? (string) $employee['last_name'] : null,
        );

        return [
            'id' => (int) $employee['id'],
            'name' => $name ?? ($employee['name'] ?? null),
            'employeeCode' => $employee['employee_code'] ?? null,
            'designation' => $employee['designation'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $open
     * @param list<array<string, mixed>> $products
     * @return array{stockistCount: int, counts: array{missing: int, draft: int, submitted: int, approved: int, rejected: int}}
     */
    private function statusCounts(int $employeeId, array $open, array $products): array
    {
        $stockists = $this->entries->assignedStockists($employeeId);
        $entries = [];
        foreach ($this->entries->forEmployeeMonth($open['financialYear'], $employeeId, $open['month']) as $row) {
            $entries[(int) $row['stockist_id'] . ':' . (int) $row['product_id']] = (string) $row['status'];
        }
        $counts = ['missing' => 0, 'draft' => 0, 'submitted' => 0, 'approved' => 0, 'rejected' => 0];
        foreach ($stockists as $stockist) {
            foreach ($products as $product) {
                $status = $entries[(int) $stockist['id'] . ':' . (int) $product['id']] ?? 'missing';
                if (!isset($counts[$status])) {
                    $status = 'missing';
                }
                $counts[$status]++;
            }
        }

        return ['stockistCount' => count($stockists), 'counts' => $counts];
    }

    /**
     * @param array<string, mixed> $employee
     * @param array<string, mixed>|null $current
     * @param array<string, mixed> $open
     */
    private function assertCanEdit(array $employee, ?array $current, array $open, int $stockistId, int $productId): void
    {
        if (!$this->entries->stockistAssignedTo($stockistId, (int) $employee['id'])) {
            throw HttpException::validation(['stockistId' => 'That stockist is not assigned to you.']);
        }
        $product = $this->entries->product($productId);
        if ($product === null || $product['deleted_at'] !== null) {
            throw HttpException::validation(['productId' => 'Choose a product from the product list.']);
        }
        if (substr((string) $product['introduced_from'], 0, 10) > $open['monthStart']) {
            throw HttpException::validation(['productId' => 'This product is not introduced in the open month.']);
        }
        if (MonthClock::isEntryLocked($open['financialYear'], $open['month'])) {
            throw new HttpException(409, 'month_locked', 'This month is locked.');
        }
        $resubmitUntil = $current['resubmit_until'] ?? null;
        $status = $current['status'] ?? 'draft';
        if ($status === 'approved') {
            throw new HttpException(409, 'already_approved', 'Approved figures can only be changed in ERP until the 15th.');
        }
        if ($status === 'submitted') {
            throw new HttpException(409, 'already_submitted', 'This product has already been submitted.');
        }
        if ($status === 'rejected') {
            if (!AppClock::canEmployeeSubmit($open['monthStart'], is_string($resubmitUntil) ? $resubmitUntil : null)) {
                throw new HttpException(409, 'resubmit_closed', 'The 2-day resubmit window for this product has ended.');
            }

            return;
        }
        if (!AppClock::canEmployeeSubmit($open['monthStart'])) {
            throw new HttpException(409, 'submit_closed', 'The day-5 submit deadline has passed. The office can still enter figures in ERP until the 15th.');
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{stockistId: int, productId: int, secQty: ?string, closingStock: ?string}
     */
    private function parseLine(array $input, bool $forSubmit = false): array
    {
        $errors = [];
        Input::onlyFields($input, ['stockistId', 'productId', 'secQty', 'closingStock', 'entryId'], $errors);
        $stockistId = isset($input['stockistId']) && is_numeric($input['stockistId']) ? (int) $input['stockistId'] : 0;
        $productId = isset($input['productId']) && is_numeric($input['productId']) ? (int) $input['productId'] : 0;
        if ($stockistId < 1) {
            $errors['stockistId'] = 'Choose a stockist.';
        }
        if ($productId < 1) {
            $errors['productId'] = 'Choose a product.';
        }
        $sec = $this->parseQty($input['secQty'] ?? null, 'secQty', $errors, $forSubmit && array_key_exists('secQty', $input));
        $closing = $this->parseQty($input['closingStock'] ?? null, 'closingStock', $errors, $forSubmit && array_key_exists('closingStock', $input));
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return ['stockistId' => $stockistId, 'productId' => $productId, 'secQty' => $sec, 'closingStock' => $closing];
    }

    /** @param array<string, string> $errors */
    private function parseQty(mixed $raw, string $field, array &$errors, bool $required = false): ?string
    {
        if ($raw === null || $raw === '') {
            if ($required) {
                $errors[$field] = 'Enter a quantity.';
            }

            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            $raw = (string) $raw;
        }
        if (!is_string($raw) || !preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            $errors[$field] = 'Enter a quantity of 0 or more, with up to two decimals.';

            return null;
        }

        return $raw;
    }

    private function qty(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? $value : (string) $value;
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed>|null $actor
     */
    private function writeToBonusCalc(array $entry, ?array $actor): void
    {
        $year = (string) $entry['financial_year'];
        $employeeId = (int) $entry['sales_employee_id'];
        $month = (int) $entry['month'];
        $stockistId = (int) $entry['stockist_id'];
        $productId = (int) $entry['product_id'];
        $existingRow = $this->bonus->activeRowForEmployee($year, $employeeId);
        if ($existingRow === null) {
            $this->bonus->insertRowFor($year, $employeeId);
        }
        $lines = $this->bonus->linesForMonthForUpdate($year, $employeeId, $month);
        $slot = null;
        foreach ($lines as $line) {
            if ((int) $line['stockist_id'] === $stockistId && (int) $line['product_id'] === $productId) {
                $slot = $line;
                break;
            }
        }
        $product = $this->entries->product($productId);
        $products = $product !== null ? $this->withRates([$product], AppClock::describe(MonthClock::monthStart($year, $month))) : [];
        $product = $products[0] ?? $product;
        $sec = $this->qty($entry['sec_qty']);
        $closing = $this->qty($entry['closing_stock']);
        if ($slot === null) {
            if ($product === null) {
                throw HttpException::notFound('Product not found.');
            }
            $id = $this->bonus->insertLine([
                'financial_year' => $year,
                'sales_employee_id' => $employeeId,
                'month' => $month,
                'stockist_id' => $stockistId,
                'product_id' => $productId,
                'product_name' => (string) $product['name'],
                'packaging_unit' => $product['packaging_unit'] ?? null,
                'mrp' => $product['mrp'] ?? null,
                'ptr' => $product['ptr'] ?? null,
                'pts' => $product['pts'] ?? null,
                'scheme' => $product['scheme'] ?? null,
                'net_rate' => $product['net_rate'] ?? null,
                'sec_qty' => $sec,
                'extra_qty' => null,
                'closing_stock' => $closing,
            ]);
            EntityHistory::recordDiff('bonus_calc_line', $id, (string) $product['name'], [], [
                'Sec. qty' => $sec,
                'Closing stock' => $closing,
            ], isset($actor['id']) ? (int) $actor['id'] : null);
        } else {
            $this->bonus->updateLineQuantities((int) $slot['id'], [
                'sec_qty' => $sec,
                'closing_stock' => $closing,
            ]);
            EntityHistory::recordDiff('bonus_calc_line', (int) $slot['id'], (string) ($slot['product_name'] ?? $product['name'] ?? ''), [
                'Sec. qty' => $this->qty($slot['sec_qty'] ?? null),
                'Closing stock' => $this->qty($slot['closing_stock'] ?? null),
            ], [
                'Sec. qty' => $sec,
                'Closing stock' => $closing,
            ], isset($actor['id']) ? (int) $actor['id'] : null);
        }
    }

    /**
     * @param list<array<string, mixed>> $products
     * @param array<string, mixed> $open
     * @return list<array<string, mixed>>
     */
    /**
     * @param list<array<string, mixed>> $products
     * @param array<string, mixed> $open
     * @return list<array<string, mixed>>
     */
    public function productsWithRates(array $products, array $open): array
    {
        return $this->withRates($products, $open);
    }

    private function withRates(array $products, array $open): array
    {
        if ($products === []) {
            return $products;
        }
        $book = ProductRateBook::load(array_map(static fn (array $p): int => (int) $p['id'], $products));
        foreach ($products as $i => $product) {
            $products[$i] = $book->apply($product, $open['monthStart']);
        }

        return $products;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function index(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['product_id']] = $row;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $product
     * @param array<string, mixed>|null $entry
     * @param array<string, mixed> $open
     */
    private function presentProduct(array $product, ?array $entry, array $open): array
    {
        $presented = $entry !== null ? $this->presentEntry($entry, $open) : null;
        $comments = [];
        if (is_array($presented) && isset($presented['id'])) {
            $comments = $this->presentComments((int) $presented['id'])['comments'];
        }

        return [
            'id' => (int) $product['id'],
            'name' => $product['name'],
            'code' => $product['code'] ?? null,
            'packagingUnit' => $product['packaging_unit'] ?? null,
            'rates' => [
                'mrp' => $product['mrp'] ?? null,
                'ptr' => $product['ptr'] ?? null,
                'pts' => $product['pts'] ?? null,
                'scheme' => $product['scheme'] ?? null,
                'netRate' => $product['net_rate'] ?? null,
            ],
            'canEdit' => $presented['canEdit'] ?? $this->canEditEntry(null, $open),
            'entry' => $presented,
            'comments' => $comments,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function commentNotice(array $actor, array $entry, int $commentId, string $body): array
    {
        return [
            'entryId' => (int) $entry['id'],
            'commentId' => $commentId,
            'stockistId' => (int) $entry['stockist_id'],
            'productId' => (int) $entry['product_id'],
            'authorName' => trim((string) ($actor['name'] ?? '')),
            'productName' => $this->entries->productLabel((int) $entry['product_id']),
            'snippet' => $this->commentSnippet($body),
        ];
    }

    private function commentSnippet(string $body): string
    {
        $flat = trim((string) (preg_replace('/\s+/u', ' ', $body) ?? $body));
        if (mb_strlen($flat) <= 80) {
            return $flat;
        }

        return rtrim(mb_substr($flat, 0, 77)) . '...';
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $open
     */
    public function presentEntry(?array $entry, array $open): array
    {
        if ($entry === null) {
            return [];
        }

        return [
            'id' => (int) $entry['id'],
            'financialYear' => $entry['financial_year'],
            'month' => (int) $entry['month'],
            'salesEmployeeId' => (int) $entry['sales_employee_id'],
            'stockistId' => (int) $entry['stockist_id'],
            'productId' => (int) $entry['product_id'],
            'secQty' => $this->qty($entry['sec_qty'] ?? null),
            'closingStock' => $this->qty($entry['closing_stock'] ?? null),
            'status' => $entry['status'],
            'submittedAt' => UtcTime::iso(isset($entry['submitted_at']) && $entry['submitted_at'] !== null ? (string) $entry['submitted_at'] : null),
            'approvedAt' => UtcTime::iso(isset($entry['approved_at']) && $entry['approved_at'] !== null ? (string) $entry['approved_at'] : null),
            'rejectedAt' => UtcTime::iso(isset($entry['rejected_at']) && $entry['rejected_at'] !== null ? (string) $entry['rejected_at'] : null),
            'rejectReason' => $entry['reject_reason'] ?? null,
            'resubmitUntil' => $entry['resubmit_until'] ?? null,
            'isLate' => (int) ($entry['is_late'] ?? 0) === 1,
            'isEscalated' => (int) ($entry['is_escalated'] ?? 0) === 1,
            'officeEditedAt' => UtcTime::iso(isset($entry['office_edited_at']) && $entry['office_edited_at'] !== null ? (string) $entry['office_edited_at'] : null),
            'canResubmit' => $entry['status'] === 'rejected' && AppClock::canEmployeeSubmit($open['monthStart'], isset($entry['resubmit_until']) ? (string) $entry['resubmit_until'] : null),
            'canEdit' => $this->canEditEntry($entry, $open),
        ];
    }

    /** @param array<string, mixed>|null $entry @param array<string, mixed> $open */
    private function canEditEntry(?array $entry, array $open): bool
    {
        $status = $entry['status'] ?? 'draft';
        if (in_array($status, ['submitted', 'approved'], true)) {
            return false;
        }
        if ($status === 'rejected') {
            $until = isset($entry['resubmit_until']) ? (string) $entry['resubmit_until'] : null;

            return AppClock::canEmployeeSubmit($open['monthStart'], $until);
        }

        return AppClock::canEmployeeSubmit($open['monthStart']);
    }

    /** Role shown in the history for someone approving or rejecting: Super Admin, otherwise Manager. */
    private static function approverRole(array $actor): string
    {
        return ($actor['role_slug'] ?? '') === 'super_admin' ? 'super_admin' : 'manager';
    }

    /**
     * Dated history per entry, oldest first: submitted, approved or rejected (with
     * who, when, role and the reject reason) and the comments people posted.
     * The comment saved with a rejection is shown once, as the rejection's reason.
     *
     * @param list<int> $entryIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function historyFor(array $entryIds): array
    {
        $buckets = [];
        $rejections = [];
        foreach ($this->entries->eventsForEntries($entryIds) as $row) {
            $entryId = (int) $row['entry_id'];
            $buckets[$entryId][] = [
                'sort' => [(string) $row['occurred_at'], 0, (int) $row['id']],
                'item' => [
                    'kind' => (string) $row['event'],
                    'at' => UtcTime::iso((string) $row['occurred_at']),
                    'actorName' => $row['actor_name'] ?? null,
                    'actorRole' => $row['actor_role'] ?? null,
                    'note' => $row['note'] ?? null,
                ],
            ];
            if ($row['event'] === 'rejected') {
                $rejections[$entryId . '|' . (int) ($row['actor_user_id'] ?? 0) . '|' . (string) $row['occurred_at']] = (string) ($row['note'] ?? '');
            }
        }
        foreach ($this->entries->commentsForEntries($entryIds) as $row) {
            $entryId = (int) $row['entry_id'];
            $key = $entryId . '|' . (int) $row['author_user_id'] . '|' . (string) $row['created_at'];
            if (($rejections[$key] ?? null) === (string) $row['body']) {
                continue;
            }
            $buckets[$entryId][] = [
                'sort' => [(string) $row['created_at'], 1, (int) $row['id']],
                'item' => [
                    'kind' => 'comment',
                    'at' => UtcTime::iso((string) $row['created_at']),
                    'actorName' => $row['author_name'] ?? null,
                    'actorRole' => $row['author_role'] ?? null,
                    'note' => $row['body'],
                ],
            ];
        }
        $out = [];
        foreach ($buckets as $entryId => $list) {
            usort($list, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
            $seenReject = false;
            $items = [];
            foreach ($list as $bucket) {
                $item = $bucket['item'];
                if ($item['kind'] === 'rejected') {
                    $seenReject = true;
                }
                if ($item['kind'] === 'submitted') {
                    $item['isResubmission'] = $seenReject;
                }
                $items[] = $item;
            }
            $out[$entryId] = $items;
        }

        return $out;
    }

    public function presentComments(int $entryId): array
    {
        $rows = $this->entries->comments($entryId);

        return ['comments' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'authorUserId' => (int) $row['author_user_id'],
            'authorName' => $row['author_name'],
            'body' => $row['body'],
            'createdAt' => UtcTime::iso($row['created_at'] ?? null),
        ], $rows)];
    }
}
