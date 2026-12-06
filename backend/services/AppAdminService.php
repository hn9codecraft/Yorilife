<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AppEntryRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Repositories\UserRepository;
use App\Utils\HttpException;

/**
 * ERP App Administration: month overview, employee-month detail (read-only
 * Pending / Submitted status), Super Admin edit of submitted figures (in
 * AppSubmissionService::adminEdit), and the app-user directory.
 */
final class AppAdminService
{
    public function __construct(
        private readonly AppEntryRepository $entries = new AppEntryRepository(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
        private readonly AppApprover $approvers = new AppApprover(),
        private readonly AppSubmissionService $submissions = new AppSubmissionService(),
        private readonly UserRepository $users = new UserRepository(),
        private readonly AppOtpService $otps = new AppOtpService(),
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function overview(array $actor, array $query): array
    {
        $this->assertCanView($actor);
        $month = $this->monthFromQuery($query);
        $products = $this->entries->activeProductsForMonth($month['monthStart']);
        $allEmployees = $this->employees->all();
        $visible = [];
        foreach ($allEmployees as $employee) {
            if ($this->approvers->canViewTeamMember($actor, (int) $employee['id'])) {
                $visible[] = $employee;
            }
        }

        $employeeFilter = $this->intQuery($query, 'employeeId');
        $managerFilter = $this->intQuery($query, 'managerId');
        $stockistFilter = $this->intQuery($query, 'stockistId');
        $hqFilter = $this->intQuery($query, 'headquartersId');
        $statusFilter = isset($query['status']) && is_string($query['status']) ? trim($query['status']) : '';

        $rows = [];
        $counts = [
            'employees' => 0,
            'pending' => 0,
            'submitted' => 0,
            'slots' => 0,
            'productPending' => 0,
            'productSubmitted' => 0,
        ];
        $filterEmployees = [];
        $filterManagers = [];
        $filterStockists = [];
        $filterHeadquarters = [];

        foreach ($visible as $employee) {
            $employeeId = (int) $employee['id'];
            $stockists = $this->entries->assignedStockists($employeeId);
            $entries = $this->indexEntries($this->allEntriesForEmployeeMonth($month, $employeeId));
            $rollup = $this->rollUp($employee, $stockists, $products, $entries, $month);
            foreach ($rollup['stockists'] as $stockist) {
                $filterStockists[(int) $stockist['id']] = $stockist;
                if ($stockist['headquartersId'] !== null) {
                    $filterHeadquarters[(int) $stockist['headquartersId']] = [
                        'id' => $stockist['headquartersId'],
                        'name' => $stockist['headquartersName'],
                    ];
                }
            }
            foreach ($rollup['managers'] as $manager) {
                $filterManagers[(int) $manager['id']] = $manager;
            }
            $filterEmployees[$employeeId] = [
                'id' => $employeeId,
                'name' => $rollup['employeeName'],
                'employeeCode' => $rollup['employeeCode'],
                'designation' => $rollup['designation'],
            ];

            if ($employeeFilter !== null && $employeeId !== $employeeFilter) {
                continue;
            }
            if ($managerFilter !== null && !$this->hasManager($rollup['managers'], $managerFilter)) {
                continue;
            }
            if ($stockistFilter !== null && !$this->hasStockist($rollup['stockists'], $stockistFilter)) {
                continue;
            }
            if ($hqFilter !== null && !$this->hasHeadquarters($rollup['stockists'], $hqFilter)) {
                continue;
            }
            if ($statusFilter !== '' && !$this->matchesStatus($rollup, $statusFilter)) {
                continue;
            }

            $counts['employees']++;
            $counts[$rollup['status']]++;
            $counts['slots'] += $rollup['slotCount'];
            $counts['productPending'] += $rollup['counts']['pending'];
            $counts['productSubmitted'] += $rollup['counts']['submitted'];
            $rows[] = $rollup;
        }

        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['employeeName'], $b['employeeName']) ?: $a['employeeId'] <=> $b['employeeId']);

        return [
            'month' => AppClock::monthPayloadFor($month['monthStart']),
            'counts' => $counts,
            'employees' => $rows,
            'options' => [
                'months' => $this->monthOptions(),
                'employees' => $this->sortOptions($filterEmployees),
                'managers' => $this->sortOptions($filterManagers),
                'stockists' => $this->sortOptions($filterStockists),
                'headquarters' => $this->sortOptions($filterHeadquarters),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function detail(array $actor, int $employeeId, string $financialYear, int $monthNumber): array
    {
        $this->assertCanView($actor);
        if (!$this->approvers->canViewTeamMember($actor, $employeeId)) {
            throw HttpException::forbidden('You can only view your team.', 'not_team');
        }
        $employee = $this->employees->find($employeeId) ?? throw HttpException::notFound('Employee not found.');
        $monthStart = MonthClock::monthStart($financialYear, $monthNumber);
        $month = AppClock::describe($monthStart);
        $products = $this->submissions->productsWithRates($this->entries->activeProductsForMonth($monthStart), $month);
        $stockists = $this->entries->assignedStockists($employeeId);
        $entries = $this->indexEntries($this->allEntriesForEmployeeMonth($month, $employeeId));
        $isSuperAdmin = ($actor['role_slug'] ?? '') === 'super_admin';
        $counts = ['total' => 0, 'pending' => 0, 'submitted' => 0];
        $groups = [];
        foreach ($stockists as $stockist) {
            $stockistId = (int) $stockist['id'];
            $items = [];
            foreach ($products as $product) {
                $productId = (int) $product['id'];
                $entry = $entries[$stockistId . ':' . $productId] ?? null;
                $presented = $entry !== null ? $this->submissions->forReviewer($this->submissions->presentEntry($entry, $month), $entry) : null;
                $status = AppSubmissionService::reviewStatus($entry);
                $bonus = $this->bonusLine($financialYear, $employeeId, $monthNumber, $stockistId, $productId);
                $counts['total']++;
                $counts[$status]++;
                $items[] = [
                    'product' => [
                        'id' => $productId,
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
                    ],
                    'entry' => $presented,
                    'status' => $status,
                    'extraQty' => $bonus['extra_qty'] ?? null,
                    'canEdit' => $isSuperAdmin && $status === 'submitted',
                ];
            }
            $groups[] = [
                'stockist' => $this->presentStockist($stockist),
                'products' => $items,
            ];
        }

        return [
            'month' => AppClock::monthPayloadFor($monthStart),
            'employee' => $this->presentEmployee($employee),
            'managers' => $this->presentManagers($employee),
            'canEdit' => $isSuperAdmin,
            'counts' => $counts,
            'stockists' => $groups,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function users(array $actor, array $query): array
    {
        Authorization::authorize($actor, 'app.admin');
        $search = isset($query['q']) && is_string($query['q']) ? mb_strtolower(trim($query['q'])) : '';
        $status = isset($query['status']) && is_string($query['status']) ? trim($query['status']) : '';
        $isSuper = ($actor['role_slug'] ?? '') === 'super_admin';
        $out = [];
        foreach ($this->employees->all() as $employee) {
            $row = $this->presentAppUser($employee, $isSuper);
            if ($status !== '' && $row['loginStatus'] !== $status) {
                continue;
            }
            if ($search !== '') {
                $hay = mb_strtolower(implode(' ', array_filter([
                    $row['name'], $row['employeeCode'], $row['email'], $row['designation'],
                ], static fn ($v) => $v !== null && $v !== '')));
                if (!str_contains($hay, $search)) {
                    continue;
                }
            }
            $out[] = $row;
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);

        $counts = ['all' => count($out), 'active' => 0, 'mustChangePassword' => 0, 'disabled' => 0, 'noEmail' => 0, 'noLogin' => 0];
        // Recount from unfiltered? Show counts for the full directory, not the filtered set.
        $counts = ['all' => 0, 'active' => 0, 'mustChangePassword' => 0, 'disabled' => 0, 'noEmail' => 0, 'noLogin' => 0];
        $all = [];
        foreach ($this->employees->all() as $employee) {
            $row = $this->presentAppUser($employee, $isSuper);
            $all[] = $row;
            $counts['all']++;
            $counts[$row['loginStatus']] = ($counts[$row['loginStatus']] ?? 0) + 1;
        }

        return [
            'users' => $out,
            'counts' => $counts,
            'canRevealOneTimePassword' => $isSuper,
        ];
    }

    /**
     * @param array<string, mixed> $employee
     * @return array<string, mixed>
     */
    private function presentAppUser(array $employee, bool $isSuper): array
    {
        $employeeId = (int) $employee['id'];
        $email = isset($employee['email']) && is_string($employee['email']) && trim($employee['email']) !== ''
            ? mb_strtolower(trim($employee['email']))
            : null;
        $user = $this->users->findBySalesEmployeeId($employeeId);
        $loginStatus = 'noLogin';
        if ($email === null && $user === null) {
            $loginStatus = 'noEmail';
        } elseif ($user === null) {
            $loginStatus = 'noLogin';
        } elseif (($user['status'] ?? '') !== 'active') {
            $loginStatus = 'disabled';
        } elseif ((int) ($user['must_change_password'] ?? 0) === 1) {
            $loginStatus = 'mustChangePassword';
        } else {
            $loginStatus = 'active';
        }
        $hasStoredOtp = $user !== null && (int) ($user['must_change_password'] ?? 0) === 1 && $this->otps->hasStored((int) $user['id']);

        return [
            'id' => $employeeId,
            'name' => SalesEmployeeService::fullName($employee['first_name'] ?? null, $employee['last_name'] ?? null) ?: ('Employee #' . $employeeId),
            'employeeCode' => $employee['employee_code'] ?? null,
            'designation' => $employee['designation'] ?? null,
            'email' => $email,
            'phone' => $employee['phone'] ?? null,
            'hasPhoto' => !empty($employee['photo_path']),
            'userId' => $user !== null ? (int) $user['id'] : null,
            'loginStatus' => $loginStatus,
            'userStatus' => $user['status'] ?? null,
            'mustChangePassword' => $user !== null && (int) ($user['must_change_password'] ?? 0) === 1,
            'lastLoginAt' => UtcTime::iso($user['last_login_at'] ?? null),
            'hasStoredOneTimePassword' => $hasStoredOtp,
            'canRevealOneTimePassword' => $isSuper && $hasStoredOtp,
        ];
    }

    /** @param array<string, mixed> $actor */
    private function assertCanView(array $actor): void
    {
        if (!Authorization::can($actor, 'app.approve') && !Authorization::can($actor, 'app.admin')) {
            throw HttpException::forbidden();
        }
    }

    /** @param array<string, mixed> $query @return array{financialYear: string, month: int, monthStart: string, calendarYear: int, label: string} */
    private function monthFromQuery(array $query): array
    {
        $open = AppClock::openMonth();
        $start = isset($query['monthStart']) && is_string($query['monthStart']) ? substr($query['monthStart'], 0, 10) : '';
        if (preg_match('/^\d{4}-\d{2}-01$/', $start) === 1) {
            return AppClock::describe($start);
        }
        $year = isset($query['financialYear']) && is_string($query['financialYear']) ? $query['financialYear'] : '';
        $month = $this->intQuery($query, 'month');
        if ($year !== '' && $month !== null && $month >= 1 && $month <= 12) {
            return AppClock::describe(MonthClock::monthStart($year, $month));
        }

        return $open;
    }

    /** @return list<array{monthStart: string, label: string, financialYear: string, month: int}> */
    private function monthOptions(): array
    {
        $current = MonthClock::currentMonth();
        $start = MonthClock::previous($current);
        $options = [];
        for ($i = 0; $i < 18; $i++) {
            $monthStart = $i === 0 ? $start : MonthClock::previous($options[$i - 1]['monthStart']);
            $desc = AppClock::describe($monthStart);
            $options[] = [
                'monthStart' => $desc['monthStart'],
                'label' => $desc['label'],
                'financialYear' => $desc['financialYear'],
                'month' => $desc['month'],
            ];
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $month
     * @return list<array<string, mixed>>
     */
    private function allEntriesForEmployeeMonth(array $month, int $employeeId): array
    {
        return $this->entries->forEmployeeMonth($month['financialYear'], $employeeId, $month['month']);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexEntries(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['stockist_id'] . ':' . (int) $row['product_id']] = $row;
        }

        return $out;
    }

    /**
     * One employee's month: Pending / Submitted over every assigned stockist x
     * active product. status is "submitted" only when every slot is submitted.
     *
     * @param array<string, mixed> $employee
     * @param list<array<string, mixed>> $stockists
     * @param list<array<string, mixed>> $products
     * @param array<string, array<string, mixed>> $entries
     * @param array<string, mixed> $month
     * @return array<string, mixed>
     */
    private function rollUp(array $employee, array $stockists, array $products, array $entries, array $month): array
    {
        $tally = ['pending' => 0, 'submitted' => 0];
        foreach ($stockists as $stockist) {
            foreach ($products as $product) {
                $tally[AppSubmissionService::reviewStatus($entries[(int) $stockist['id'] . ':' . (int) $product['id']] ?? null)]++;
            }
        }
        $slotCount = $tally['pending'] + $tally['submitted'];

        return [
            'employeeId' => (int) $employee['id'],
            'employeeName' => SalesEmployeeService::fullName($employee['first_name'] ?? null, $employee['last_name'] ?? null) ?: ('Employee #' . (int) $employee['id']),
            'employeeCode' => $employee['employee_code'] ?? null,
            'designation' => $employee['designation'] ?? null,
            'managers' => $this->presentManagers($employee),
            'stockists' => array_map($this->presentStockist(...), $stockists),
            'status' => $slotCount > 0 && $tally['pending'] === 0 ? 'submitted' : 'pending',
            'slotCount' => $slotCount,
            'counts' => $tally,
            'financialYear' => $month['financialYear'],
            'month' => $month['month'],
            'monthStart' => $month['monthStart'],
        ];
    }

    /** @param array<string, mixed> $stockist @return array{id: int, name: ?string, code: ?string, headquartersId: ?int, headquartersName: ?string} */
    private function presentStockist(array $stockist): array
    {
        $hqId = $stockist['location_headquarters_id'] ?? $stockist['headquarters_id'] ?? null;

        return [
            'id' => (int) $stockist['id'],
            'name' => $stockist['name'] ?? $stockist['code'] ?? ('Stockist #' . (int) $stockist['id']),
            'code' => $stockist['code'] ?? null,
            'headquartersId' => $hqId !== null && $hqId !== '' ? (int) $hqId : null,
            'headquartersName' => $stockist['headquarters_name'] ?? $stockist['location_headquarters_name'] ?? null,
        ];
    }

    /** @param array<string, mixed> $employee @return list<array{id: int, name: string, designation: ?string}> */
    private function presentManagers(array $employee): array
    {
        $out = [];
        $managers = $employee['managers'] ?? [];
        if (!is_array($managers)) {
            $managers = [];
        }
        foreach ($managers as $code => $manager) {
            if (!is_array($manager)) {
                continue;
            }
            $id = (int) ($manager['id'] ?? $manager['manager_employee_id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $first = $manager['first_name'] ?? $manager['firstName'] ?? $manager['manager_first_name'] ?? null;
            $last = $manager['last_name'] ?? $manager['lastName'] ?? $manager['manager_last_name'] ?? null;
            $name = SalesEmployeeService::fullName(
                is_string($first) ? $first : null,
                is_string($last) ? $last : null,
            );
            if ($name === null || $name === '') {
                $name = (string) ($manager['name'] ?? $manager['manager_name'] ?? ('Manager #' . $id));
            }
            $designation = $manager['designation'] ?? $manager['manager_designation'] ?? (is_string($code) ? $code : null);
            $out[] = [
                'id' => $id,
                'name' => $name,
                'designation' => is_string($designation) ? $designation : null,
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $employee @return array<string, mixed> */
    private function presentEmployee(array $employee): array
    {
        return [
            'id' => (int) $employee['id'],
            'name' => SalesEmployeeService::fullName($employee['first_name'] ?? null, $employee['last_name'] ?? null) ?: ('Employee #' . (int) $employee['id']),
            'employeeCode' => $employee['employee_code'] ?? null,
            'designation' => $employee['designation'] ?? null,
            'email' => $employee['email'] ?? null,
            'phone' => $employee['phone'] ?? null,
        ];
    }

    /** @return array{extra_qty: ?string}|array{} */
    private function bonusLine(string $year, int $employeeId, int $month, int $stockistId, int $productId): array
    {
        static $cache = [];
        $key = $year . ':' . $employeeId . ':' . $month;
        if (!isset($cache[$key])) {
            $lines = (new \App\Repositories\BonusCalcRepository())->linesForMonth($year, $employeeId, $month);
            $index = [];
            foreach ($lines as $line) {
                $index[(int) $line['stockist_id'] . ':' . (int) $line['product_id']] = $line;
            }
            $cache[$key] = $index;
        }
        $row = $cache[$key][$stockistId . ':' . $productId] ?? null;
        if ($row === null) {
            return [];
        }

        return ['extra_qty' => isset($row['extra_qty']) && $row['extra_qty'] !== null ? (string) $row['extra_qty'] : null];
    }

    /** @param array<string, mixed> $query */
    private function intQuery(array $query, string $key): ?int
    {
        if (!isset($query[$key]) || $query[$key] === '' || $query[$key] === null) {
            return null;
        }
        if (!is_numeric($query[$key])) {
            return null;
        }
        $value = (int) $query[$key];

        return $value > 0 ? $value : null;
    }

    /** @param list<array{id: int}> $managers */
    private function hasManager(array $managers, int $id): bool
    {
        foreach ($managers as $manager) {
            if ((int) $manager['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{id: int}> $stockists */
    private function hasStockist(array $stockists, int $id): bool
    {
        foreach ($stockists as $stockist) {
            if ((int) $stockist['id'] === $id) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{headquartersId: ?int}> $stockists */
    private function hasHeadquarters(array $stockists, int $id): bool
    {
        foreach ($stockists as $stockist) {
            if (($stockist['headquartersId'] ?? null) === $id) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $rollup */
    private function matchesStatus(array $rollup, string $status): bool
    {
        return $rollup['status'] === $status;
    }

    /** @param array<int, array<string, mixed>> $items @return list<array<string, mixed>> */
    private function sortOptions(array $items): array
    {
        $list = array_values($items);
        usort($list, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')) ?: ((int) $a['id'] <=> (int) $b['id']));

        return $list;
    }
}
