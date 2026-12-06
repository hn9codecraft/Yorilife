<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppEntryRepository;
use App\Repositories\BonusCalcRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Repositories\UserRepository;
use App\Utils\HttpException;
use PDOException;

/**
 * Draft and submit of Sec. Qty + Closing Stock at the bonus_calc_lines grain.
 * There is no approval: Submit writes the two figures straight onto
 * bonus_calc_lines (extra_qty is never touched), and every re-submit updates
 * that row again. A draft is never written to Bonus Calc.
 *
 * Status shown to people:
 * - the employee's own entry: "draft" or "submitted";
 * - managers and Super Admin: "pending" (not started or draft) or "submitted".
 * Old rows keep their stored status and are mapped in code: "approved" is
 * submitted; "rejected" is submitted when both figures are present, otherwise
 * pending (draft).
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
     * True when the stored row counts as Submitted: status submitted or approved,
     * or an old rejected row that still has both figures.
     *
     * @param array<string, mixed>|null $entry
     */
    public static function isSubmitted(?array $entry): bool
    {
        if ($entry === null || $entry === []) {
            return false;
        }
        $status = (string) ($entry['status'] ?? 'draft');
        if ($status === 'submitted' || $status === 'approved') {
            return true;
        }
        if ($status === 'rejected') {
            return ($entry['sec_qty'] ?? null) !== null && ($entry['sec_qty'] ?? '') !== ''
                && ($entry['closing_stock'] ?? null) !== null && ($entry['closing_stock'] ?? '') !== '';
        }

        return false;
    }

    /**
     * Read-only status for managers and Super Admin: "submitted" or "pending".
     *
     * @param array<string, mixed>|null $entry
     */
    public static function reviewStatus(?array $entry): string
    {
        return self::isSubmitted($entry) ? 'submitted' : 'pending';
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
     * Save a draft for the open month. One value is enough. A draft is never
     * written to Bonus Calc. A product that is already submitted is changed by
     * submitting again, not by saving a draft (409 already_submitted).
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
                $this->assertCanEdit($employee, $open, $parsed['stockistId'], $parsed['productId']);
                $this->assertDraftable($current);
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
                        $this->assertDraftable($current);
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
     * Submit or re-submit one product. Both Sec. Qty and Closing Stock are
     * required (a value missing from the body is taken from the saved draft).
     * The figures go straight onto bonus_calc_lines in the same transaction.
     * Re-submitting the same figures changes nothing.
     *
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
                $this->assertCanEdit($employee, $open, $parsed['stockistId'], $parsed['productId']);
                $sec = $parsed['secQty'] ?? ($current === null ? null : $this->qty($current['sec_qty'] ?? null));
                $closing = $parsed['closingStock'] ?? ($current === null ? null : $this->qty($current['closing_stock'] ?? null));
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
                $wasSubmitted = self::isSubmitted($current);
                if ($wasSubmitted
                    && $this->sameQty($sec, $this->qty($current['sec_qty'] ?? null))
                    && $this->sameQty($closing, $this->qty($current['closing_stock'] ?? null))) {
                    // Nothing changed. Make sure Bonus Calc has these figures (no-op when it already does).
                    $this->writeToBonusCalc($current, $user);

                    return ['entry' => $current, 'changed' => false, 'resubmit' => true];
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
                    'resubmit_until' => null,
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
                        $wasSubmitted = self::isSubmitted($current);
                        $id = (int) $current['id'];
                        $this->entries->update($id, $fields);
                    }
                } else {
                    $id = (int) $current['id'];
                    $this->entries->update($id, $fields);
                }
                $entry = $this->entries->find($id) ?? throw HttpException::notFound('Entry not found.');
                $this->writeToBonusCalc($entry, $user);

                return ['entry' => $entry, 'changed' => true, 'resubmit' => $wasSubmitted];
            },
        );
        $entry = $outcome['entry'];
        if ($outcome['changed']) {
            AuditLogger::record([
                'module' => 'app',
                'action' => $outcome['resubmit'] ? 'resubmit' : 'submit',
                'targetType' => 'app_month_entry',
                'targetId' => (int) $entry['id'],
                'details' => ['stockistId' => $parsed['stockistId'], 'productId' => $parsed['productId']],
            ]);
        }

        return $this->presentEntry($entry, $open);
    }

    /**
     * Downward team for the signed-in manager, open month only, with a
     * read-only Pending / Submitted count per person. An employee with no
     * reports gets an empty list. Numbers are not included here.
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
     * Each product has status "pending" or "submitted". Pending figures (drafts)
     * are hidden. A manager never changes the employee's numbers.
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
        $groups = [];
        foreach ($this->entries->assignedStockists($employeeId) as $stockist) {
            $items = [];
            foreach ($products as $product) {
                $entry = $entries[(int) $stockist['id'] . ':' . (int) $product['id']] ?? null;
                $item = $this->presentProduct($product, $entry, $open);
                $item['canEdit'] = false;
                $item['status'] = self::reviewStatus($entry);
                if (is_array($item['entry']) && $item['entry'] !== []) {
                    $item['entry'] = $this->forReviewer($item['entry'], $entry);
                }
                $items[] = $item;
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
            'stockists' => $groups,
        ];
    }

    /**
     * An entry as a manager or Super Admin sees it: never editable by them,
     * and the figures of a pending (draft) entry are hidden.
     *
     * @param array<string, mixed> $presented
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>
     */
    public function forReviewer(array $presented, ?array $row): array
    {
        $presented['canEdit'] = false;
        if (!self::isSubmitted($row)) {
            $presented['secQty'] = null;
            $presented['closingStock'] = null;
        }

        return $presented;
    }

    /**
     * Super Admin correction of a submitted entry from the ERP. Updates the
     * entry and its bonus_calc_lines row, writes the audit log and Change
     * History, and notifies the employee and their manager (the nearest filled
     * manager designation above with an active login).
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{entry: array<string, mixed>, changed: bool}
     */
    public function adminEdit(array $actor, int $entryId, array $input): array
    {
        if (($actor['role_slug'] ?? '') !== 'super_admin') {
            throw HttpException::forbidden('Only Super Admin can edit submitted figures.');
        }
        $errors = [];
        Input::onlyFields($input, ['secQty', 'closingStock'], $errors);
        $sec = $this->parseQty($input['secQty'] ?? null, 'secQty', $errors, true);
        $closing = $this->parseQty($input['closingStock'] ?? null, 'closingStock', $errors, true);
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $now = UtcTime::now();
        $outcome = $this->entries->transaction(function () use ($actor, $entryId, $sec, $closing, $now): array {
            $locked = $this->entries->findForUpdate($entryId) ?? throw HttpException::notFound('Entry not found.');
            if (!self::isSubmitted($locked)) {
                throw new HttpException(409, 'not_submitted', 'Only submitted figures can be edited.');
            }
            $old = [
                'secQty' => $this->qty($locked['sec_qty'] ?? null),
                'closingStock' => $this->qty($locked['closing_stock'] ?? null),
            ];
            if ($this->sameQty($sec, $old['secQty']) && $this->sameQty($closing, $old['closingStock'])) {
                // Nothing changed on the entry. Still copy these figures to Bonus Calc
                // (no-op when the line already matches), the same as a no-change resubmit.
                // Do not notify, write an admin_edit audit, or stamp office_edited_at.
                $this->writeToBonusCalc($locked, $actor);

                return ['entry' => $locked, 'old' => $old, 'changed' => false];
            }
            $this->entries->update($entryId, [
                'sec_qty' => $sec,
                'closing_stock' => $closing,
                'office_edited_at' => $now,
                'office_edited_by' => (int) $actor['id'],
                'updated_at' => $now,
            ]);
            $entry = $this->entries->find($entryId) ?? throw HttpException::notFound('Entry not found.');
            $this->writeToBonusCalc($entry, $actor);

            return ['entry' => $entry, 'old' => $old, 'changed' => true];
        });
        $entry = $outcome['entry'];
        if ($outcome['changed']) {
            $new = [
                'secQty' => $this->qty($entry['sec_qty'] ?? null),
                'closingStock' => $this->qty($entry['closing_stock'] ?? null),
            ];
            $employeeId = (int) $entry['sales_employee_id'];
            $monthStart = MonthClock::monthStart((string) $entry['financial_year'], (int) $entry['month']);
            $payload = [
                'entryId' => (int) $entry['id'],
                'salesEmployeeId' => $employeeId,
                'employeeName' => $this->employeeName($employeeId),
                'stockistId' => (int) $entry['stockist_id'],
                'stockistName' => $this->entries->stockistLabel((int) $entry['stockist_id']),
                'productId' => (int) $entry['product_id'],
                'productName' => $this->entries->productLabel((int) $entry['product_id']),
                'financialYear' => (string) $entry['financial_year'],
                'month' => (int) $entry['month'],
                'monthLabel' => MonthClock::label($monthStart),
                'old' => $outcome['old'],
                'new' => $new,
            ];
            $recipients = [];
            $employeeUser = (new UserRepository())->findBySalesEmployeeId($employeeId);
            if ($employeeUser !== null && ($employeeUser['status'] ?? '') === 'active') {
                $recipients[] = (int) $employeeUser['id'];
            }
            $manager = $this->approvers->resolve($employeeId);
            if (($manager['kind'] ?? '') === 'manager') {
                foreach ($manager['users'] as $row) {
                    $recipients[] = (int) $row['id'];
                }
            }
            $this->notifications->notifyMany($recipients, 'entry_edited_by_admin', $payload);
            AuditLogger::record([
                'module' => 'app',
                'action' => 'admin_edit',
                'targetType' => 'app_month_entry',
                'targetId' => (int) $entry['id'],
                'details' => [
                    'financialYear' => $payload['financialYear'],
                    'month' => $payload['month'],
                    'salesEmployeeId' => $employeeId,
                    'stockistId' => $payload['stockistId'],
                    'productId' => $payload['productId'],
                    'old' => $outcome['old'],
                    'new' => $new,
                ],
            ]);
        }
        $presented = $this->presentEntry($entry, AppClock::describe(MonthClock::monthStart((string) $entry['financial_year'], (int) $entry['month'])));
        $presented['canEdit'] = false;

        return ['entry' => $presented, 'changed' => $outcome['changed']];
    }

    /**
     * Called after an office Bonus Calc edit of Sec. Qty or Closing Stock.
     * Copies the new figures onto a submitted app entry and notifies the employee.
     *
     * @param array<string, mixed>|null $actor
     */
    public function onOfficeEdit(string $year, int $employeeId, int $month, int $stockistId, int $productId, ?string $oldSec, ?string $newSec, ?string $oldClosing, ?string $newClosing, ?array $actor): void
    {
        if ($oldSec === $newSec && $oldClosing === $newClosing) {
            return;
        }
        $entry = $this->entries->findSlot($year, $employeeId, $month, $stockistId, $productId);
        if ($entry === null || !self::isSubmitted($entry)) {
            return;
        }
        $this->entries->update((int) $entry['id'], [
            'sec_qty' => $newSec,
            'closing_stock' => $newClosing,
            'office_edited_at' => UtcTime::now(),
            'office_edited_by' => isset($actor['id']) ? (int) $actor['id'] : null,
            'updated_at' => UtcTime::now(),
        ]);
        $employeeUser = (new UserRepository())->findBySalesEmployeeId($employeeId);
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

    private function employeeName(int $employeeId): ?string
    {
        $employee = $this->employees->find($employeeId);
        if ($employee === null) {
            return null;
        }

        return $this->presentTeamEmployee($employee)['name'];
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

    /** @param array<string, mixed>|null $current */
    private function assertDraftable(?array $current): void
    {
        if (self::isSubmitted($current)) {
            throw new HttpException(409, 'already_submitted', 'This product is already submitted. Change the figures and press Submit to update it.');
        }
    }

    /**
     * @param array<string, mixed>|null $current
     * @param array{stockistId: int, productId: int, secQty: ?string, closingStock: ?string} $parsed
     * @return array<string, mixed>
     */
    private function draftFields(?array $current, array $parsed, string $now): array
    {
        return [
            'sec_qty' => $parsed['secQty'] ?? $this->qty($current['sec_qty'] ?? null),
            'closing_stock' => $parsed['closingStock'] ?? $this->qty($current['closing_stock'] ?? null),
            'status' => 'draft',
            'updated_at' => $now,
        ];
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
     * Pending / Submitted over every assigned stockist x active product of the month.
     * status is "submitted" only when every slot is submitted.
     *
     * @param array<string, mixed> $open
     * @param list<array<string, mixed>> $products
     * @return array{stockistCount: int, status: string, counts: array{pending: int, submitted: int}}
     */
    private function statusCounts(int $employeeId, array $open, array $products): array
    {
        $stockists = $this->entries->assignedStockists($employeeId);
        $entries = [];
        foreach ($this->entries->forEmployeeMonth($open['financialYear'], $employeeId, $open['month']) as $row) {
            $entries[(int) $row['stockist_id'] . ':' . (int) $row['product_id']] = $row;
        }
        $counts = ['pending' => 0, 'submitted' => 0];
        foreach ($stockists as $stockist) {
            foreach ($products as $product) {
                $counts[self::reviewStatus($entries[(int) $stockist['id'] . ':' . (int) $product['id']] ?? null)]++;
            }
        }
        $slots = $counts['pending'] + $counts['submitted'];

        return [
            'stockistCount' => count($stockists),
            'status' => $slots > 0 && $counts['pending'] === 0 ? 'submitted' : 'pending',
            'counts' => $counts,
        ];
    }

    /**
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $open
     */
    private function assertCanEdit(array $employee, array $open, int $stockistId, int $productId): void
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
        if (!AppClock::canEmployeeSubmit($open['monthStart'])) {
            throw new HttpException(409, 'submit_closed', 'The submit deadline for this month has passed.');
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
     * Write Sec. Qty and Closing Stock onto the matching bonus_calc_lines row
     * (insert it when missing). extra_qty is never touched. Nothing is written
     * when the row already holds the same figures.
     *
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
        $sec = $this->qty($entry['sec_qty']);
        $closing = $this->qty($entry['closing_stock']);
        if ($slot !== null
            && $this->sameQty($sec, $this->qty($slot['sec_qty'] ?? null))
            && $this->sameQty($closing, $this->qty($slot['closing_stock'] ?? null))) {
            return;
        }
        $product = $this->entries->product($productId);
        $products = $product !== null ? $this->withRates([$product], AppClock::describe(MonthClock::monthStart($year, $month))) : [];
        $product = $products[0] ?? $product;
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
    public function productsWithRates(array $products, array $open): array
    {
        return $this->withRates($products, $open);
    }

    /**
     * @param list<array<string, mixed>> $products
     * @param array<string, mixed> $open
     * @return list<array<string, mixed>>
     */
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
            'canEdit' => AppClock::canEmployeeSubmit($open['monthStart']),
            'entry' => $presented,
        ];
    }

    /**
     * The employee's own view of one entry. status is "draft" or "submitted".
     *
     * @param array<string, mixed>|null $entry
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
            'status' => self::isSubmitted($entry) ? 'submitted' : 'draft',
            'submittedAt' => UtcTime::iso(isset($entry['submitted_at']) && $entry['submitted_at'] !== null ? (string) $entry['submitted_at'] : null),
            'officeEditedAt' => UtcTime::iso(isset($entry['office_edited_at']) && $entry['office_edited_at'] !== null ? (string) $entry['office_edited_at'] : null),
            'canEdit' => AppClock::canEmployeeSubmit($open['monthStart']),
        ];
    }

}
