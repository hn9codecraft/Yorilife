<?php

declare(strict_types=1);

/*
 * Development seed: wipes business data and loads a realistic FY 2026-27 data set
 * (April–November 2026, "today" = late November 2026).
 *
 *   php database/seeds/seed-fy2026-27.php --yes
 *
 * Wipes: products, rates, product types/groups/categories, states, headquarters,
 * sales employees and their links, stockists, Bonus Calc rows/lines, legacy
 * sales/master-sheet/manager tables, imports, change history, and the
 * business-module audit rows (the audit chain is resealed afterwards).
 * Keeps: users (plus dev users added below), roles, settings, sessions,
 * financial years, schema_migrations, auth audit rows.
 *
 * Refuses to run when APP_ENV is production. Deterministic (fixed random seed).
 */

use App\Database\Database;
use App\Services\AuditChain;
use App\Services\PasswordHasher;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2) . '/bootstrap.php';
restore_exception_handler();

if (!in_array('--yes', $argv, true)) {
    fwrite(STDERR, "This wipes all business data in the configured database. Re-run with --yes.\n");
    exit(1);
}
if (strtolower((string) (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? ''))) === 'production') {
    fwrite(STDERR, "Refusing to run with APP_ENV=production.\n");
    exit(1);
}

mt_srand(202627);
$pdo = Database::connection();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
echo "Database: {$dbName}\n";

$FY = '2026-27';
const DEV_PASSWORD = 'Yorilife@2026';

function rnd(float $min, float $max): float
{
    return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
}
function money(float $v): string
{
    return number_format(round($v + 1e-9, 2), 2, '.', '');
}
function ptr(float $mrp): float
{
    return round($mrp / 1.3125, 2);
}
function pts(float $mrp): float
{
    return round(ptr($mrp) * 0.9, 2);
}
function insert(PDO $pdo, string $table, array $row): int
{
    $cols = array_keys($row);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($row));

    return (int) $pdo->lastInsertId();
}

/* ------------------------------------------------------------------ 1. clean */
$wipe = [
    'bonus_calc_lines', 'bonus_calc_rows', 'sales_entries', 'master_sheet_changes', 'master_sheet_entries',
    'product_terms', 'product_rates', 'product_changes', 'products', 'product_types', 'product_groups', 'catalogue_terms',
    'product_category_item_values', 'product_category_items', 'product_category_values', 'product_category_columns', 'product_category_tables',
    'stockists', 'sales_employee_headquarters', 'sales_employee_managers', 'sales_employee_states', 'sales_employees',
    'employees', 'manager_states', 'managers', 'headquarters', 'location_headquarters', 'locations',
    'import_errors', 'import_changes', 'import_audit_logs', 'import_rollbacks', 'imports', 'entity_changes',
];
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$wiped = [];
foreach ($wipe as $table) {
    $wiped[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    $pdo->exec("TRUNCATE TABLE `{$table}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$auditRemoved = $pdo->exec("DELETE FROM audit_logs WHERE module IN ('products','sales','sales_office','imports','catalogue','master_sheet','bonus_calc','employees')");
echo 'Wiped rows: ' . json_encode($wiped) . "\nAudit rows removed (business modules): {$auditRemoved}\n";

$pdo->beginTransaction();

/* ------------------------------------------------------------------ 2. users */
$roleIds = [];
foreach ($pdo->query('SELECT id, slug FROM roles') as $r) {
    $roleIds[$r['slug']] = (int) $r['id'];
}
$devUsers = [
    ['Devang Parikh (Dev Super Admin)', 'superadmin.dev@yorilife.test', 'super_admin', 'active'],
    ['Nisha Bhatt (Dev Admin)', 'admin.dev@yorilife.test', 'admin', 'active'],
    ['Hitesh Shah (Dev Sales Manager)', 'manager.dev@yorilife.test', 'sales_manager', 'active'],
    ['Harsh Desai (Dev Sales User)', 'salesuser.dev@yorilife.test', 'sales_user', 'active'],
    ['Former Staff (Dev Disabled)', 'disabled.dev@yorilife.test', 'sales_user', 'disabled'],
];
$hash = PasswordHasher::hash(DEV_PASSWORD);
$usersAdded = 0;
foreach ($devUsers as [$name, $email, $role, $status]) {
    $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $exists->execute([$email]);
    if ($exists->fetchColumn() === false && isset($roleIds[$role])) {
        insert($pdo, 'users', ['name' => $name, 'email' => $email, 'password_hash' => $hash, 'role_id' => $roleIds[$role], 'status' => $status, 'created_at' => '2026-03-25 10:00:00']);
        $usersAdded++;
    }
}
$actorId = (int) ($pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'super_admin' ORDER BY u.id LIMIT 1")->fetchColumn() ?: 0) ?: null;

/* ------------------------------------------------------------------ 3. product masters */
$types = [];
foreach (['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Drops', 'Ointment', 'Powder', 'Spray'] as $t) {
    $types[$t] = insert($pdo, 'product_types', ['name' => $t, 'created_at' => '2026-03-20 11:00:00']);
}
$groups = [];
foreach (['Focus Product', 'Best Selling', 'New Launch', 'Regular', 'Chronic Care'] as $g) {
    $groups[$g] = insert($pdo, 'product_groups', ['name' => $g, 'created_at' => '2026-03-20 11:05:00']);
}

/*
 * code, name, type, group, pack, MRP, scheme, net rate, introduced (Y-m), base monthly units per stockist,
 * season profile, deleted_at, rate changes [[Y-m, mrp|null, scheme|null, net|null, reason], ...]
 */
$catalogue = [
    ['YL-001', 'YORICAL-D3 TABLET', 'Tablet', 'Best Selling', '1x15', 165.00, '10+2', 20.00, '2026-04', 240, 'chronic', null,
        [['2026-12', null, '10+3', null, 'Winter scheme upgrade approved by marketing (10+3 from December).']]],
    ['YL-002', 'YORIPAN-40 TABLET', 'Tablet', 'Best Selling', '1x15', 155.00, '10+2', 18.00, '2026-04', 260, 'chronic', null,
        [['2026-07', 162.00, null, 19.00, 'Annual price increase as per WPI-linked revision.']]],
    ['YL-003', 'YORIPAN-DSR CAPSULE', 'Capsule', 'Focus Product', '1x10', 189.00, '10+2', 22.00, '2026-04', 180, 'chronic', null, []],
    ['YL-004', 'AZIYOR-500 TABLET', 'Tablet', 'Regular', '1x3', 119.50, '10+1', 14.00, '2026-04', 150, 'cold', null,
        [['2026-07', 124.00, null, 14.50, 'NPPA ceiling price notified for azithromycin 500 mg.'],
         ['2026-10', null, '10+2', 15.00, 'Festive season scheme and bonus revision (Oct–Nov).']]],
    ['YL-005', 'CEFOYOR-200 TABLET', 'Tablet', 'Focus Product', '1x10', 218.00, '10+2', 26.00, '2026-04', 110, 'antibiotic', null,
        [['2026-06', 225.00, null, 27.00, 'Input cost increase (cefixime API).'],
         ['2026-09', null, '10+3', 28.00, 'Monsoon push: richer scheme for September onwards.'],
         ['2026-11', 232.00, '10+2', 28.50, 'Scheme back to 10+2 with revised MRP from November.']]],
    ['YL-006', 'MONTIYOR-LC TABLET', 'Tablet', 'Best Selling', '1x10', 175.00, '10+2', 21.00, '2026-04', 140, 'cold', null,
        [['2026-08', 182.00, null, 22.00, 'Price revision from August.'],
         ['2026-08', 180.00, null, 22.00, 'Correction: August MRP is 180, not 182 (entry error on 1 Aug).']]],
    ['YL-007', 'YORIZYME SYRUP', 'Syrup', 'Regular', '200 ML', 142.00, '10+2', 16.00, '2026-04', 120, 'flat', null,
        [['2026-10', null, '10+3', null, 'Scheme only: 10+3 from October, prices unchanged.']]],
    ['YL-008', 'COFYOR-DX SYRUP', 'Syrup', 'Focus Product', '100 ML', 118.00, '12+3', 14.00, '2026-04', 160, 'cold', null, []],
    ['YL-009', 'YORIFER-XT TABLET', 'Tablet', 'Regular', '1x10', 210.00, '10+2', 25.00, '2026-04', 130, 'flat', null, []],
    ['YL-010', 'NEUROYOR-PLUS CAPSULE', 'Capsule', 'Chronic Care', '1x10', 265.00, '10+2', 32.00, '2026-04', 90, 'chronic', null, []],
    ['YL-011', 'PARAYOR-650 TABLET', 'Tablet', 'Best Selling', '1x15', 32.50, '20+5', 4.00, '2026-04', 900, 'cold', null,
        [['2026-09', 30.90, null, 3.80, 'DPCO price reduction notified for paracetamol 650 mg.']]],
    ['YL-012', 'YORIVIT DROPS', 'Drops', 'Regular', '15 ML', 95.00, '10+2', 11.00, '2026-04', 70, 'flat', null, []],
    ['YL-013', 'OFLOYOR-OZ SUSPENSION', 'Suspension', 'Regular', '30 ML', 68.00, '20+5', 8.00, '2026-04', 85, 'antibiotic', null, []],
    ['YL-014', 'DOLOYOR-SP TABLET', 'Tablet', 'Best Selling', '1x10', 98.00, '20+4', 12.00, '2026-04', 200, 'flat', null, []],
    ['YL-015', 'LIVOYOR-300 TABLET', 'Tablet', 'Chronic Care', '1x10', 640.00, '10+1', 90.00, '2026-04', 35, 'chronic', null,
        [['2027-01', 668.00, null, 94.00, 'Approved annual increase effective January 2027.']]],
    ['YL-016', 'GLIMIYOR-M2 TABLET', 'Tablet', 'Chronic Care', '1x15', 142.00, '10+2', 17.00, '2026-04', 150, 'chronic', null, []],
    ['YL-017', 'TELMIYOR-40 TABLET', 'Tablet', 'Chronic Care', '1x15', 125.00, '10+2', 15.00, '2026-04', 170, 'chronic', null,
        [['2026-12', 131.00, null, 15.50, 'Upcoming revision from December (approved 20 Nov).']]],
    ['YL-018', 'ROSUYOR-10 TABLET', 'Tablet', 'Chronic Care', '1x10', 189.00, '10+2', 23.00, '2026-04', 110, 'chronic', null, []],
    ['YL-019', 'YORIDERM CREAM', 'Ointment', 'Regular', '30 GM', 145.00, '10+2', 17.00, '2026-04', 60, 'flat', null, []],
    ['YL-020', 'CALCIYOR SUSPENSION', 'Suspension', 'Regular', '200 ML', 185.00, '10+2', 22.00, '2026-04', 75, 'flat', null, []],
    ['YL-021', 'YORIGESIC GEL', 'Ointment', 'Regular', '30 GM', 110.00, '10+2', 13.00, '2026-04', 80, 'flat', '2026-09-03 12:10:00', []],
    ['YL-022', 'ZINCOYOR SYRUP', 'Syrup', 'Regular', '100 ML', 88.00, '10+2', 10.00, '2026-04', 50, 'flat', '2026-06-04 16:40:00', []],
    ['YL-023', 'PREGAYOR-M 75 CAPSULE', 'Capsule', 'New Launch', '1x10', 248.00, '10+2', 30.00, '2026-08', 70, 'launch', null, []],
    ['YL-024', 'VILDAYOR-M TABLET', 'Tablet', 'New Launch', '1x15', 299.00, '10+2', 36.00, '2026-08', 90, 'launch', null,
        [['2026-10', null, '10+3', null, 'Launch scheme extended (10+3) from October.']]],
    ['YL-025', 'YORI-PROTEIN POWDER (CHOCOLATE)', 'Powder', 'New Launch', '200 GM', 499.00, '6+1', 60.00, '2026-10', 25, 'launch', null, []],
    ['YL-026', 'DAPAYOR-10 TABLET', 'Tablet', 'New Launch', '1x10', 210.00, '10+2', 26.00, '2026-11', 60, 'launch', null,
        [['2026-12', 205.00, null, 25.00, 'Post-launch price correction from December.']]],
    ['YL-027', "YORILIFE KID'S MULTIVITAMIN & OMEGA-3 SYRUP (ORANGE FLAVOUR, SUGAR-FREE) 200 ML", 'Syrup', 'New Launch', '200 ML', 225.00, '10+2', 27.00, '2026-11', 40, 'launch', null, []],
    ['YL-028', 'SITAYOR-50 TABLET', 'Tablet', 'New Launch', '1x15', 270.00, '10+2', 33.00, '2026-12', 80, 'launch', null, []],
    ['YL-029', 'YORIFLU NASAL SPRAY', 'Spray', 'New Launch', '10 ML', 165.00, '10+2', 20.00, '2027-01', 50, 'launch', null, []],
];

$products = [];   // code => meta (+ id, rates)
$rateRows = 0;
$currentMonth = '2026-11-01';
foreach ($catalogue as [$code, $name, $type, $group, $pack, $mrp, $scheme, $net, $intro, $base, $season, $deletedAt, $changes]) {
    $introDate = $intro . '-01';
    $rates = [[$introDate, $mrp, $scheme, $net, $intro === '2026-04' ? 'Opening rate (product rates when rate history started)' : 'Opening rate at launch', 1]];
    $last = ['mrp' => $mrp, 'scheme' => $scheme, 'net' => $net];
    foreach ($changes as [$month, $cMrp, $cScheme, $cNet, $reason]) {
        $row = ['mrp' => $cMrp ?? $last['mrp'], 'scheme' => $cScheme ?? $last['scheme'], 'net' => $cNet ?? $last['net']];
        $rates[] = [$month . '-01', $row['mrp'], $row['scheme'], $row['net'], $reason, 0];
        $last = $row;
    }
    // Columns on products = rate in force this month (or the opening one for later launches).
    $inForce = $rates[0];
    foreach ($rates as $r) {
        if ($r[0] <= $currentMonth) {
            $inForce = $r;
        }
    }
    [$buy, $free] = array_map('intval', explode('+', $inForce[2]));
    $createdAt = $intro === '2026-04' ? '2026-03-28 11:30:00' : date('Y-m-d 11:30:00', strtotime($introDate . ' -12 days'));
    if ($introDate > '2026-11-01') {
        $createdAt = '2026-11-' . ($intro === '2026-12' ? '20' : '26') . ' 15:00:00';
    }
    $id = insert($pdo, 'products', [
        'name' => $name, 'code' => $code, 'product_type_id' => $types[$type], 'product_group_id' => $groups[$group],
        'packaging_unit' => $pack, 'mrp' => money($inForce[1]), 'ptr' => money(ptr($inForce[1])), 'pts' => money(pts($inForce[1])),
        'net_rate' => money($inForce[3]), 'scheme' => $inForce[2], 'scheme_buy_qty' => $buy, 'scheme_free_qty' => $free,
        'introduced_from' => $introDate, 'deleted_at' => $deletedAt, 'created_at' => $createdAt, 'updated_at' => $deletedAt ?? $createdAt,
    ]);
    insert($pdo, 'product_changes', ['product_id' => $id, 'product_name' => $name, 'action' => 'created',
        'changes' => json_encode(['Name' => [null, $name], 'Code' => [null, $code], 'Introduced in' => [null, date('M Y', strtotime($introDate))]]),
        'changed_by' => $actorId, 'changed_at' => $createdAt]);
    if ($deletedAt !== null) {
        insert($pdo, 'product_changes', ['product_id' => $id, 'product_name' => $name, 'action' => 'deleted',
            'changes' => json_encode(['Reason' => [null, 'Discontinued by marketing']]), 'changed_by' => $actorId, 'changed_at' => $deletedAt]);
    }
    $stored = [];
    foreach ($rates as $i => [$eff, $rMrp, $rScheme, $rNet, $reason, $opening]) {
        [$b, $f] = array_map('intval', explode('+', $rScheme));
        $created = $opening ? $createdAt : date('Y-m-d 10:15:00', strtotime($eff . ' -' . (6 + $i) . ' days'));
        insert($pdo, 'product_rates', [
            'product_id' => $id, 'effective_from' => $eff, 'mrp' => money($rMrp), 'ptr' => money(ptr($rMrp)), 'pts' => money(pts($rMrp)),
            'scheme' => $rScheme, 'scheme_buy_qty' => $b, 'scheme_free_qty' => $f, 'net_rate' => money($rNet),
            'reason' => $reason, 'is_opening' => $opening, 'changed_by' => $actorId, 'created_at' => $created,
        ]);
        $stored[] = ['from' => $eff, 'mrp' => $rMrp, 'scheme' => $rScheme, 'net' => $rNet];
        $rateRows++;
    }
    $products[$code] = ['id' => $id, 'name' => $name, 'pack' => $pack, 'intro' => $introDate, 'base' => $base, 'season' => $season,
        'deleted' => $deletedAt, 'rates' => $stored];
}

function rateFor(array $product, string $monthStart): ?array
{
    $found = null;
    foreach ($product['rates'] as $r) {
        if ($r['from'] <= $monthStart) {
            $found = $r; // later rows of the same month replace earlier ones
        }
    }

    return $found;
}

/* ------------------------------------------------------------------ 4. states and headquarters */
$states = [];
foreach ([['Gujarat', 'GJ'], ['Maharashtra', 'MH'], ['Rajasthan', 'RJ'], ['Madhya Pradesh', 'MP'], ['Goa', 'GA']] as [$n, $c]) {
    $states[$c] = insert($pdo, 'locations', ['name' => $n, 'code' => $c, 'created_at' => '2026-03-20 10:00:00']);
}
$hqDefs = [
    // code, state, name, address, pincode, phone
    ['AHD', 'GJ', 'Ahmedabad', '402, Shivalik Plaza, Opp. AMA, IIM Road, Ambawadi', '380015', '07926301140'],
    ['GNR', 'GJ', 'Gandhinagar', 'Plot 214, Sector 11, Near Pathikashram', '382011', '07923220456'],
    ['BRC', 'GJ', 'Vadodara', '7th Floor, Nilamber Triumph, Gotri-Vasna Road', '390021', '02652355871'],
    ['STV', 'GJ', 'Surat', '512, Rajhans Montessa, Dumas Road, Magdalla', '395007', '02612240973'],
    ['RJT', 'GJ', 'Rajkot', '3rd Floor, Iscon Heights, 150 Ft Ring Road', '360005', '02812581244'],
    ['BHV', 'GJ', 'Bhavnagar', '14, Madhav Darshan, Waghawadi Road', '364002', '02782563310'],
    ['MSH', 'GJ', 'Mehsana', 'B-21, Radhe Complex, Modhera Road', '384002', '02762251870'],
    ['BOM', 'MH', 'Mumbai', 'Unit 908, Lodha Supremus, Saki Vihar Road, Andheri (E)', '400072', '02228475510'],
    ['PNQ', 'MH', 'Pune', 'Office 6, Pride Purple Square, Kalewadi Phata, Wakad', '411057', '02027293366'],
    ['NSK', 'MH', 'Nashik', '2nd Floor, Thakkar Bazaar, Old Agra Road', '422002', '02532578411'],
    ['JAI', 'RJ', 'Jaipur', 'G-12, Ganpati Plaza, MI Road', '302001', '01412378890'],
    ['UDR', 'RJ', 'Udaipur', '22, Saheli Marg, Near Fatehpura Circle', '313004', '02942421165'],
    ['IDR', 'MP', 'Indore', '305, Shekhar Central, AB Road, Palasia', '452001', '07314049912'],
    ['BHO', 'MP', 'Bhopal', 'Plot 41, Zone-II, MP Nagar', '462011', '07554298730'],
    ['GOI', 'GA', 'Panaji', 'Shop 5, Navelcar Trade Centre, 18th June Road', '403001', null],
];
$hq = [];
$position = [];
foreach ($hqDefs as [$code, $st, $name, $addr, $pin, $phone]) {
    $position[$st] = ($position[$st] ?? 0) + 1;
    $hq[$code] = insert($pdo, 'location_headquarters', [
        'location_id' => $states[$st], 'name' => $name, 'code' => $code, 'address' => $addr, 'pincode' => $pin, 'phone' => $phone,
        'email' => $phone === null ? null : strtolower($name) . '.hq@yorilife.test', 'position' => $position[$st], 'created_at' => '2026-03-20 10:30:00',
    ]);
}

/* ------------------------------------------------------------------ 5. sales employees (uneven hierarchy) */
// key, first, last, code, designation, state codes, hq codes, managers [designation => key], phone, deleted_at
$people = [
    ['gm', 'Rameshbhai', 'Patel', 'YL-GM-001', 'GM', ['GJ', 'MH', 'RJ', 'MP', 'GA'], ['AHD'], [], '9824011001', null],
    ['zsm_gj', 'Hitesh', 'Shah', 'YL-ZSM-011', 'ZSM', ['GJ'], ['AHD'], ['GM' => 'gm'], '9824011011', null],
    ['zsm_mh', 'Sandeep', 'Kulkarni', 'YL-ZSM-012', 'ZSM', ['MH', 'GA'], ['BOM'], ['GM' => 'gm'], '9822011012', null],
    ['dsm_rm', 'Mahendra Singh', 'Rathore', 'YL-DSM-021', 'DSM', ['RJ', 'MP'], ['JAI'], ['GM' => 'gm'], '9414011021', null],
    ['rbm_ahd', 'Ketan', 'Desai', 'YL-RBM-031', 'RBM', ['GJ'], ['AHD', 'GNR', 'MSH'], ['GM' => 'gm', 'ZSM' => 'zsm_gj'], '9825011031', null],
    ['rbm_stv', 'Nirav', 'Joshi', 'YL-RBM-032', 'RBM', ['GJ'], ['STV', 'BRC'], ['GM' => 'gm', 'ZSM' => 'zsm_gj'], '9825011032', null],
    ['rbm_sau', 'Bharat', 'Solanki', 'YL-RBM-033', 'RBM', ['GJ'], ['RJT', 'BHV'], ['GM' => 'gm', 'ZSM' => 'zsm_gj'], '9825011033', null],
    ['rbm_pnq', 'Amol', 'Patil', 'YL-RBM-034', 'RBM', ['MH'], ['PNQ', 'NSK'], ['GM' => 'gm', 'ZSM' => 'zsm_mh'], '9822011034', null],
    ['dbm_jai', 'Vikram Singh', 'Shekhawat', 'YL-DBM-041', 'DBM', ['RJ'], ['JAI', 'UDR'], ['GM' => 'gm', 'DSM' => 'dsm_rm'], '9414011041', null],
    ['abm_ahd', 'Jignesh', 'Trivedi', 'YL-ABM-051', 'ABM', ['GJ'], ['AHD'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_ahd'], '9898011051', null],
    ['abm_stv', 'Pratik', 'Mehta', 'YL-ABM-052', 'ABM', ['GJ'], ['STV'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_stv'], '9898011052', null],
    ['abm_rjt', 'Dhaval', 'Parmar', 'YL-ABM-053', 'ABM', ['GJ'], ['RJT'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_sau'], '9898011053', null],
    ['abm_pnq', 'Rohit', 'Jadhav', 'YL-ABM-054', 'ABM', ['MH'], ['PNQ'], ['GM' => 'gm', 'ZSM' => 'zsm_mh', 'RBM' => 'rbm_pnq'], '9822011054', null],
    ['abm_idr', 'Aakash', 'Jain', 'YL-ABM-055', 'ABM', ['MP'], ['IDR', 'BHO'], ['GM' => 'gm', 'DSM' => 'dsm_rm'], '9425011055', null],
    ['bo_harsh', 'Harsh', 'Desai', 'YL-BO-101', 'BO', ['GJ'], ['AHD'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_ahd', 'ABM' => 'abm_ahd'], '9737011101', null],
    ['bo_krunal', 'Krunal', 'Prajapati', 'YL-BO-102', 'BO', ['GJ'], ['AHD'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_ahd', 'ABM' => 'abm_ahd'], '9737011102', null],
    ['bo_chirag', 'Chirag', 'Chauhan', 'YL-BO-103', 'BO', ['GJ'], ['GNR'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_ahd'], '9737011103', null],
    ['bo_mayur', 'Mayur', 'Thakkar', 'YL-BO-104', 'BO', ['GJ'], ['MSH'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_ahd'], '9737011104', null],
    ['bo_yash', 'Yash', 'Vasava', 'YL-BO-105', 'BO', ['GJ'], ['BRC'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_stv'], '9737011105', null],
    ['bo_manoj', 'Manoj', 'Rana', 'YL-BO-106', 'BO', ['GJ'], ['BRC'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_stv'], '9737011106', '2026-08-31 18:00:00'],
    ['bo_parth', 'Parth', 'Modi', 'YL-BO-107', 'BO', ['GJ'], ['STV'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_stv', 'ABM' => 'abm_stv'], '9737011107', null],
    ['bo_nikunj', 'Nikunj', 'Kansagara', 'YL-BO-108', 'BO', ['GJ'], ['RJT'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_sau', 'ABM' => 'abm_rjt'], '9737011108', null],
    ['bo_ravi', 'Ravi', 'Gohil', 'YL-BO-109', 'BO', ['GJ'], ['BHV'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_sau'], '9737011109', null],
    ['bo_kalpesh', 'Kalpesh', null, null, 'BO', ['GJ'], ['MSH'], ['GM' => 'gm', 'ZSM' => 'zsm_gj'], null, null],
    ['bo_siddhesh', 'Siddhesh', 'Pawar', 'YL-BO-111', 'BO', ['MH'], ['BOM'], ['GM' => 'gm', 'ZSM' => 'zsm_mh'], '9819011111', null],
    ['bo_anthony', 'Anthony', "D'Souza", 'YL-BO-112', 'BO', ['MH'], ['BOM'], ['GM' => 'gm', 'ZSM' => 'zsm_mh'], '9819011112', null],
    ['bo_venkat', 'Venkatasubramanian Ramachandran', 'Iyengar-Krishnamurthy', 'YL-BO-113', 'BO', ['MH'], ['BOM'], ['GM' => 'gm', 'ZSM' => 'zsm_mh'], '9819011113', null],
    ['bo_omkar', 'Omkar', 'Shinde', 'YL-BO-114', 'BO', ['MH'], ['PNQ'], ['GM' => 'gm', 'ZSM' => 'zsm_mh', 'RBM' => 'rbm_pnq', 'ABM' => 'abm_pnq'], '9822011114', null],
    ['bo_tushar', 'Tushar', 'Bhamre', 'YL-BO-115', 'BO', ['MH'], ['NSK'], ['GM' => 'gm', 'ZSM' => 'zsm_mh', 'RBM' => 'rbm_pnq'], '9822011115', null],
    ['bo_lokesh', 'Lokesh', 'Sharma', 'YL-BO-116', 'BO', ['RJ'], ['JAI'], ['GM' => 'gm', 'DSM' => 'dsm_rm', 'DBM' => 'dbm_jai'], '9414011116', null],
    ['bo_ankit', 'Ankit', 'Choudhary', 'YL-BO-117', 'BO', ['RJ'], ['UDR'], ['GM' => 'gm', 'DSM' => 'dsm_rm', 'DBM' => 'dbm_jai'], '9414011117', null],
    ['bo_shubham', 'Shubham', 'Verma', 'YL-BO-118', 'BO', ['MP'], ['IDR'], ['GM' => 'gm', 'DSM' => 'dsm_rm', 'ABM' => 'abm_idr'], '9425011118', null],
    ['bo_arpit', 'Arpit', 'Dubey', 'YL-BO-119', 'BO', ['MP'], ['BHO'], ['GM' => 'gm', 'DSM' => 'dsm_rm', 'ABM' => 'abm_idr'], '9425011119', null],
    ['bo_former', 'Sunil', 'Makwana', 'YL-BO-120', 'BO', ['GJ'], ['RJT'], ['GM' => 'gm', 'ZSM' => 'zsm_gj', 'RBM' => 'rbm_sau'], '9737011120', '2026-05-15 17:30:00'],
];
$emp = [];
foreach ($people as [$key, $first, $last, $code, $designation, $stateCodes, $hqCodes, $managers, $phone, $deletedAt]) {
    $full = trim($first . ' ' . (string) $last);
    $email = $phone === null ? null : strtolower(preg_replace('/[^a-z]+/i', '.', explode(' ', $first)[0] . ' ' . preg_replace("/[^a-z]/i", '', (string) $last))) . '@yorilife.test';
    $emp[$key] = insert($pdo, 'sales_employees', [
        'name' => $full, 'first_name' => $first, 'last_name' => $last, 'employee_code' => $code, 'phone' => $phone, 'email' => $email,
        'designation' => $designation, 'location_id' => $states[$stateCodes[0]], 'location_headquarters_id' => $hq[$hqCodes[0]],
        'created_at' => '2026-03-26 12:00:00', 'updated_at' => $deletedAt ?? '2026-03-26 12:00:00', 'deleted_at' => $deletedAt,
    ]);
    foreach ($stateCodes as $s) {
        insert($pdo, 'sales_employee_states', ['employee_id' => $emp[$key], 'location_id' => $states[$s]]);
    }
    foreach ($hqCodes as $h) {
        insert($pdo, 'sales_employee_headquarters', ['employee_id' => $emp[$key], 'location_headquarters_id' => $hq[$h]]);
    }
    foreach ($managers as $d => $mKey) {
        insert($pdo, 'sales_employee_managers', ['employee_id' => $emp[$key], 'manager_designation' => $d, 'manager_employee_id' => $emp[$mKey]]);
    }
}

/* ------------------------------------------------------------------ 6. stockists */
// name, code, hq, employee key|null, scale, coverage(0-1), profile, licence state
$stockistDefs = [
    ['Shree Ambica Pharma Distributors Pvt. Ltd. (C&F)', 'STK-AHD-001', 'AHD', 'bo_harsh', 60.0, 1.0, 'mega', 'ok'],
    ['Navkar Medical Agency', 'STK-AHD-002', 'AHD', 'bo_harsh', 1.4, 0.9, 'full', 'd30'],
    ["Shri Sai Krupa Medical & General Stores (Wholesale) – Maninagar / C.G. Road Branch", 'STK-AHD-003', 'AHD', 'bo_harsh', 0.9, 0.85, 'full', 'ok'],
    ['Jalaram Medicose', 'STK-AHD-004', 'AHD', 'bo_krunal', 1.1, 0.8, 'full', 'd60'],
    ['Umiya Pharma', 'STK-AHD-005', 'AHD', 'bo_krunal', 0.8, 0.4, 'partial', 'ok'],
    ['Om Sai Medical Stores', 'STK-AHD-006', 'AHD', 'abm_ahd', 0.6, 0.6, 'zero', 'expired'],
    ['Sardar Medical Distributors', 'STK-GNR-001', 'GNR', 'bo_chirag', 1.0, 0.85, 'full', 'ok'],
    ['Khodiyar Pharma', 'STK-GNR-002', 'GNR', 'bo_chirag', 0.5, 0.35, 'partial', 'd90'],
    ['Mahavir Medical Agency', 'STK-MSH-001', 'MSH', 'bo_mayur', 0.9, 0.75, 'full', 'ok'],
    ['Bahuchar Medicals', 'STK-MSH-002', 'MSH', 'bo_kalpesh', 0.05, 0.3, 'small', 'none'],
    ['Vadodara Pharma House', 'STK-BRC-001', 'BRC', 'bo_yash', 1.2, 0.9, 'full', 'ok'],
    ['Sayaji Medical Agencies', 'STK-BRC-002', 'BRC', 'bo_yash', 0.9, 0.8, 'reassigned', 'ok'],
    ['Krishna Pharma Distributors', 'STK-STV-001', 'STV', 'bo_parth', 1.5, 0.95, 'full', 'd30'],
    ['Diamond City Medicose', 'STK-STV-002', 'STV', 'bo_parth', 0.8, 0.7, 'full', 'ok'],
    ['Tapi Health Care', 'STK-STV-003', 'STV', 'abm_stv', 0.7, 0.5, 'partial', 'ok'],
    ['Saurashtra Medical Agency', 'STK-RJT-001', 'RJT', 'bo_nikunj', 1.3, 0.9, 'full', 'ok'],
    ['Rangila Pharma', 'STK-RJT-002', 'RJT', 'bo_nikunj', 0.6, 0.6, 'full', 'd60'],
    ['Bhavnagar Drug House', 'STK-BHV-001', 'BHV', 'bo_ravi', 0.9, 0.8, 'full', 'ok'],
    ['Ghogha Medical Stores', 'STK-BHV-002', 'BHV', 'bo_ravi', 0.03, 0.25, 'small', 'expired'],
    ['Andheri Pharma Distributors LLP', 'STK-BOM-001', 'BOM', 'bo_siddhesh', 2.2, 0.95, 'full', 'ok'],
    ["D'Mello & Sons Chemists", 'STK-BOM-002', 'BOM', 'bo_anthony', 0.9, 0.7, 'full', 'ok'],
    ['Kandivali Medical Corporation', 'STK-BOM-003', 'BOM', 'bo_venkat', 1.1, 0.8, 'full', 'd90'],
    ['Wakad Medico Agencies', 'STK-PNQ-001', 'PNQ', 'bo_omkar', 1.2, 0.85, 'full', 'ok'],
    ['Shivneri Pharma', 'STK-PNQ-002', 'PNQ', 'abm_pnq', 0.7, 0.45, 'partial', 'ok'],
    ['Godavari Medical Agency', 'STK-NSK-001', 'NSK', 'bo_tushar', 0.9, 0.75, 'full', 'ok'],
    ['Marudhar Healthcare', 'STK-JAI-001', 'JAI', 'bo_lokesh', 1.1, 0.85, 'full', 'ok'],
    ['Pink City Pharma', 'STK-JAI-002', 'JAI', 'bo_lokesh', 0.6, 0.5, 'partial', 'd30'],
    ['Mewar Medical Agency', 'STK-UDR-001', 'UDR', 'bo_ankit', 0.8, 0.7, 'empty', 'ok'],
    ['Malwa Pharma Distributors', 'STK-IDR-001', 'IDR', 'bo_shubham', 1.2, 0.85, 'full', 'ok'],
    ['Upper Lake Medicose', 'STK-BHO-001', 'BHO', 'bo_arpit', 0.8, 0.7, 'full', 'ok'],
    ['Lake City Medicals', 'STK-UDR-002', 'UDR', null, 0, 0, 'unassigned', 'ok'],
    ['Panjim Pharma Agency', 'STK-GOI-001', 'GOI', null, 0, 0, 'unassigned', 'd60'],
    ['Kathiyawad Medical (New)', 'STK-RJT-003', 'RJT', 'abm_rjt', 0.7, 0.6, 'newnov', 'ok'],
];
$licenceDate = [
    'ok' => ['2028-06-30', '2029-03-31'], 'd30' => ['2026-12-20', '2028-03-31'], 'd60' => ['2027-01-18', '2028-09-30'],
    'd90' => ['2027-02-15', '2027-12-31'], 'expired' => ['2026-10-31', '2026-11-10'],
];
$stockists = [];
$n = 0;
foreach ($stockistDefs as [$name, $code, $hqCode, $empKey, $scale, $coverage, $profile, $lic]) {
    $n++;
    $state = array_values(array_filter($hqDefs, static fn ($h) => $h[0] === $hqCode))[0];
    $dl = $licenceDate[$lic] ?? null;
    $stateCode = $state[1];
    $id = insert($pdo, 'stockists', [
        'name' => $name, 'code' => $code,
        'address' => 'Shop ' . (3 + $n) . ', ' . ['Relief Road', 'Station Road', 'Market Yard', 'Main Bazaar', 'Civil Hospital Road', 'Gandhi Chowk'][$n % 6] . ', ' . $state[2],
        'pincode' => $state[4], 'phone' => $lic === 'none' ? null : sprintf('98%08d', 25000000 + $n * 137),
        'email' => $lic === 'none' ? null : 'orders' . $n . '@' . strtolower(preg_replace('/[^a-z]/i', '', explode(' ', $name)[0])) . '.example.in',
        'drug_licence_20b_no' => $dl ? "{$stateCode}-{$hqCode}-20B-" . (110000 + $n * 7) : null, 'drug_licence_20b_valid_upto' => $dl[0] ?? null,
        'drug_licence_21b_no' => $dl ? "{$stateCode}-{$hqCode}-21B-" . (110000 + $n * 7) : null, 'drug_licence_21b_valid_upto' => $dl[1] ?? null,
        'fssai_licence_no' => in_array($profile, ['mega', 'full'], true) ? (string) (10726000000000 + $n * 911) : null,
        'fssai_licence_valid_upto' => in_array($profile, ['mega', 'full'], true) ? '2027-' . sprintf('%02d', 1 + $n % 12) . '-28' : null,
        'location_headquarters_id' => $hq[$hqCode], 'assigned_employee_id' => $empKey === null ? null : $emp[$empKey],
        'created_at' => $profile === 'newnov' ? '2026-11-06 12:00:00' : '2026-03-27 12:00:00',
    ]);
    $stockists[$code] = ['id' => $id, 'emp' => $empKey, 'scale' => $scale, 'coverage' => $coverage, 'profile' => $profile];
}

/* ------------------------------------------------------------------ 7. Bonus Calc rows and monthly lines */
function seasonFactor(string $season, int $month, int $monthsSinceLaunch): float
{
    $cold = [4 => 0.8, 5 => 0.7, 6 => 0.9, 7 => 1.2, 8 => 1.3, 9 => 1.2, 10 => 1.1, 11 => 1.3];
    $anti = [4 => 0.9, 5 => 0.85, 6 => 1.0, 7 => 1.25, 8 => 1.3, 9 => 1.2, 10 => 1.0, 11 => 0.95];
    $order = [4 => 0, 5 => 1, 6 => 2, 7 => 3, 8 => 4, 9 => 5, 10 => 6, 11 => 7];

    return match ($season) {
        'cold' => $cold[$month],
        'antibiotic' => $anti[$month],
        'chronic' => 1 + 0.015 * $order[$month],
        'launch' => [0.35, 0.6, 0.8, 0.95, 1.0][min(4, $monthsSinceLaunch)],
        default => 1 + 0.01 * $order[$month],
    };
}

// Employees whose rows exist; deleted employee Manoj had a row until August (row now deleted).
$rowEmployees = [];
foreach ($stockists as $s) {
    if ($s['emp'] !== null) {
        $rowEmployees[$s['emp']] = true;
    }
}
$rowEmployees['bo_manoj'] = true;
$rowIds = [];
foreach (array_keys($rowEmployees) as $key) {
    $deleted = $key === 'bo_manoj' ? '2026-08-31 18:05:00' : null;
    $rowIds[$key] = insert($pdo, 'bonus_calc_rows', ['financial_year' => $FY, 'sales_employee_id' => $emp[$key],
        'created_at' => '2026-04-02 10:00:00', 'updated_at' => $deleted ?? '2026-04-02 10:00:00', 'deleted_at' => $deleted]);
}
// Sayaji Medical (STK-BRC-002) was Manoj's until July and is Yash's from August.
$novFilled = ['bo_harsh', 'bo_krunal', 'bo_chirag', 'bo_parth', 'bo_nikunj', 'bo_siddhesh', 'bo_omkar', 'bo_lokesh', 'abm_ahd'];

$lineSql = $pdo->prepare('INSERT INTO bonus_calc_lines (financial_year, sales_employee_id, month, stockist_id, product_id, product_name, packaging_unit,
    mrp, ptr, pts, scheme, net_rate, sec_qty, extra_qty, closing_stock, created_at, updated_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$lineCount = 0;
$monthLines = [];
$bonusTotal = 0.0;
$maxLine = 0.0;
$minLine = PHP_FLOAT_MAX;
foreach ($stockists as $sCode => $s) {
    if ($s['emp'] === null || in_array($s['profile'], ['empty', 'newnov', 'unassigned'], true)) {
        continue;   // assigned with no lines yet (empty / onboarded in November) or unassigned
    }
    // Which products this stockist carries (stable per stockist).
    $carried = [];
    foreach ($products as $code => $p) {
        if ($p['intro'] > '2026-11-01') {
            continue;
        }
        if ((crc32($sCode . $code) % 1000) / 1000 < $s['coverage'] || $s['profile'] === 'mega') {
            $carried[$code] = true;
        }
    }
    $stock = [];
    foreach ([4, 5, 6, 7, 8, 9, 10, 11] as $month) {
        $empKey = $s['emp'];
        if ($sCode === 'STK-BRC-002') {
            $empKey = $month <= 7 ? 'bo_manoj' : 'bo_yash';
        }
        if ($month === 11 && !in_array($empKey, $novFilled, true)) {
            continue;   // November still in progress: not every employee has saved yet
        }
        if ($month === 11 && crc32($sCode) % 4 === 0 && $s['profile'] !== 'mega') {
            continue;   // and not every stockist of those who did
        }
        $monthStart = sprintf('2026-%02d-01', $month);
        $savedAt = $month === 11 ? sprintf('2026-11-%02d 17:%02d:00', 18 + crc32($sCode) % 9, crc32($sCode) % 60)
            : date('Y-m-d 18:20:00', strtotime($monthStart . ' +1 month +' . (3 + crc32($sCode . $month) % 10) . ' days'));
        foreach ($carried as $code => $_) {
            $p = $products[$code];
            if ($p['intro'] > $monthStart) {
                continue;
            }
            if ($p['deleted'] !== null && substr($p['deleted'], 0, 7) <= substr($monthStart, 0, 7)) {
                continue;   // discontinued: history only before the month it was removed
            }
            $rate = rateFor($p, $monthStart);
            $since = (int) ((strtotime($monthStart) - strtotime($p['intro'])) / (30 * 86400));
            $demand = max(1, $p['base'] * $s['scale'] * seasonFactor($p['season'], $month, $since));
            $opening = $stock[$code] ?? ($p['intro'] === '2026-04-01' ? round($demand * rnd(0.6, 1.2)) : 0);
            $want = round($demand * rnd(0.85, 1.15));
            $target = round($demand * rnd(0.4, 0.9));
            $step = $demand > 500 ? 100 : 10;
            $purchase = max(0, ceil(($want + $target - $opening) / $step) * $step);
            if ($s['profile'] === 'small') {
                $want = max(0, round(rnd(1, 9)));
                $purchase = $opening >= $want ? 0 : max(0, $want + round(rnd(0, 6)) - $opening);
            }
            if ($s['profile'] === 'zero' && $month === 9) {
                $purchase = 0;
                $want = $opening;   // stock liquidated ahead of renovation
            }
            if ($s['profile'] === 'zero' && $month >= 10) {
                $opening = 0;
                $purchase = 0;
                $want = 0;
            }
            if ($s['profile'] === 'mega' && $month === 10 && $code === 'YL-015') {
                $purchase = max($purchase, 120000 - $opening + 2500);
                $want = 118500;    // crore-level line (hospital tender supply)
            }
            $sales = min($want, $opening + $purchase);
            $closing = $opening + $purchase - $sales;
            $stock[$code] = $closing;
            [$paid, $free] = array_map('intval', explode('+', $rate['scheme']));
            $sec = $s['profile'] === 'small' || $sales == 0 ? ($sales == 0 && $s['profile'] === 'zero' ? 0 : null)
                : round($sales * ($paid + $free) / $paid * rnd(0.9, 1.0));
            $extra = ($s['profile'] === 'zero' && $month >= 10) ? 0 : (mt_rand(1, 10) <= 6 ? null : round($sales * rnd(0.005, 0.03)));
            $bonus = round($sales * $rate['net'], 2);
            $lineSql->execute([$FY, $emp[$empKey], $month, $s['id'], $p['id'], $p['name'], $p['pack'],
                money($rate['mrp']), money(ptr($rate['mrp'])), money(pts($rate['mrp'])), $rate['scheme'], money($rate['net']),
                money($opening), money($purchase), money($sales), $sec === null ? null : money($sec), $extra === null ? null : money($extra),
                money($closing), money($bonus), $savedAt, $savedAt]);
            $lineCount++;
            $monthLines[$month] = ($monthLines[$month] ?? 0) + 1;
            $bonusTotal += $bonus;
            $maxLine = max($maxLine, $bonus);
            if ($bonus > 0) {
                $minLine = min($minLine, $bonus);
            }
        }
    }
}

/* ------------------------------------------------------------------ 8. finish: one audit row, reseal chain */
$pdo->commit();
$pdo->exec('UPDATE audit_logs SET prev_hash = NULL, row_hash = NULL');
AuditChain::sealUnsealed();
AuditChain::append($pdo, [
    'occurred_at' => gmdate('Y-m-d H:i:s'), 'actor_id' => null, 'actor_label' => 'seed-fy2026-27.php', 'module' => 'system', 'action' => 'seed',
    'result' => 'ok', 'target_type' => 'database', 'target_id' => null, 'target_label' => $dbName, 'ip_address' => null, 'user_agent' => 'cli',
    'request_id' => null, 'details' => json_encode(['financialYear' => $FY, 'lines' => $lineCount]),
]);
$verify = AuditChain::verify();

ksort($monthLines);
echo json_encode([
    'usersAdded' => $usersAdded, 'devPassword' => DEV_PASSWORD,
    'productTypes' => count($types), 'productGroups' => count($groups), 'products' => count($products), 'productRates' => $rateRows,
    'states' => count($states), 'headquarters' => count($hq), 'salesEmployees' => count($emp), 'stockists' => count($stockists),
    'bonusRows' => count($rowIds), 'bonusLines' => $lineCount, 'linesByMonth' => $monthLines,
    'bonusTotal' => money($bonusTotal), 'largestLine' => money($maxLine), 'smallestNonZeroLine' => money($minLine),
    'auditChain' => $verify,
], JSON_PRETTY_PRINT) . "\n";
