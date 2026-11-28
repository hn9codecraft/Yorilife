<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BonusCalcRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SalesEmployeeRepository;
use App\Repositories\SalesOfficeRepository;
use App\Utils\HttpException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Dashboard (Phase 1). Built fresh from the live module tables on every
 * request: no snapshot table, no cache, no stored totals. A record that is
 * added, edited or deleted anywhere in the app shows up here on the next load.
 *
 * Each section is returned only when the signed-in user holds the permission
 * of the module it comes from (checked here on the server, not just in the UI):
 *   sales          sales.view          Bonus Calc figures, trend, top 10s
 *   counts         sales_office.view / products.view
 *   alerts         sales_office.view   stockist licence expiry
 *
 * Record counts reuse the same repository list methods as the module pages,
 * so the Dashboard applies exactly the same "is it deleted?" rules.
 */
final class DashboardService
{
    public const TOP_LIMIT = 10;
    public const LIST_LIMIT = 10;

    /** Stockist licences shown on the Dashboard (the older single Drug Licence date is left out). */
    public const LICENCES = [
        'drug20b' => ['label' => 'Drug 20B', 'column' => 'drug_licence_20b_valid_upto'],
        'drug21b' => ['label' => 'Drug 21B', 'column' => 'drug_licence_21b_valid_upto'],
        'food' => ['label' => 'Food', 'column' => 'food_licence_valid_upto'],
        'fssai' => ['label' => 'FSSAI', 'column' => 'fssai_licence_valid_upto'],
    ];

    /** Financial-year month order (April to March). */
    public const FY_MONTHS = [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3];

    public function __construct(
        private readonly DashboardRepository $figures = new DashboardRepository(),
        private readonly SalesOfficeRepository $salesOffice = new SalesOfficeRepository(),
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
        private readonly ProductRepository $products = new ProductRepository(),
        private readonly BonusCalcRepository $bonus = new BonusCalcRepository(),
    ) {
    }

    /**
     * @param array<string, mixed> $user signed-in user (from AuthMiddleware)
     * @param array<string, mixed> $query GET parameters
     * @return array<string, mixed>
     */
    public function summary(array $user, array $query, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone(UtcTime::INDIA));
        $today = $now->setTimezone(new DateTimeZone(UtcTime::INDIA));
        $filters = $this->filters($query, $today);
        $can = static fn (string $permission): bool => Authorization::can($user, $permission);

        $sections = [];
        if ($can('sales.view')) {
            $sections['sales'] = $this->sales($filters, $can('products.view'), $can('sales_office.view'));
        }
        $counts = $this->counts($can('sales_office.view'), $can('products.view'));
        if ($counts !== []) {
            $sections['counts'] = $counts;
        }
        if ($can('sales_office.view')) {
            $sections['alerts'] = $this->alerts($today);
        }

        return [
            'generatedAt' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'today' => $today->format('Y-m-d'),
            'filters' => [
                'financialYear' => $filters['year'],
                'month' => $filters['month'],
                'stateId' => Presenter::id($filters['stateId']),
                'headquartersId' => Presenter::id($filters['headquartersId']),
                'employeeId' => Presenter::id($filters['employeeId']),
            ],
            'options' => $this->options($can('sales.view')),
            'sections' => $sections,
        ];
    }

    /** April–March label for a date, e.g. 2026-11-25 → 2026-27. */
    public static function financialYearFor(DateTimeImmutable $date): string
    {
        $year = (int) $date->format('Y');
        $start = (int) $date->format('n') >= 4 ? $year : $year - 1;

        return sprintf('%04d-%02d', $start, ($start + 1) % 100);
    }

    /** Calendar year of a month inside a financial year (Apr–Dec: start year; Jan–Mar: next year). */
    public static function calendarYear(string $financialYear, int $month): int
    {
        $start = (int) substr($financialYear, 0, 4);

        return $month >= 4 ? $start : $start + 1;
    }

    /**
     * @param array<string, mixed> $query
     * @return array{year: string, month: ?int, stateId: ?int, headquartersId: ?int, employeeId: ?int}
     */
    private function filters(array $query, DateTimeImmutable $today): array
    {
        $errors = [];
        $rawYear = $query['financialYear'] ?? '';
        $year = self::financialYearFor($today);
        if (is_string($rawYear) && trim($rawYear) !== '') {
            $parsed = BonusCalcMath::financialYear($rawYear);
            if ($parsed === null) {
                $errors['financialYear'] = 'Choose a financial year such as 2026-27.';
            } else {
                $year = $parsed;
            }
        } elseif (!is_string($rawYear)) {
            $errors['financialYear'] = 'Choose a financial year such as 2026-27.';
        }

        $month = null;
        $rawMonth = $query['month'] ?? '';
        if (!is_string($rawMonth) || ($rawMonth !== '' && BonusCalcMath::month($rawMonth) === null)) {
            $errors['month'] = 'Choose a month from the list.';
        } elseif ($rawMonth !== '') {
            $month = BonusCalcMath::month($rawMonth);
        }

        $ids = [];
        foreach (['stateId' => 'state', 'headquartersId' => 'headquarter', 'employeeId' => 'employee'] as $key => $label) {
            $raw = $query[$key] ?? '';
            if ($raw === '' || $raw === null) {
                $ids[$key] = null;
                continue;
            }
            $id = Input::id($raw);
            if ($id === null) {
                $errors[$key] = "Choose a {$label} from the list.";
            }
            $ids[$key] = $id;
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return ['year' => $year, 'month' => $month] + $ids;
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    private function sales(array $filters, bool $withProducts, bool $withStates): array
    {
        $year = $filters['year'];
        $month = $filters['month'];
        $scope = [
            'stateId' => $filters['stateId'],
            'headquartersId' => $filters['headquartersId'],
            'employeeId' => $filters['employeeId'],
        ];

        $current = $this->figures->salesTotals($year, $month, $scope);
        $periodStart = MonthClock::monthStart($year, $month ?? 4);
        $periodEnd = MonthClock::monthStart($year, $month ?? 3);

        $monthly = $this->figures->monthlyTotals($year, $scope);
        // Which product rates the year's figures use (Rate History), e.g. "Apr–Oct 2026 rate", "From Nov 2026 rate".
        $rateChanges = ProductRateBook::load()->yearChanges($year, (new BonusCalcRepository())->productNames());
        $trend = [];
        foreach (self::FY_MONTHS as $number) {
            $row = $monthly[$number] ?? [];
            $trend[] = [
                'month' => $number,
                'label' => BonusCalcMath::MONTH_SHORT[$number] . ' ' . self::calendarYear($year, $number),
                'short' => BonusCalcMath::MONTH_SHORT[$number],
                'salesQty' => BonusCalcMath::moneyString($row['sales_qty'] ?? '0'),
                'bonus' => BonusCalcMath::moneyString($row['bonus'] ?? '0'),
                'openingPurchase' => BonusCalcMath::moneyString($row['opening_purchase'] ?? '0'),
            ];
        }

        return [
            'kpis' => [
                'salesQty' => BonusCalcMath::moneyString($current['sales_qty']),
                'bonus' => BonusCalcMath::moneyString($current['bonus']),
                'openingPurchase' => BonusCalcMath::moneyString($current['opening_purchase']),
                'salesValue' => BonusCalcMath::moneyString($current['sales_value']),
                'activeStockists' => $current['active_stockists'],
                // Live counts for the cards. A count from another module is null (card hidden) without that module's permission.
                // Products introduced up to the end of the chosen month (or financial year), and those introduced in it.
                'totalProducts' => $withProducts ? $this->figures->productsIntroducedBy($periodEnd) : null,
                'newProducts' => $withProducts ? $this->figures->productsIntroducedBetween($periodStart, $periodEnd) : null,
                'activeEmployees' => $this->figures->activeEmployeeCount($year, $scope),
                'totalStates' => $withStates ? $this->figures->stateCount() : null,
                'lines' => $current['line_count'],
            ],
            'trend' => $trend,
            'topEmployees' => array_map(fn (array $row): array => [
                'id' => Presenter::id($row['id']),
                'name' => $this->text($row['name'] ?? null) ?? 'Unnamed employee',
                'code' => $this->text($row['employee_code'] ?? null),
            ] + $this->sums($row), $this->figures->topEmployees($year, $month, $scope, self::TOP_LIMIT)),
            'topStockists' => array_map(fn (array $row): array => [
                'id' => Presenter::id($row['id']),
                'name' => $this->text($row['name'] ?? null) ?? 'Unnamed stockist',
                'code' => $this->text($row['code'] ?? null),
                'headquartersName' => $this->text($row['headquarters_name'] ?? null),
            ] + $this->sums($row), $this->figures->topStockists($year, $month, $scope, self::TOP_LIMIT)),
            'topHeadquarters' => array_map(fn (array $row): array => [
                'id' => Presenter::id($row['id']),
                'name' => $this->text($row['name'] ?? null) ?? 'Unnamed headquarters',
                'code' => $this->text($row['code'] ?? null),
                'stateName' => $this->text($row['state_name'] ?? null),
            ] + $this->sums($row), $this->figures->topHeadquarters($year, $month, $scope, self::TOP_LIMIT)),
            'topProducts' => array_map(fn (array $row): array => [
                'id' => Presenter::id($row['id']),
                'name' => $this->text($row['name'] ?? null) ?? 'Unnamed product',
                'code' => $this->text($row['code'] ?? null),
                'packagingUnit' => $this->text($row['packaging_unit'] ?? null),
            ] + $this->sums($row), $this->figures->topProducts($year, $month, $scope, self::TOP_LIMIT)),
            'ratePeriods' => ProductRateBook::yearPeriods($year, $rateChanges),
            'rateChanges' => array_map(static fn (array $change): array => [
                'month' => (int) substr($change['monthStart'], 5, 2),
                'label' => MonthClock::label($change['monthStart']),
                'products' => $change['products'],
            ], $rateChanges),
        ];
    }

    /** @return array<string, mixed> */
    private function counts(bool $salesOffice, bool $products): array
    {
        $counts = [];
        if ($salesOffice) {
            $counts['stockists'] = count($this->salesOffice->stockists());
            $counts['employees'] = count($this->employees->all());
            $grouped = $this->salesOffice->locationHeadquartersGrouped();
            $counts['headquarters'] = array_sum(array_map('count', $grouped));
            $counts['statesWithHeadquarters'] = count(array_filter($grouped, static fn (array $list): bool => $list !== []));
        }
        if ($products) {
            $counts['products'] = count(array_filter($this->products->all(), static fn (array $row): bool => $row['deleted_at'] === null));
        }

        return $counts;
    }

    /** @return array<string, mixed> */
    private function alerts(DateTimeImmutable $today): array
    {
        $todayText = $today->format('Y-m-d');
        $todayDate = new DateTimeImmutable($todayText, new DateTimeZone('UTC'));

        $buckets = ['expired' => 0, 'within30' => 0, 'within60' => 0, 'within90' => 0];
        $licenceItems = [];
        foreach ($this->salesOffice->stockists() as $stockist) {
            foreach (self::LICENCES as $key => $licence) {
                $date = $stockist[$licence['column']] ?? null;
                if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                    continue;
                }
                $days = (int) $todayDate->diff(new DateTimeImmutable($date, new DateTimeZone('UTC')))->format('%r%a');
                $bucket = match (true) {
                    $days < 0 => 'expired',
                    $days <= 30 => 'within30',
                    $days <= 60 => 'within60',
                    $days <= 90 => 'within90',
                    default => null,
                };
                if ($bucket === null) {
                    continue;
                }
                $buckets[$bucket]++;
                $licenceItems[] = [
                    'stockistId' => Presenter::id($stockist['id']),
                    'name' => $this->text($stockist['name'] ?? null) ?? 'Unnamed stockist',
                    'code' => $this->text($stockist['code'] ?? null),
                    'licence' => $key,
                    'licenceLabel' => $licence['label'],
                    'validUpto' => $date,
                    'days' => $days,
                    'bucket' => $bucket,
                ];
            }
        }
        usort($licenceItems, static fn (array $a, array $b): int => $a['days'] <=> $b['days'] ?: strcasecmp($a['name'], $b['name']));

        return [
            'licences' => $buckets + [
                'total' => array_sum($buckets),
                'items' => array_slice($licenceItems, 0, self::LIST_LIMIT),
            ],
        ];
    }

    /** Filter choices, built from live rows (deleted employees are not offered). */
    private function options(bool $sales): array
    {
        $options = ['financialYears' => [], 'states' => [], 'headquarters' => [], 'employees' => []];
        if (!$sales) {
            return $options;
        }
        $options['financialYears'] = $this->figures->bonusYears();
        $grouped = $this->salesOffice->locationHeadquartersGrouped();
        foreach ($this->salesOffice->locations() as $location) {
            $options['states'][] = ['id' => Presenter::id($location['id']), 'name' => (string) $location['name']];
            foreach ($grouped[(int) $location['id']] ?? [] as $office) {
                $options['headquarters'][] = [
                    'id' => Presenter::id($office['id']),
                    'name' => (string) $office['name'],
                    'stateId' => Presenter::id($location['id']),
                    'stateName' => (string) $location['name'],
                ];
            }
        }
        usort($options['states'], static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        usort($options['headquarters'], static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $options['employees'] = array_map(fn (array $row): array => [
            'id' => Presenter::id($row['id']),
            'name' => $this->text($row['employee_name'] ?? null) ?? 'Unnamed employee',
            'code' => $this->text($row['employee_code'] ?? null),
        ], $this->bonus->activeEmployees());

        return $options;
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    private function sums(array $row): array
    {
        return [
            'salesQty' => BonusCalcMath::moneyString($row['sales_qty'] ?? '0'),
            'bonus' => BonusCalcMath::moneyString($row['bonus'] ?? '0'),
            'openingPurchase' => BonusCalcMath::moneyString($row['opening_purchase'] ?? '0'),
        ];
    }

    private function text(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
