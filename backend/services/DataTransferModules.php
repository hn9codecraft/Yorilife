<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BonusCalcRepository;
use App\Repositories\DataTransferRepository;
use App\Repositories\SalesOfficeRepository;
use App\Utils\HttpException;

/**
 * The 9 Import & Export modules: CSV columns, sample rows, export rows and how
 * one CSV row is saved. Every save goes through the module's own service
 * (SalesOfficeService, SalesEmployeeService, ProductService, BonusCalcService,
 * EmployeeService, UserService ...), so validation, audit logs, change history,
 * opening rates and app-login creation are exactly the same as on the screens.
 *
 * A blank optional cell keeps the value already saved on an existing record
 * (the same rule as the Excel import); it is empty on a new record.
 */
final class DataTransferModules
{
    public const KEYS = [
        'states', 'headquarters', 'employees', 'stockists', 'product_categories',
        'products', 'bonus_calc', 'announcement_employees', 'erp_users',
    ];

    /** Stockist licence columns: CSV column => [service field, label]. */
    private const LICENCES = [
        'drug_licence_no' => 'drugLicenceNo',
        'drug_licence_valid_upto' => 'drugLicenceValidUpto',
        'drug_20b_no' => 'drugLicence20bNo',
        'drug_20b_valid_upto' => 'drugLicence20bValidUpto',
        'drug_21b_no' => 'drugLicence21bNo',
        'drug_21b_valid_upto' => 'drugLicence21bValidUpto',
        'food_licence_no' => 'foodLicenceNo',
        'food_licence_valid_upto' => 'foodLicenceValidUpto',
        'fssai_no' => 'fssaiLicenceNo',
        'fssai_valid_upto' => 'fssaiLicenceValidUpto',
    ];

    private const IMPORT_ROLES = ['admin', 'sales_manager', 'sales_user'];

    public function __construct(
        private readonly DataTransferRepository $repo = new DataTransferRepository(),
    ) {
    }

    public static function exists(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    /** @return array<string, mixed> */
    public static function definition(string $key): array
    {
        $all = self::definitions();
        if (!isset($all[$key])) {
            throw HttpException::notFound('Unknown import / export module.');
        }

        return $all[$key];
    }

    /**
     * columns: CSV header in order (export, sample and error files).
     * importColumns: the columns an import reads (others are ignored).
     * required: cells that must not be blank. key: what identifies an existing record.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        $stockistColumns = ['code', 'name', 'headquarter', 'assigned_to', 'address', 'email', 'phone', 'pincode', ...array_keys(self::LICENCES)];
        $bonusImport = ['financial_year', 'month', 'employee_code', 'stockist_code', 'sku', 'sec_qty', 'extra_qty', 'closing_stock'];

        return [
            'states' => [
                'label' => 'State List',
                'group' => 'Sales Office',
                'description' => 'States (Location list). An existing state is matched by code, then by name.',
                'table' => 'locations',
                'columns' => ['name', 'code'],
                'required' => ['name'],
                'key' => ['code', 'name'],
                'filters' => [],
                'sample' => [['Gujarat', 'GUJ'], ['Maharashtra', 'MH']],
            ],
            'headquarters' => [
                'label' => 'Headquarter List',
                'group' => 'Sales Office',
                'description' => 'Headquarters of each state. Give the state by state_code or state_name. Matched by code, then by state + name.',
                'table' => 'location_headquarters',
                'columns' => ['state_code', 'state_name', 'name', 'code', 'address', 'pincode', 'phone', 'email'],
                'required' => ['name'],
                'key' => ['code', 'name'],
                'filters' => [],
                'sample' => [
                    ['GUJ', 'Gujarat', 'Ahmedabad', 'HQ-101', '12 Ashram Road, Navrangpura', '380009', '9876543210', 'ahmedabad.hq@example.com'],
                    ['GUJ', 'Gujarat', 'Surat', 'HQ-102', 'Ring Road', '395002', '', ''],
                ],
            ],
            'employees' => [
                'label' => 'Employee List',
                'group' => 'Sales Office',
                'description' => 'Sales employees. states, headquarters and reports_to take codes (or names / emails) separated by ";" (also "|" or ","). An employee with an email gets an app login automatically. Matched by employee_code, then by email.',
                'table' => 'sales_employees',
                'columns' => ['employee_code', 'first_name', 'last_name', 'designation', 'email', 'phone', 'states', 'headquarters', 'reports_to'],
                'required' => ['employee_code', 'first_name'],
                'key' => ['employee_code'],
                'filters' => [],
                'designations' => array_keys(SalesEmployeeService::DESIGNATIONS),
                'sample' => [
                    ['YL-001', 'Ramesh', 'Patel', 'ZSM', 'ramesh.patel@example.com', '9876500001', 'GUJ', 'HQ-101', ''],
                    ['YL-002', 'Suresh', 'Shah', 'BO', 'suresh.shah@example.com', '9876500002', 'GUJ', 'HQ-101; HQ-102', 'YL-001'],
                ],
            ],
            'stockists' => [
                'label' => 'Stockist Entry',
                'group' => 'Sales Office',
                'description' => 'Stockists. headquarter is a Headquarter List code (or name); assigned_to is an employee_code (or email). Dates are YYYY-MM-DD (DD-MM-YYYY is also read). Matched by code.',
                'table' => 'stockists',
                'columns' => $stockistColumns,
                'required' => ['code', 'name'],
                'key' => ['code'],
                'filters' => [],
                'sample' => [
                    ['STK-AHD-001', 'Shree Medical Agency', 'HQ-101', 'YL-002', 'Shop 4, Relief Road', 'shree.medical@example.com', '9876511111', '380001',
                        'DL-GJ-1001', '2027-03-31', '20B-GJ-1001', '2027-03-31', '21B-GJ-1001', '2027-03-31', 'FL-1001', '2026-12-31', '10012345678901', '2027-06-30'],
                    ['STK-SUR-001', 'Navkar Pharma', 'HQ-102', '', 'Station Road', '', '', '395003', '', '', '', '', '', '', '', '', '', ''],
                ],
            ],
            'product_categories' => [
                'label' => 'Product Types & Product Groups',
                'group' => 'Products',
                'description' => 'kind is "type" (Product Type) or "group" (Product Group). A name that already exists is left as it is.',
                'table' => null,
                'columns' => ['kind', 'name'],
                'required' => ['kind', 'name'],
                'key' => ['kind', 'name'],
                'filters' => [],
                'sample' => [['type', 'Tablet'], ['type', 'Syrup'], ['group', 'Cardiac']],
            ],
            'products' => [
                'label' => 'Products',
                'group' => 'Products',
                'description' => 'Products with their opening rates. introduced_in is YYYY-MM. product_type / product_group are names from Product Types & Groups. A new product gets its opening rate in Rate History; on an existing product rates change only from Rate History, so the CSV rates must match the rates in force. Matched by sku.',
                'table' => 'products',
                'columns' => ['sku', 'name', 'introduced_in', 'product_type', 'packaging_unit', 'product_group', 'mrp', 'ptr', 'pts', 'scheme', 'net_rate'],
                'required' => ['sku', 'name'],
                'key' => ['sku'],
                'filters' => [],
                'sample' => [
                    ['ROSUYOR-10', 'Rosuyor 10', self::currentMonth(), 'Tablet', '10 x 10', 'Cardiac', '120.00', '96.00', '91.43', '10+1', '83.12'],
                    ['YORICAL-SYP', 'Yorical Syrup', self::currentMonth(), 'Syrup', '200 ml', '', '150.00', '120.00', '114.29', '', '114.29'],
                ],
            ],
            'bonus_calc' => [
                'label' => 'Bonus Calc',
                'group' => 'Bonus Calc',
                'description' => 'Month quantities. financial_year is like 2026-27, month is 1-12 (or a month name). Blank financial_year / month cells use the financialYear / month sent with the upload. The employee must already be on the Bonus Calc list for the year and the stockist assigned to them. employee_name, stockist_name, product_name and net_rate are for reading only.',
                'table' => 'bonus_calc_lines',
                'columns' => [...$bonusImport, 'employee_name', 'stockist_name', 'product_name', 'net_rate'],
                'importColumns' => $bonusImport,
                'required' => ['employee_code', 'stockist_code', 'sku'],
                'key' => ['financial_year', 'month', 'employee_code', 'stockist_code', 'sku'],
                'filters' => [
                    ['key' => 'financialYear', 'label' => 'Financial year', 'type' => 'financial_year', 'required' => true, 'example' => '2026-27'],
                    ['key' => 'month', 'label' => 'Month', 'type' => 'month', 'required' => false, 'example' => '4'],
                    ['key' => 'salesEmployeeId', 'label' => 'Employee', 'type' => 'id', 'required' => false],
                    ['key' => 'stockistId', 'label' => 'Stockist', 'type' => 'id', 'required' => false],
                ],
                'importOptions' => [
                    ['key' => 'financialYear', 'label' => 'Financial year (used when the cell is blank)', 'type' => 'financial_year', 'required' => false],
                    ['key' => 'month', 'label' => 'Month (used when the cell is blank)', 'type' => 'month', 'required' => false],
                ],
                'sample' => [
                    ['2026-27', '4', 'YL-002', 'STK-AHD-001', 'ROSUYOR-10', '28', '4', '6', 'Suresh Shah', 'Shree Medical Agency', 'Rosuyor 10', '83.12'],
                    ['2026-27', '4', 'YL-002', 'STK-AHD-001', 'YORICAL-SYP', '12', '0', '3', 'Suresh Shah', 'Shree Medical Agency', 'Yorical Syrup', '114.29'],
                ],
            ],
            'announcement_employees' => [
                'label' => 'Announcements > Employees',
                'group' => 'Announcements',
                'description' => 'The announcement employee list. location is a state code or name; headquarters is a headquarters code or name; status is active or inactive. Matched by email, then by a unique name.',
                'table' => 'employees',
                'columns' => ['name', 'email', 'phone', 'role', 'location', 'headquarters', 'status'],
                'required' => ['name'],
                'key' => ['email', 'name'],
                'filters' => [],
                'sample' => [
                    ['Priya Desai', 'priya.desai@example.com', '9876522222', 'Field Officer', 'GUJ', 'HQ-101', 'active'],
                    ['Amit Joshi', 'amit.joshi@example.com', '', 'Area Manager', 'Gujarat', '', 'active'],
                ],
            ],
            'erp_users' => [
                'label' => 'System & Audit > Users',
                'group' => 'System & Audit',
                'description' => 'ERP office logins. Passwords are never exported. Import creates or updates Admin, Sales Manager and Sales User accounts only; a new account gets a random password that is never shown, so set it with Users > Reset password. status is active, disabled or locked. Matched by email.',
                'table' => 'users',
                'columns' => ['name', 'email', 'role', 'status'],
                'required' => ['name', 'email'],
                'key' => ['email'],
                'filters' => [],
                'roles' => ['Admin', 'Sales Manager', 'Sales User'],
                'sample' => [
                    ['Neha Mehta', 'neha.mehta@example.com', 'Sales Manager', 'active'],
                    ['Karan Trivedi', 'karan.trivedi@example.com', 'Sales User', 'active'],
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function importColumns(string $key): array
    {
        $definition = self::definition($key);

        return $definition['importColumns'] ?? $definition['columns'];
    }

    /** Metadata for GET /api/data-transfers/modules. @return list<array<string, mixed>> */
    public static function metadata(): array
    {
        $out = [];
        foreach (self::definitions() as $key => $d) {
            $importColumns = $d['importColumns'] ?? $d['columns'];
            $entry = [
                'key' => $key,
                'label' => $d['label'],
                'group' => $d['group'],
                'description' => $d['description'],
                'columns' => $d['columns'],
                'importColumns' => $importColumns,
                'readOnlyColumns' => array_values(array_diff($d['columns'], $importColumns)),
                'requiredFields' => $d['required'],
                'keyFields' => $d['key'],
                'filters' => $d['filters'],
                'importOptions' => $d['importOptions'] ?? [],
                'supportsImport' => true,
                'supportsExport' => true,
                'sampleUrl' => '/api/data-transfers/sample/' . $key,
            ];
            foreach (['designations', 'roles'] as $extra) {
                if (isset($d[$extra])) {
                    $entry[$extra] = $d[$extra];
                }
            }
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * Export rows in CSV column order.
     *
     * @param array{financialYear?: ?string, month?: ?int, salesEmployeeId?: ?int, stockistId?: ?int} $filters
     * @return list<list<mixed>>
     */
    public function exportRows(string $key, array $filters): array
    {
        return match ($key) {
            'states' => $this->repo->exportStates(),
            'headquarters' => $this->repo->exportHeadquarters(),
            'employees' => $this->repo->exportEmployees(),
            'stockists' => $this->repo->exportStockists(),
            'product_categories' => $this->repo->exportProductCategories(),
            'products' => $this->repo->exportProducts(),
            'bonus_calc' => $this->repo->exportBonusCalc((string) $filters['financialYear'], $filters['month'] ?? null, $filters['salesEmployeeId'] ?? null, $filters['stockistId'] ?? null),
            'announcement_employees' => $this->repo->exportAnnouncementEmployees(),
            'erp_users' => $this->repo->exportUsers(),
            default => throw HttpException::notFound('Unknown import / export module.'),
        };
    }

    /** Duplicate check inside one file: the identity of a row (null = no check). @param array<string, string> $v */
    public static function rowKey(string $key, array $v): ?string
    {
        $parts = match ($key) {
            'states' => [$v['code'] !== '' ? 'c:' . mb_strtoupper($v['code']) : 'n:' . mb_strtolower($v['name'])],
            'headquarters' => [$v['code'] !== '' ? 'c:' . mb_strtolower($v['code']) : 'n:' . mb_strtolower(($v['state_code'] ?: $v['state_name']) . '|' . $v['name'])],
            'employees' => [mb_strtolower($v['employee_code'])],
            'stockists' => [mb_strtolower($v['code'])],
            'product_categories' => [mb_strtolower($v['kind']), mb_strtolower($v['name'])],
            'products' => [mb_strtolower($v['sku'])],
            'bonus_calc' => [$v['financial_year'], $v['month'], mb_strtolower($v['employee_code']), mb_strtolower($v['stockist_code']), mb_strtolower($v['sku'])],
            'announcement_employees' => [$v['email'] !== '' ? 'e:' . mb_strtolower($v['email']) : 'n:' . mb_strtolower($v['name'])],
            'erp_users' => [mb_strtolower($v['email'])],
            default => [],
        };

        return $parts === [] ? null : implode('#', $parts);
    }

    /**
     * Validate and save one row. Throws HttpException (422 field errors) when
     * the row is invalid. With $apply false only a module that would send a
     * push notification (bonus_calc) stops before saving; the caller rolls the
     * whole preview back.
     *
     * @param array<string, string> $v CSV values by column
     * @param array<string, mixed> $actor
     * @param array{financialYear: ?string, month: ?int} $options
     * @return array{action: string, id: int, label: string, appLogin?: bool}
     */
    public function apply(string $key, array $v, array $actor, array $options, bool $apply): array
    {
        return match ($key) {
            'states' => $this->applyState($v),
            'headquarters' => $this->applyHeadquarters($v),
            'employees' => $this->applyEmployee($v),
            'stockists' => $this->applyStockist($v),
            'product_categories' => $this->applyCategory($v),
            'products' => $this->applyProduct($v, $actor),
            'bonus_calc' => $this->applyBonus($v, $actor, $options, $apply),
            'announcement_employees' => $this->applyAnnouncementEmployee($v, $actor),
            'erp_users' => $this->applyUser($v, $actor),
            default => throw HttpException::notFound('Unknown import / export module.'),
        };
    }

    /**
     * Service field name (from a 422) to the CSV column it came from.
     */
    public static function column(string $key, string $field): string
    {
        $common = [
            'name' => 'name', 'code' => 'code', 'email' => 'email', 'phone' => 'phone', 'address' => 'address',
            'pincode' => 'pincode', 'status' => 'status', 'role' => 'role',
        ];
        $maps = [
            'states' => [],
            'headquarters' => ['locationId' => 'state_code'],
            'employees' => [
                'firstName' => 'first_name', 'lastName' => 'last_name', 'employeeCode' => 'employee_code', 'designation' => 'designation',
                'locationIds' => 'states', 'locationHeadquartersIds' => 'headquarters', 'managers' => 'reports_to',
            ],
            'stockists' => ['locationHeadquartersId' => 'headquarter', 'headquartersId' => 'headquarter', 'assignedEmployeeId' => 'assigned_to'] + array_flip(self::LICENCES),
            'product_categories' => ['kind' => 'kind'],
            'products' => [
                'sku' => 'sku', 'code' => 'sku', 'introducedFrom' => 'introduced_in', 'productTypeId' => 'product_type', 'productGroupId' => 'product_group',
                'packagingUnit' => 'packaging_unit', 'mrp' => 'mrp', 'ptr' => 'ptr', 'pts' => 'pts', 'scheme' => 'scheme', 'netRate' => 'net_rate',
            ],
            'bonus_calc' => ['financialYear' => 'financial_year', 'month' => 'month', 'employeeIds' => 'employee_code'],
            'announcement_employees' => ['locationId' => 'location', 'headquartersId' => 'headquarters'],
            'erp_users' => [],
        ];
        $map = ($maps[$key] ?? []) + $common;
        if (isset($map[$field])) {
            return $map[$field];
        }
        if ($key === 'employees' && str_starts_with($field, 'manager')) {
            return 'reports_to';
        }
        if ($key === 'bonus_calc') {
            if (preg_match('/-(secQty|extraQty|closingStock|productId)$/', $field, $m) === 1) {
                return ['secQty' => 'sec_qty', 'extraQty' => 'extra_qty', 'closingStock' => 'closing_stock', 'productId' => 'sku'][$m[1]];
            }
            if (preg_match('/^s\d+-p\d+$/', $field) === 1) {
                return 'stockist_code';
            }
        }
        $columns = self::definition($key)['columns'];

        return in_array($field, $columns, true) ? $field : 'record';
    }

    // ---- modules --------------------------------------------------------------

    /** @param array<string, string> $v */
    private function applyState(array $v): array
    {
        $code = mb_strtoupper($v['code']);
        $existing = $code !== '' ? $this->repo->locationByCode($code) : null;
        $existing ??= $this->repo->locationByName($v['name']);
        $payload = ['name' => $v['name'], 'code' => $code !== '' ? $code : (string) ($existing['code'] ?? '')];
        $service = new SalesOfficeService();

        if ($existing === null) {
            $id = (int) $service->createLocation($payload)['id'];

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        $before = $this->repo->snapshot('locations', $id);
        $service->updateLocation($id, $payload);

        return ['action' => $this->repo->snapshot('locations', $id) === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /** @param array<string, string> $v */
    private function applyHeadquarters(array $v): array
    {
        $location = null;
        if ($v['state_code'] !== '') {
            $location = $this->repo->locationByCodeOrName($v['state_code']);
        }
        if ($location === null && $v['state_name'] !== '') {
            $location = $this->repo->locationByCodeOrName($v['state_name']);
        }
        if ($location === null) {
            throw HttpException::validation(['locationId' => $v['state_code'] === '' && $v['state_name'] === ''
                ? 'Enter state_code or state_name.' : 'No state has this code or name. Import it on State List first.']);
        }
        $locationId = (int) $location['id'];
        $existing = $v['code'] !== '' ? $this->repo->locationHeadquartersByCode($v['code']) : null;
        $existing ??= $this->repo->locationHeadquartersByName($locationId, $v['name']);
        $payload = ['locationId' => $locationId, 'name' => $v['name']];
        foreach (['code', 'address', 'pincode', 'phone', 'email'] as $column) {
            if ($v[$column] !== '') {
                $payload[$column] = $v[$column];
            }
        }
        $service = new SalesOfficeService();
        if ($existing === null) {
            $service->createLocationHeadquarters($payload);
            $created = ($v['code'] !== '' ? $this->repo->locationHeadquartersByCode($v['code']) : null)
                ?? $this->repo->locationHeadquartersByName($locationId, $v['name']);

            return ['action' => 'created', 'id' => (int) ($created['id'] ?? 0), 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        $before = $this->repo->snapshot('location_headquarters', $id);
        $service->updateLocationHeadquarters($id, $payload);

        return ['action' => $this->repo->snapshot('location_headquarters', $id) === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /** @param array<string, string> $v */
    private function applyEmployee(array $v): array
    {
        $existing = $this->repo->activeSalesEmployeeByCode($v['employee_code']);
        if ($existing === null && $v['email'] !== '') {
            $existing = $this->repo->activeSalesEmployeeByEmail($v['email']);
        }
        $input = [];
        foreach (['first_name' => 'firstName', 'last_name' => 'lastName', 'employee_code' => 'employeeCode', 'phone' => 'phone', 'email' => 'email', 'designation' => 'designation'] as $column => $field) {
            if ($v[$column] !== '') {
                $input[$field] = $column === 'designation' ? mb_strtoupper($v[$column]) : $v[$column];
            }
        }
        $errors = [];
        $stateIds = [];
        foreach (self::split($v['states']) as $part) {
            $location = $this->repo->locationByCodeOrName($part);
            if ($location === null) {
                $errors['locationIds'] = "Unknown state \"{$part}\". Use State List codes or names.";
                break;
            }
            $stateIds[(int) $location['id']] = (int) $location['id'];
        }
        $hqIds = [];
        $hqStates = [];
        foreach (self::split($v['headquarters']) as $part) {
            $office = $this->repo->locationHeadquartersByCodeOrName($part, array_values($stateIds));
            if ($office === null || $office === false) {
                $errors['locationHeadquartersIds'] = $office === false
                    ? "More than one headquarter is named \"{$part}\". Use its code."
                    : "Unknown headquarter \"{$part}\". Use Headquarter List codes or names.";
                break;
            }
            $hqIds[(int) $office['id']] = (int) $office['id'];
            $hqStates[(int) $office['location_id']] = (int) $office['location_id'];
        }
        $managers = [];
        foreach (self::split($v['reports_to']) as $part) {
            $manager = $this->repo->activeSalesEmployeeByCode($part) ?? (str_contains($part, '@') ? $this->repo->activeSalesEmployeeByEmail($part) : null);
            if ($manager === null) {
                $errors['managers'] = "No employee has the code or email \"{$part}\".";
                break;
            }
            $designation = (string) ($manager['designation'] ?? '');
            if ($designation === '') {
                $errors['managers'] = "Employee \"{$part}\" has no designation, so they cannot be a manager.";
                break;
            }
            if (isset($managers[$designation])) {
                $errors['managers'] = "Only one {$designation} can be given in reports_to.";
                break;
            }
            $managers[$designation] = (int) $manager['id'];
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        if ($stateIds !== []) {
            $input['locationIds'] = array_values($stateIds);
        } elseif ($hqIds !== []) {
            // States left blank: the states of the given headquarters (plus the saved ones on an update).
            $current = $existing === null ? [] : $this->repo->salesEmployeeStateIds((int) $existing['id']);
            $input['locationIds'] = array_values(array_unique([...$current, ...array_values($hqStates)]));
        }
        if ($hqIds !== []) {
            $input['locationHeadquartersIds'] = array_values($hqIds);
        }
        if ($managers !== []) {
            $input['managers'] = $managers;
        }

        $service = new SalesEmployeeService();
        $label = trim($v['first_name'] . ' ' . $v['last_name']);
        if ($existing === null) {
            $id = (int) $service->create($input)['id'];

            return ['action' => 'created', 'id' => $id, 'label' => $label, 'appLogin' => $this->repo->salesEmployeeHasLogin($id)];
        }
        $id = (int) $existing['id'];
        $hadLogin = $this->repo->salesEmployeeHasLogin($id);
        $before = $this->repo->snapshot('sales_employees', $id);
        $service->update($id, $input);
        $after = $this->repo->snapshot('sales_employees', $id);

        return ['action' => $after === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $label, 'appLogin' => !$hadLogin && $this->repo->salesEmployeeHasLogin($id)];
    }

    /** @param array<string, string> $v */
    private function applyStockist(array $v): array
    {
        $existing = $this->repo->stockistByCode($v['code']);
        $input = ['name' => $v['name'], 'code' => $v['code']];
        $errors = [];
        if ($v['headquarter'] !== '') {
            $office = $this->repo->locationHeadquartersByCodeOrName($v['headquarter']);
            if ($office === null || $office === false) {
                $errors['locationHeadquartersId'] = $office === false
                    ? 'More than one headquarter has this name. Use its code.'
                    : 'No headquarter has this code or name.';
            } else {
                $input['locationHeadquartersId'] = (int) $office['id'];
            }
        }
        if ($v['assigned_to'] !== '') {
            $employee = $this->repo->activeSalesEmployeeByCode($v['assigned_to'])
                ?? (str_contains($v['assigned_to'], '@') ? $this->repo->activeSalesEmployeeByEmail($v['assigned_to']) : null);
            if ($employee === null) {
                $errors['assignedEmployeeId'] = 'No employee has this employee code or email.';
            } else {
                $input['assignedEmployeeId'] = (int) $employee['id'];
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        foreach (['address', 'pincode', 'phone', 'email'] as $column) {
            if ($v[$column] !== '') {
                $input[$column] = $v[$column];
            }
        }
        foreach (self::LICENCES as $column => $field) {
            if ($v[$column] !== '') {
                $input[$field] = str_ends_with($column, '_valid_upto') ? self::date($v[$column]) : $v[$column];
            }
        }
        $service = new SalesOfficeService();
        if ($existing === null) {
            $service->createStockist($input);
            $id = (int) ($this->repo->stockistByCode($v['code'])['id'] ?? 0);

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        $before = $this->repo->snapshot('stockists', $id);
        $service->updateStockist($id, $input);

        return ['action' => $this->repo->snapshot('stockists', $id) === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /** @param array<string, string> $v */
    private function applyCategory(array $v): array
    {
        $kind = self::categoryKind($v['kind']);
        if ($kind === null) {
            throw HttpException::validation(['kind' => 'Use "type" (Product Type) or "group" (Product Group).']);
        }
        $existing = $this->repo->activeCategoryByName($kind, $v['name']);
        $service = new ProductCategoryService($kind);
        if ($existing === null) {
            $id = (int) $service->create(['name' => $v['name']])['id'];

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        if ((string) $existing['name'] === $v['name']) {
            return ['action' => 'unchanged', 'id' => $id, 'label' => $v['name']];
        }
        $service->update($id, ['name' => $v['name']]);

        return ['action' => 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /** @param array<string, string> $v @param array<string, mixed> $actor */
    private function applyProduct(array $v, array $actor): array
    {
        $existing = $this->repo->activeProductBySku($v['sku']);
        $input = ['sku' => $v['sku'], 'name' => $v['name']];
        $errors = [];
        foreach (['product_type' => ['type', 'productTypeId', 'product type'], 'product_group' => ['group', 'productGroupId', 'product group']] as $column => [$kind, $field, $label]) {
            if ($v[$column] === '') {
                continue;
            }
            $term = $this->repo->activeCategoryByName($kind, $v[$column]);
            if ($term === null) {
                $errors[$field] = "No {$label} is named \"{$v[$column]}\". Import it on Product Types & Product Groups first.";
            } else {
                $input[$field] = (int) $term['id'];
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        foreach (['packaging_unit' => 'packagingUnit', 'mrp' => 'mrp', 'ptr' => 'ptr', 'pts' => 'pts', 'scheme' => 'scheme', 'net_rate' => 'netRate'] as $column => $field) {
            if ($v[$column] !== '') {
                $input[$field] = $v[$column];
            }
        }
        if ($v['introduced_in'] !== '') {
            $input['introducedFrom'] = self::yearMonth($v['introduced_in']);
        }
        $service = new ProductService();
        if ($existing === null) {
            $id = (int) $service->create($actor, $input)['id'];

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        $before = $this->repo->snapshot('products', $id);
        $service->update($actor, $id, $input);

        return ['action' => $this->repo->snapshot('products', $id) === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /**
     * @param array<string, string> $v
     * @param array<string, mixed> $actor
     * @param array{financialYear: ?string, month: ?int} $options
     */
    private function applyBonus(array $v, array $actor, array $options, bool $apply): array
    {
        $errors = [];
        $year = $v['financial_year'] !== '' ? self::financialYear($v['financial_year']) : ($options['financialYear'] ?? null);
        if ($year === null) {
            $errors['financialYear'] = $v['financial_year'] === '' ? 'Enter the financial year (for example 2026-27).' : 'Use a financial year such as 2026-27.';
        }
        $month = $v['month'] !== '' ? self::month($v['month']) : ($options['month'] ?? null);
        if ($month === null) {
            $errors['month'] = $v['month'] === '' ? 'Enter the month (1-12).' : 'Use a month number 1-12 or a month name.';
        }
        $employee = $this->repo->activeSalesEmployeeByCode($v['employee_code']);
        if ($employee === null) {
            $errors['employee_code'] = 'No employee has this employee code.';
        }
        $stockist = $this->repo->stockistByCode($v['stockist_code']);
        if ($stockist === null) {
            $errors['stockist_code'] = 'No stockist has this code.';
        }
        $product = $this->repo->activeProductBySku($v['sku']);
        if ($product === null) {
            $errors['sku'] = 'No active product has this SKU.';
        }
        $quantities = [];
        foreach (['sec_qty' => ['secQty', 'Sec. Qty'], 'extra_qty' => ['extraQty', 'Extra Qty'], 'closing_stock' => ['closingStock', 'Closing Stock']] as $column => [$field, $label]) {
            if ($v[$column] === '') {
                continue;
            }
            [$value, $error] = BonusCalcMath::quantity($v[$column], $label);
            if ($error !== null) {
                $errors[$column] = $error;
            } else {
                $quantities[$field] = $value;
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $employeeId = (int) $employee['id'];
        $stockistId = (int) $stockist['id'];
        $productId = (int) $product['id'];
        if ((new BonusCalcRepository())->activeRowForEmployee($year, $employeeId) === null) {
            throw HttpException::validation(['employee_code' => "This employee is not on the Bonus Calc list for {$year}. Add them on Bonus Calc first."]);
        }
        $slot = $this->repo->bonusLine($year, $employeeId, $month, $stockistId, $productId);
        if ($slot === null && (int) ($stockist['assigned_employee_id'] ?? 0) !== $employeeId
            && !$this->repo->stockistHasLinesInMonth($year, $employeeId, $month, $stockistId)) {
            throw HttpException::validation(['stockist_code' => 'That stockist is not assigned to this employee.']);
        }
        $monthStart = MonthClock::monthStart($year, $month);
        if ($slot === null && substr((string) $product['introduced_from'], 0, 10) > $monthStart) {
            throw HttpException::validation(['sku' => $product['name'] . ' is introduced in ' . MonthClock::label(substr((string) $product['introduced_from'], 0, 10)) . ', so it cannot be used in ' . MonthClock::label($monthStart) . '.']);
        }
        $label = "{$v['employee_code']} / {$v['stockist_code']} / {$v['sku']} / {$year} M{$month}";
        $columns = ['secQty' => 'sec_qty', 'extraQty' => 'extra_qty', 'closingStock' => 'closing_stock'];
        $normalise = static fn (mixed $value): ?string => $value === null || $value === '' ? null : BonusCalcMath::moneyString($value);
        $beforeValues = [];
        foreach ($columns as $field => $column) {
            $beforeValues[$field] = $slot === null ? null : $normalise($slot[$column]);
        }
        if (!$apply) {
            $afterValues = array_merge($beforeValues, array_map($normalise, $quantities));
            $action = $slot === null
                ? ($quantities === [] ? 'unchanged' : 'created')
                : ($afterValues === $beforeValues ? 'unchanged' : 'updated');

            return ['action' => $action, 'id' => (int) ($slot['id'] ?? 0), 'label' => $label];
        }
        if ($quantities === []) {
            return ['action' => 'unchanged', 'id' => (int) ($slot['id'] ?? 0), 'label' => $label];
        }
        (new BonusCalcService())->saveMonth($year, $employeeId, (string) $month, ['lines' => [['stockistId' => $stockistId, 'productId' => $productId] + $quantities]], $actor);
        $after = $this->repo->bonusLine($year, $employeeId, $month, $stockistId, $productId);
        $afterValues = [];
        foreach ($columns as $field => $column) {
            $afterValues[$field] = $after === null ? null : $normalise($after[$column]);
        }
        $action = $slot === null ? ($after === null ? 'unchanged' : 'created') : ($afterValues === $beforeValues ? 'unchanged' : 'updated');

        return ['action' => $action, 'id' => (int) ($after['id'] ?? $slot['id'] ?? 0), 'label' => $label];
    }

    /** @param array<string, string> $v @param array<string, mixed> $actor */
    private function applyAnnouncementEmployee(array $v, array $actor): array
    {
        $existing = $v['email'] !== '' ? $this->repo->announcementEmployeeByEmail($v['email']) : null;
        if ($existing === null) {
            $sameName = $this->repo->announcementEmployeesByName($v['name']);
            if (count($sameName) === 1 && ($v['email'] === '' || $sameName[0]['email'] === null || $sameName[0]['email'] === '')) {
                $existing = $sameName[0];
            }
        }
        $errors = [];
        $locationId = $existing['location_id'] ?? null;
        if ($v['location'] !== '') {
            $location = $this->repo->locationByCodeOrName($v['location']);
            if ($location === null) {
                $errors['locationId'] = 'No state has this code or name.';
            } else {
                $locationId = (int) $location['id'];
            }
        }
        $headquartersId = $existing['headquarters_id'] ?? null;
        if ($v['headquarters'] !== '') {
            $office = $this->repo->officeByCodeOrName($v['headquarters']);
            if ($office === null) {
                $errors['headquartersId'] = 'No headquarters has this code or name.';
            } else {
                $headquartersId = (int) $office['id'];
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $keep = static fn (string $value, mixed $current): ?string => $value !== '' ? $value : ($current === null || $current === '' ? null : (string) $current);
        $input = [
            'name' => $v['name'],
            'email' => $keep($v['email'], $existing['email'] ?? null),
            'phone' => $keep($v['phone'], $existing['phone'] ?? null),
            'role' => $keep($v['role'], $existing['role'] ?? null),
            'status' => $v['status'] !== '' ? mb_strtolower($v['status']) : (string) ($existing['status'] ?? 'active'),
            'locationId' => $locationId === null ? null : (int) $locationId,
            'headquartersId' => $headquartersId === null ? null : (int) $headquartersId,
        ];
        $service = new EmployeeService();
        if ($existing === null) {
            $id = (int) $service->create($input, $actor)['id'];

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        $before = $this->repo->snapshot('employees', $id);
        unset($before['updated_by']);
        $service->update($id, $input, $actor);
        $after = $this->repo->snapshot('employees', $id);
        unset($after['updated_by']);

        return ['action' => $after === $before ? 'unchanged' : 'updated', 'id' => $id, 'label' => $v['name']];
    }

    /** @param array<string, string> $v @param array<string, mixed> $actor */
    private function applyUser(array $v, array $actor): array
    {
        $role = null;
        if ($v['role'] !== '') {
            $role = self::roleSlug($v['role']);
            if ($role === null || !in_array($role, self::IMPORT_ROLES, true)) {
                throw HttpException::validation(['role' => 'Use Admin, Sales Manager or Sales User. Super Admin and app logins cannot be imported.']);
            }
        }
        $status = $v['status'] !== '' ? mb_strtolower($v['status']) : null;
        $existing = $this->repo->userByEmail($v['email']);
        $service = new UserService();
        if ($existing === null) {
            if ($role === null) {
                throw HttpException::validation(['role' => 'Enter the role (Admin, Sales Manager or Sales User).']);
            }
            $created = $service->create($actor, [
                'name' => $v['name'],
                'email' => $v['email'],
                'role' => $role,
                'password' => self::temporaryPassword(),
            ]);
            $id = (int) $created['id'];
            if ($status !== null && $status !== 'active') {
                $service->update($actor, $id, ['status' => $status]);
            }

            return ['action' => 'created', 'id' => $id, 'label' => $v['name']];
        }
        $id = (int) $existing['id'];
        if (!in_array((string) $existing['role_slug'], self::IMPORT_ROLES, true)) {
            throw HttpException::validation(['email' => 'This email belongs to a ' . $existing['role_name'] . ' account, which cannot be changed by CSV import.']);
        }
        $changes = [];
        if ($v['name'] !== (string) $existing['name']) {
            $changes['name'] = $v['name'];
        }
        if ($role !== null && $role !== (string) $existing['role_slug']) {
            $changes['role'] = $role;
        }
        if ($status !== null && $status !== (string) $existing['status']) {
            $changes['status'] = $status;
        }
        if ($changes === []) {
            return ['action' => 'unchanged', 'id' => $id, 'label' => $v['name']];
        }
        $service->update($actor, $id, $changes);

        return ['action' => 'updated', 'id' => $id, 'label' => $v['name']];
    }

    // ---- value helpers --------------------------------------------------------

    /** @return list<string> */
    public static function split(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[;|,]/', $value) ?: []), static fn (string $p): bool => $p !== ''));
    }

    /** DD-MM-YYYY / DD/MM/YYYY become YYYY-MM-DD; anything else is passed on for the service to check. */
    public static function date(string $value): string
    {
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $value, $m) === 1) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return $value;
    }

    /** "2026-04", "2026-04-01", "04/2026" or "Apr-2026" become "2026-04". */
    public static function yearMonth(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})(-\d{1,2})?$/', $value, $m) === 1) {
            return sprintf('%04d-%02d', (int) $m[1], (int) $m[2]);
        }
        if (preg_match('/^(\d{1,2})[\/-](\d{4})$/', $value, $m) === 1) {
            return sprintf('%04d-%02d', (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/^([A-Za-z]+)[\s\/-]+(\d{4})$/', $value, $m) === 1 && ($month = self::month($m[1])) !== null) {
            return sprintf('%04d-%02d', (int) $m[2], $month);
        }

        return $value;
    }

    /** "2026-27" or "2026-2027" → "2026-27"; null when invalid. */
    public static function financialYear(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{4})$/', $value, $m) === 1 && (int) $m[2] === (int) $m[1] + 1) {
            $value = sprintf('%04d-%02d', (int) $m[1], ((int) $m[1] + 1) % 100);
        }

        return BonusCalcMath::financialYear($value);
    }

    /** 1-12, "04", "April" or "Apr" → 1-12; null when invalid. */
    public static function month(string $value): ?int
    {
        $value = trim($value);
        if (preg_match('/^0?([1-9]|1[0-2])$/', $value, $m) === 1) {
            return (int) $m[1];
        }
        $lower = mb_strtolower($value);
        foreach (BonusCalcMath::MONTHS as $number => $name) {
            $name = mb_strtolower($name);
            if ($lower === $name || (mb_strlen($lower) >= 3 && str_starts_with($name, $lower))) {
                return $number;
            }
        }

        return null;
    }

    public static function categoryKind(string $value): ?string
    {
        $value = DataTransferCsv::headerKey($value);

        return match ($value) {
            'type', 'product_type', 'types', 'product_types' => 'type',
            'group', 'product_group', 'groups', 'product_groups' => 'group',
            default => null,
        };
    }

    public static function roleSlug(string $value): ?string
    {
        $key = DataTransferCsv::headerKey($value);

        return in_array($key, ['super_admin', 'admin', 'sales_manager', 'sales_user', 'field_staff'], true) ? $key : null;
    }

    /** The current month as YYYY-MM for sample rows (honours the test clock). */
    private static function currentMonth(): string
    {
        return substr(MonthClock::currentMonth(), 0, 7);
    }

    /** A random password that meets the password policy; never stored in plain text, logged or returned. */
    private static function temporaryPassword(): string
    {
        return 'Yl-' . bin2hex(random_bytes(16)) . '-Aa9#';
    }
}
