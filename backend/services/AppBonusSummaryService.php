<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppEntryRepository;
use App\Repositories\BonusCalcRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Utils\HttpException;

/**
 * Bonus Calc figures for the Yorilife Team app (read-only). The numbers come
 * from bonus_calc_lines, never from app entries. Only COMPLETED months of the
 * current financial year (April to March) are returned: every month before the
 * current month. Sec. Qty and Closing Stock are summed across all stockists and
 * products of the month; a NULL (nothing typed) counts as 0. Closing Stock for
 * the year is the plain sum of the monthly values.
 */
final class AppBonusSummaryService
{
    public function __construct(
        private readonly BonusCalcRepository $bonus = new BonusCalcRepository(),
        private readonly AppEntryRepository $entries = new AppEntryRepository(),
        private readonly AppApprover $approvers = new AppApprover(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
    ) {
    }

    /**
     * Home boxes: the signed-in employee's own month list and totals, plus the
     * team block when they manage anyone.
     *
     * @param array<string, mixed> $employee the signed-in user's sales employee
     * @return array<string, mixed>
     */
    public function summary(array $employee): array
    {
        $year = self::currentFinancialYear();
        $months = self::completedMonths();
        $selfId = (int) $employee['id'];
        $teamIds = $this->approvers->downwardTeamIds($selfId);
        $ids = [$selfId, ...$teamIds];
        $figures = $this->bonus->monthlyQtyTotals($year, $ids);

        [$ownMonths, $ownTotals] = $this->monthList($figures[$selfId] ?? [], $months);
        $out = [
            'financialYear' => $year,
            'months' => $ownMonths,
            'totals' => $this->formatTotals($ownTotals),
            'isManager' => $teamIds !== [],
        ];
        if ($teamIds === []) {
            return $out;
        }

        $rows = [];
        $sumSec = 0;
        $sumClosing = 0;
        if ($this->hasOwnSales($year, $selfId)) {
            $rows[] = $this->employeeRow($employee, true, $ownTotals);
            $sumSec += $ownTotals['sec'];
            $sumClosing += $ownTotals['closing'];
        }
        $members = [];
        foreach ($teamIds as $id) {
            $member = $this->employees->find($id);
            if ($member === null) {
                continue;
            }
            [, $totals] = $this->monthList($figures[$id] ?? [], $months);
            $members[] = $this->employeeRow($member, false, $totals);
            $sumSec += $totals['sec'];
            $sumClosing += $totals['closing'];
        }
        usort($members, static fn (array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']) ?: $a['employeeId'] <=> $b['employeeId']);
        $out['team'] = [
            'totals' => $this->formatTotals(['sec' => $sumSec, 'closing' => $sumClosing]),
            'employees' => [...$rows, ...$members],
        ];

        return $out;
    }

    /**
     * Month-wise figures for one person: the caller or someone on their team.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $actorEmployee
     * @return array<string, mixed>
     */
    public function employeeMonths(array $actor, array $actorEmployee, int $employeeId): array
    {
        $isSelf = (int) $actorEmployee['id'] === $employeeId;
        if (!$isSelf && !$this->approvers->canViewTeamMember($actor, $employeeId)) {
            throw HttpException::forbidden('You can only view your team.', 'not_team');
        }
        $employee = $isSelf ? $actorEmployee : ($this->employees->find($employeeId) ?? throw HttpException::notFound('Employee not found.'));
        $year = self::currentFinancialYear();
        $figures = $this->bonus->monthlyQtyTotals($year, [$employeeId]);
        [$months, $totals] = $this->monthList($figures[$employeeId] ?? [], self::completedMonths());

        return [
            'financialYear' => $year,
            'employee' => [
                'employeeId' => $employeeId,
                'name' => self::name($employee),
                'code' => $employee['employee_code'] ?? null,
                'designation' => $employee['designation'] ?? null,
                'isSelf' => $isSelf,
            ],
            'months' => $months,
            'totals' => $this->formatTotals($totals),
        ];
    }

    /** Financial year ("2026-27") that holds today. */
    public static function currentFinancialYear(): string
    {
        return MonthClock::financialYear(MonthClock::currentMonth());
    }

    /**
     * First day of every completed month of the current financial year, April
     * first: all months before the current month. Empty in April.
     *
     * @return list<string>
     */
    public static function completedMonths(): array
    {
        $current = MonthClock::currentMonth();
        $cursor = MonthClock::monthStart(self::currentFinancialYear(), 4);
        $months = [];
        while ($cursor < $current) {
            $months[] = $cursor;
            $cursor = MonthClock::addMonths($cursor, 1);
        }

        return $months;
    }

    /**
     * @param array<int, array{sec: int, closing: int}> $byMonth calendar month number => cents
     * @param list<string> $months
     * @return array{0: list<array<string, mixed>>, 1: array{sec: int, closing: int}}
     */
    private function monthList(array $byMonth, array $months): array
    {
        $list = [];
        $totals = ['sec' => 0, 'closing' => 0];
        foreach ($months as $monthStart) {
            $number = (int) substr($monthStart, 5, 2);
            $sec = $byMonth[$number]['sec'] ?? 0;
            $closing = $byMonth[$number]['closing'] ?? 0;
            $totals['sec'] += $sec;
            $totals['closing'] += $closing;
            $list[] = [
                'month' => $number,
                'monthStart' => $monthStart,
                'label' => MonthClock::label($monthStart),
                'secQty' => self::money($sec),
                'closingStock' => self::money($closing),
            ];
        }

        return [$list, $totals];
    }

    /**
     * @param array<string, mixed> $employee
     * @param array{sec: int, closing: int} $totals
     * @return array<string, mixed>
     */
    private function employeeRow(array $employee, bool $isSelf, array $totals): array
    {
        return [
            'employeeId' => (int) $employee['id'],
            'name' => self::name($employee),
            'code' => $employee['employee_code'] ?? null,
            'designation' => $employee['designation'] ?? null,
            'isSelf' => $isSelf,
            'secQty' => self::money($totals['sec']),
            'closingStock' => self::money($totals['closing']),
        ];
    }

    /**
     * A manager is also listed as an employee when they have sales of their
     * own: an assigned stockist, or any Bonus Calc line in this financial year.
     */
    private function hasOwnSales(string $year, int $employeeId): bool
    {
        return $this->entries->assignedStockists($employeeId) !== []
            || $this->bonus->employeeIdsWithLines($year, [$employeeId]) !== [];
    }

    /**
     * @param array{sec: int, closing: int} $totals
     * @return array{secQty: string, closingStock: string}
     */
    private function formatTotals(array $totals): array
    {
        return ['secQty' => self::money($totals['sec']), 'closingStock' => self::money($totals['closing'])];
    }

    /** @param array<string, mixed> $employee */
    private static function name(array $employee): ?string
    {
        $name = SalesEmployeeService::fullName(
            isset($employee['first_name']) ? (string) $employee['first_name'] : null,
            isset($employee['last_name']) ? (string) $employee['last_name'] : null,
        );

        return $name ?: ($employee['name'] ?? null);
    }

    /** Hundredths as "12.50". */
    private static function money(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
