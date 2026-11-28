<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProductRateRepository;
use App\Repositories\ProductRepository;
use App\Utils\HttpException;

/**
 * Product rate history: read it, preview a change and add a new rate.
 *
 * Rules (enforced here, whatever the browser sends):
 * - only Super Admin adds rates, and a reason is required;
 * - a rate starts on the 1st of the current month or a later month, never a past one;
 * - rows are never edited or deleted; a second rate for the same month replaces
 *   the earlier one, which stays visible as "Replaced";
 * - saved Bonus Calc lines in locked (past) months never change. Lines already
 *   saved in an open month that the new rate covers move to the new rate.
 */
final class ProductRateService
{
    public const PERMISSION = 'products.rates.manage';

    public function __construct(
        private readonly ProductRateRepository $rates = new ProductRateRepository(),
        private readonly ProductRepository $products = new ProductRepository(),
    ) {
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> */
    public function history(array $actor, int $productId): array
    {
        $product = $this->requireProduct($productId);
        $book = ProductRateBook::load([$productId]);
        $currentMonth = MonthClock::currentMonth();
        $current = $book->rateFor($productId, $currentMonth);
        $replaced = $book->replaced($productId);
        $effective = $book->effective($productId);
        $previousById = [];
        $untilById = [];
        foreach ($effective as $index => $row) {
            $previousById[(int) $row['id']] = $effective[$index - 1] ?? null;
            $next = $effective[$index + 1] ?? null;
            $untilById[(int) $row['id']] = $next === null ? null : MonthClock::previous((string) $next['effective_from']);
        }

        $rows = [];
        foreach (array_reverse($book->rows($productId)) as $row) {
            $id = (int) $row['id'];
            $status = isset($replaced[$id])
                ? 'replaced'
                : ((string) $row['effective_from'] > $currentMonth ? 'upcoming' : ($current !== null && (int) $current['id'] === $id ? 'current' : 'past'));
            $previous = $previousById[$id] ?? $book->rateFor($productId, MonthClock::previous((string) $row['effective_from']));
            $rows[] = $this->presentRate($row, $status, ProductRateBook::changedFields($previous, $row), $untilById[$id] ?? null);
        }
        $upcoming = array_values(array_filter($rows, static fn (array $row): bool => $row['status'] === 'upcoming'));

        return [
            'product' => $this->presentProduct($product),
            'currentMonth' => MonthClock::key($currentMonth),
            'currentMonthLabel' => MonthClock::label($currentMonth),
            'current' => $current === null ? null : $this->presentRate($current, 'current', [], $untilById[(int) $current['id']] ?? null),
            'upcoming' => array_reverse($upcoming),
            'rates' => $rows,
            'rateYearOptions' => MonthClock::rateYears(),
            'canManage' => $this->canManage($actor) && $product['deleted_at'] === null,
        ];
    }

    /**
     * Every product's rate changes (not opening rows), with the previous rate,
     * status and a paginated, filterable list. Stats are for the full set.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function changes(array $actor, array $query): array
    {
        unset($actor);
        $currentMonth = MonthClock::currentMonth();
        $currentKey = MonthClock::key($currentMonth);
        $rows = $this->rates->allWithProducts();
        $byProduct = [];
        foreach ($rows as $row) {
            $byProduct[(int) $row['product_id']][] = $row;
        }
        $book = ProductRateBook::load(array_keys($byProduct));
        $items = [];
        $upcomingProducts = [];
        $effectiveThisMonth = 0;

        foreach ($byProduct as $productId => $productRows) {
            $current = $book->rateFor($productId, $currentMonth);
            $replaced = $book->replaced($productId);
            $effective = $book->effective($productId);
            $previousById = [];
            $untilById = [];
            foreach ($effective as $index => $row) {
                $previousById[(int) $row['id']] = $effective[$index - 1] ?? null;
                $next = $effective[$index + 1] ?? null;
                $untilById[(int) $row['id']] = $next === null ? null : MonthClock::previous((string) $next['effective_from']);
            }
            foreach ($productRows as $row) {
                if ((bool) $row['is_opening']) {
                    continue;
                }
                $id = (int) $row['id'];
                $status = isset($replaced[$id])
                    ? 'replaced'
                    : ((string) $row['effective_from'] > $currentMonth ? 'upcoming' : ($current !== null && (int) $current['id'] === $id ? 'current' : 'past'));
                $previous = $previousById[$id] ?? $book->rateFor($productId, MonthClock::previous((string) $row['effective_from']));
                $changed = ProductRateBook::changedFields($previous, $row);
                $from = ProductRateBook::values($previous ?? []);
                $to = ProductRateBook::values($row);
                $fields = [];
                foreach (ProductRateBook::FIELDS as $column => $label) {
                    $fields[] = [
                        'field' => $column === 'net_rate' ? 'netRate' : $column,
                        'label' => $label,
                        'from' => $from[$column],
                        'to' => $to[$column],
                        'changed' => $from[$column] !== $to[$column],
                    ];
                }
                $items[] = $this->presentRate($row, $status, $changed, $untilById[$id] ?? null) + [
                    'productId' => Presenter::id($productId),
                    'productName' => (string) $row['product_name'],
                    'packagingUnit' => $row['packaging_unit'],
                    'productDeleted' => $row['product_deleted_at'] !== null,
                    'fields' => $fields,
                ];
                if ($status === 'upcoming') {
                    $upcomingProducts[$productId] = true;
                }
                if ($status !== 'replaced' && MonthClock::key((string) $row['effective_from']) === $currentKey) {
                    $effectiveThisMonth++;
                }
            }
        }

        $q = mb_strtolower(trim((string) ($query['q'] ?? '')));
        $year = trim((string) ($query['year'] ?? ''));
        $month = trim((string) ($query['month'] ?? ''));
        $statusFilter = trim((string) ($query['status'] ?? ''));
        $validStatus = ['upcoming', 'current', 'past', 'replaced'];
        $filtered = array_values(array_filter($items, static function (array $item) use ($q, $year, $month, $statusFilter, $validStatus): bool {
            if ($q !== '' && !str_contains(mb_strtolower($item['productName']), $q)) {
                return false;
            }
            if ($year !== '' && preg_match('/^\d{4}$/', $year) === 1 && !str_starts_with($item['effectiveFrom'], $year . '-')) {
                return false;
            }
            if ($month !== '' && ctype_digit($month) && (int) $month >= 1 && (int) $month <= 12
                && substr($item['effectiveFrom'], 5, 2) !== sprintf('%02d', (int) $month)) {
                return false;
            }
            if ($statusFilter !== '' && in_array($statusFilter, $validStatus, true) && $item['status'] !== $statusFilter) {
                return false;
            }

            return true;
        }));

        $rank = ['upcoming' => 0, 'current' => 1, 'past' => 2, 'replaced' => 3];
        usort($filtered, static function (array $a, array $b) use ($rank): int {
            $order = ($rank[$a['status']] ?? 9) <=> ($rank[$b['status']] ?? 9);
            if ($order !== 0) {
                return $order;
            }
            if ($a['status'] === 'upcoming') {
                return [$a['effectiveFrom'], $a['id']] <=> [$b['effectiveFrom'], $b['id']];
            }

            return [$b['effectiveFrom'], $b['id']] <=> [$a['effectiveFrom'], $a['id']];
        });

        $limit = isset($query['limit']) && ctype_digit((string) $query['limit']) ? (int) $query['limit'] : 50;
        $limit = max(1, min(5000, $limit));
        $offset = isset($query['offset']) && ctype_digit((string) $query['offset']) ? (int) $query['offset'] : 0;
        $offset = max(0, $offset);

        return [
            'items' => array_values(array_slice($filtered, $offset, $limit)),
            'total' => count($filtered),
            'limit' => $limit,
            'offset' => $offset,
            'currentMonth' => $currentKey,
            'currentMonthLabel' => MonthClock::label($currentMonth),
            'rateYearOptions' => MonthClock::rateYears(),
            'stats' => [
                'upcomingProducts' => count($upcomingProducts),
                'effectiveThisMonth' => $effectiveThisMonth,
                'totalChanges' => count($items),
            ],
        ];
    }

    /** What a new rate from a month would replace and which saved lines it moves. @param array<string, mixed> $actor @return array<string, mixed> */
    public function preview(array $actor, int $productId, mixed $effectiveFrom): array
    {
        $this->requireManager($actor);
        $product = $this->requireProduct($productId);
        $month = $this->parseMonth($effectiveFrom);
        $book = ProductRateBook::load([$productId]);
        $inForce = $book->rateFor($productId, $month);
        $next = null;
        foreach ($book->effective($productId) as $row) {
            if ((string) $row['effective_from'] > $month) {
                $next = $row;
                break;
            }
        }
        $sameMonth = $inForce !== null && (string) $inForce['effective_from'] === $month ? $inForce : null;
        $lines = $this->linesCovered($productId, $month, $next === null ? null : (string) $next['effective_from']);
        $months = [];
        $employees = [];
        foreach ($lines as $line) {
            $months[MonthClock::monthStart((string) $line['financial_year'], (int) $line['month'])] = true;
            $employees[(int) $line['sales_employee_id']] = true;
        }
        ksort($months);

        return [
            'product' => $this->presentProduct($product),
            'effectiveFrom' => MonthClock::key($month),
            'effectiveLabel' => MonthClock::label($month),
            'inForce' => $inForce === null ? null : $this->presentRate($inForce, 'current', [], null),
            'replaces' => $sameMonth === null ? null : $this->presentRate($sameMonth, 'replaced', [], null),
            'until' => $next === null ? null : MonthClock::key(MonthClock::previous((string) $next['effective_from'])),
            'untilLabel' => $next === null ? null : MonthClock::label(MonthClock::previous((string) $next['effective_from'])),
            'nextRateLabel' => $next === null ? null : MonthClock::label((string) $next['effective_from']),
            'savedLines' => count($lines),
            'savedLineMonths' => array_map(MonthClock::label(...), array_keys($months)),
            'savedLineEmployees' => count($employees),
        ];
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function add(array $actor, int $productId, array $input): array
    {
        $this->requireManager($actor);
        $product = $this->requireProduct($productId);
        if ($product['deleted_at'] !== null) {
            throw HttpException::validation(['effectiveFrom' => 'Restore this product before changing its rate.']);
        }
        $errors = [];
        Input::onlyFields($input, ['effectiveFrom', 'mrp', 'ptr', 'pts', 'scheme', 'netRate', 'reason'], $errors);
        [$month, $monthError] = $this->checkMonth($input['effectiveFrom'] ?? null);
        if ($monthError !== null) {
            $errors['effectiveFrom'] = $monthError;
        }
        $introduced = isset($product['introduced_from']) ? substr((string) $product['introduced_from'], 0, 10) : null;
        if ($monthError === null && $month !== null && $introduced !== null && $month < $introduced) {
            $errors['effectiveFrom'] = 'This product is introduced in ' . MonthClock::label($introduced) . '. Choose ' . MonthClock::label($introduced) . ' or a later month.';
        }
        $values = [];
        foreach (['mrp' => 'MRP', 'ptr' => 'PTR', 'pts' => 'PTS', 'netRate' => 'Net rate'] as $field => $label) {
            $values[$field] = Input::money($input, $field, $label, $errors);
            if ($values[$field] !== null && !isset($errors[$field]) && (float) $values[$field] > 9999999999.99) {
                $errors[$field] = "{$label} is too large.";
            }
        }
        if (array_key_exists('scheme', $input) && $input['scheme'] !== null && !is_string($input['scheme'])) {
            $errors['scheme'] = 'Scheme must be text such as 10+2.';
        }
        $scheme = Input::scheme(is_string($input['scheme'] ?? null) ? $input['scheme'] : '');
        if ($scheme['text'] !== null && mb_strlen($scheme['text']) > 50) {
            $errors['scheme'] = 'Scheme must be 50 characters or fewer.';
        }
        $reason = is_string($input['reason'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $input['reason']) ?? '') : '';
        if ($reason === '') {
            $errors['reason'] = 'Enter the reason for this rate change.';
        } elseif (mb_strlen($reason) < 5) {
            $errors['reason'] = 'Reason must be at least 5 characters.';
        } elseif (mb_strlen($reason) > 500) {
            $errors['reason'] = 'Reason must be 500 characters or fewer.';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $month = (string) $month;
        $new = [
            'mrp' => $values['mrp'],
            'ptr' => $values['ptr'],
            'pts' => $values['pts'],
            'scheme' => $scheme['text'],
            'net_rate' => $values['netRate'],
        ];

        $name = (string) $product['name'];
        $actorId = (int) $actor['id'];
        $rateId = $this->rates->transaction(function () use ($productId, $product, $month, $new, $scheme, $reason, $actorId, $name): int {
            $book = ProductRateBook::load([$productId]);
            $inForce = $book->rateFor($productId, $month) ?? $product;
            $fields = ProductRateBook::changedFields($inForce, $new);
            if ($fields === []) {
                throw HttpException::validation(['values' => 'These are the rates already in force from ' . MonthClock::label($month) . '. Change at least one value.']);
            }
            $id = $this->rates->insert([
                'product_id' => $productId,
                'effective_from' => $month,
                'mrp' => $new['mrp'],
                'ptr' => $new['ptr'],
                'pts' => $new['pts'],
                'scheme' => $new['scheme'],
                'scheme_buy_qty' => $scheme['buy'],
                'scheme_free_qty' => $scheme['free'],
                'net_rate' => $new['net_rate'],
                'reason' => $reason,
                'is_opening' => 0,
                'changed_by' => $actorId,
            ]);
            $after = ProductRateBook::load([$productId]);
            $this->syncProductColumns($productId, $after);
            $moved = $this->moveOpenLines($productId, $month, $after);

            $before = ProductRateBook::values($inForce);
            $diff = [];
            foreach (ProductRateBook::FIELDS as $column => $label) {
                if ($before[$column] !== $new[$column]) {
                    $diff[] = ['field' => $label, 'from' => $before[$column], 'to' => $new[$column], 'note' => 'Rate from ' . MonthClock::label($month) . ' · ' . $reason];
                }
            }
            $this->products->addChange($productId, $name, 'updated', $diff, $actorId);
            $historyBefore = ['Effective from' => null];
            $historyAfter = ['Effective from' => MonthClock::label($month)];
            foreach (ProductRateBook::FIELDS as $column => $label) {
                $historyBefore[$label] = $before[$column];
                $historyAfter[$label] = $new[$column];
            }
            $historyAfter['Reason'] = $reason;
            EntityHistory::recordDiff('product_rate', $id, $name . ' · from ' . MonthClock::label($month), $historyBefore, $historyAfter, $actorId);
            AuditLogger::record([
                'module' => 'products',
                'action' => 'rate_change',
                'targetType' => 'product',
                'targetId' => $productId,
                'targetLabel' => $name,
                'details' => [
                    'rateId' => $id,
                    'effectiveFrom' => MonthClock::key($month),
                    'fields' => $fields,
                    'reason' => $reason,
                    'savedLinesMoved' => $moved,
                ],
            ]);

            return $id;
        });

        return $this->history($actor, $productId) + ['added' => Presenter::id($rateId)];
    }

    /**
     * Opening rate for a new product, from the first day of the month it is introduced in
     * (the current month unless a later one is given).
     *
     * @param array<string, mixed> $values product columns
     */
    public function recordOpening(int $productId, array $values, ?int $actorId, ?string $introducedFrom = null): void
    {
        $this->rates->insert([
            'product_id' => $productId,
            'effective_from' => $introducedFrom ?? MonthClock::currentMonth(),
            'mrp' => $values['mrp'] ?? null,
            'ptr' => $values['ptr'] ?? null,
            'pts' => $values['pts'] ?? null,
            'scheme' => $values['scheme'] ?? null,
            'scheme_buy_qty' => $values['scheme_buy_qty'] ?? null,
            'scheme_free_qty' => $values['scheme_free_qty'] ?? null,
            'net_rate' => $values['net_rate'] ?? null,
            'reason' => 'Opening rate (product added)',
            'is_opening' => 1,
            'changed_by' => $actorId,
        ]);
    }

    /**
     * A scheduled product moves to another introduction month: its opening rate moves with it.
     * Refused when a later rate change would then start before the opening rate.
     */
    public function moveOpening(int $productId, string $month): void
    {
        foreach ($this->rates->forProduct($productId) as $row) {
            if (!(bool) $row['is_opening'] && (string) $row['effective_from'] < $month) {
                throw HttpException::validation(['introducedFrom' => 'A new rate already starts from ' . MonthClock::label((string) $row['effective_from']) . '. Choose that month or earlier.']);
            }
        }
        $this->rates->moveOpening($productId, $month);
    }

    /** @param array<string, mixed> $actor */
    public function canManage(array $actor): bool
    {
        return ($actor['role_slug'] ?? null) === 'super_admin' && Authorization::can($actor, self::PERMISSION);
    }

    /** @param array<string, mixed> $actor */
    private function requireManager(array $actor): void
    {
        if (!$this->canManage($actor)) {
            throw HttpException::forbidden('Only a Super Admin can change product rates.');
        }
    }

    /** @return array<string, mixed> */
    private function requireProduct(int $productId): array
    {
        return $this->products->find($productId) ?? throw HttpException::notFound('Product not found.');
    }

    /** "YYYY-MM" of the current month or later → "Y-m-01". */
    private function parseMonth(mixed $value): string
    {
        [$month, $error] = $this->checkMonth($value);
        if ($error !== null || $month === null) {
            throw HttpException::validation(['effectiveFrom' => (string) $error]);
        }

        return $month;
    }

    /** @return array{0: ?string, 1: ?string} month ("Y-m-01") and error */
    private function checkMonth(mixed $value): array
    {
        $month = Input::month($value);
        if ($month === null) {
            return [null, 'Choose the month and year the new rate starts.'];
        }
        if ($month < MonthClock::currentMonth()) {
            return [null, MonthClock::label($month) . ' is complete and locked. Choose ' . MonthClock::label(MonthClock::currentMonth()) . ' or a later month.'];
        }

        return [$month, null];
    }

    /**
     * Saved lines in open months from $month up to (not including) $until.
     *
     * @return list<array<string, mixed>>
     */
    private function linesCovered(int $productId, string $month, ?string $until): array
    {
        $from = max($month, MonthClock::currentMonth());

        return array_values(array_filter(
            $this->rates->openLines($productId, $from),
            static fn (array $line): bool => $until === null || MonthClock::monthStart((string) $line['financial_year'], (int) $line['month']) < $until
        ));
    }

    /** Saved lines of open months follow the rate in force for their month. Locked months never change. */
    private function moveOpenLines(int $productId, string $month, ProductRateBook $book): int
    {
        $moved = 0;
        foreach ($this->rates->openLines($productId, max($month, MonthClock::currentMonth())) as $line) {
            $lineMonth = MonthClock::monthStart((string) $line['financial_year'], (int) $line['month']);
            if (MonthClock::isRateLocked((string) $line['financial_year'], (int) $line['month'])) {
                continue;
            }
            $rate = $book->rateFor($productId, $lineMonth);
            if ($rate === null) {
                continue;
            }
            $from = ProductRateBook::values($line);
            $to = ProductRateBook::values($rate);
            if ($from === $to) {
                continue;
            }
            [$bonus] = BonusCalcMath::bonusAmount(BonusCalcMath::moneyString($line['product_sales_qty']), $to['net_rate']);
            $bonus ??= BonusCalcMath::moneyString($line['bonus_amount']);
            $this->rates->updateLineRates((int) $line['id'], [
                'mrp' => $to['mrp'],
                'ptr' => $to['ptr'],
                'pts' => $to['pts'],
                'scheme' => $to['scheme'],
                'net_rate' => $to['net_rate'],
                'bonus_amount' => $bonus,
            ]);
            EntityHistory::recordDiff(
                'bonus_calc_line',
                (int) $line['id'],
                (string) $line['product_name'] . ' · ' . MonthClock::label($lineMonth) . ' (rate change)',
                ['MRP' => $from['mrp'], 'PTR' => $from['ptr'], 'PTS' => $from['pts'], 'Scheme' => $from['scheme'], 'Net rate' => $from['net_rate'], 'Bonus amount' => BonusCalcMath::moneyString($line['bonus_amount'])],
                ['MRP' => $to['mrp'], 'PTR' => $to['ptr'], 'PTS' => $to['pts'], 'Scheme' => $to['scheme'], 'Net rate' => $to['net_rate'], 'Bonus amount' => $bonus],
            );
            $moved++;
        }

        return $moved;
    }

    /** The product's own rate columns hold the rate in force this month. */
    private function syncProductColumns(int $productId, ProductRateBook $book): void
    {
        $rate = $book->rateFor($productId, MonthClock::currentMonth());
        if ($rate === null) {
            return;
        }
        $this->rates->updateProductRates($productId, [
            'mrp' => $rate['mrp'],
            'ptr' => $rate['ptr'],
            'pts' => $rate['pts'],
            'scheme' => $rate['scheme'],
            'scheme_buy_qty' => $rate['scheme_buy_qty'],
            'scheme_free_qty' => $rate['scheme_free_qty'],
            'net_rate' => $rate['net_rate'],
        ]);
    }

    /** @param array<string, mixed> $product @return array<string, mixed> */
    private function presentProduct(array $product): array
    {
        return [
            'id' => Presenter::id($product['id']),
            'name' => (string) $product['name'],
            'introducedFrom' => isset($product['introduced_from']) ? MonthClock::key((string) $product['introduced_from']) : null,
            'introducedLabel' => isset($product['introduced_from']) ? MonthClock::label((string) $product['introduced_from']) : null,
            'code' => ($product['code'] ?? null) === '' ? null : ($product['code'] ?? null),
            'packagingUnit' => ($product['packaging_unit'] ?? null) === '' ? null : ($product['packaging_unit'] ?? null),
            'deleted' => $product['deleted_at'] !== null,
        ];
    }

    /** @param array<string, mixed> $row @param list<string> $changed @return array<string, mixed> */
    private function presentRate(array $row, string $status, array $changed, ?string $until): array
    {
        $values = ProductRateBook::values($row);

        return [
            'id' => Presenter::id($row['id']),
            'effectiveFrom' => MonthClock::key((string) $row['effective_from']),
            'effectiveLabel' => MonthClock::label((string) $row['effective_from']),
            'effectiveUntil' => $until === null ? null : MonthClock::key($until),
            'effectiveUntilLabel' => $until === null ? null : MonthClock::label($until),
            'mrp' => $values['mrp'],
            'ptr' => $values['ptr'],
            'pts' => $values['pts'],
            'scheme' => $values['scheme'],
            'netRate' => $values['net_rate'],
            'reason' => (string) $row['reason'],
            'isOpening' => (bool) $row['is_opening'],
            'changedBy' => $row['changed_by_name'] ?? null,
            'changedAt' => Presenter::iso($row['created_at']),
            'status' => $status,
            'changedFields' => $changed,
        ];
    }
}
