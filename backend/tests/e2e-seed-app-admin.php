<?php

declare(strict_types=1);

/**
 * Adds realistic App Administration demo data to the TEST database only.
 * Run after tests/e2e-seed.php. Not committed as a live seed.
 *
 *   php tests/e2e-seed-app-admin.php
 */

use App\Database\Database;
use App\Services\AppAccountService;
use App\Services\AppOtpService;
use App\Services\MonthClock;
use App\Services\UtcTime;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$testDb = getenv('TEST_DB_DATABASE') ?: 'yorilife_erp_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Refusing to seed: \"{$testDb}\" is not a _test database.\n");
    exit(1);
}
putenv("DB_DATABASE={$testDb}");

require dirname(__DIR__) . '/bootstrap.php';
restore_exception_handler();

try {
    $pdo = Database::connection();
    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (!str_ends_with($database, '_test')) {
        fwrite(STDERR, "Refusing to seed non-test database \"{$database}\".\n");
        exit(1);
    }

    $now = UtcTime::now();
    MonthClock::$fixedToday = '2026-12-08';

    // Idempotent on the test database: drop a previous YE-25 demo pass.
    $codes = ["ABM-YE25", "BO-YE25", "BO-YE25B", "BO-LEFT", "BO-NOMAIL"];
    $placeholders = implode(",", array_fill(0, count($codes), "?"));
    $idsStmt = $pdo->prepare("SELECT id FROM sales_employees WHERE employee_code IN ($placeholders)");
    $idsStmt->execute($codes);
    $employeeIds = array_map("intval", $idsStmt->fetchAll(\PDO::FETCH_COLUMN));
    if ($employeeIds !== []) {
        $in = implode(",", $employeeIds);
        $pdo->exec("DELETE FROM app_entry_events WHERE entry_id IN (SELECT id FROM app_month_entries WHERE sales_employee_id IN ($in))");
        $pdo->exec("DELETE FROM app_entry_comments WHERE entry_id IN (SELECT id FROM app_month_entries WHERE sales_employee_id IN ($in))");
        $pdo->exec("DELETE FROM app_month_entries WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM app_profile_change_requests WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM sales_employee_managers WHERE employee_id IN ($in) OR manager_employee_id IN ($in)");
        $pdo->exec("DELETE FROM stockists WHERE assigned_employee_id IN ($in)");
        $userIds = $pdo->query("SELECT id FROM users WHERE sales_employee_id IN ($in)")->fetchAll(\PDO::FETCH_COLUMN);
        if ($userIds) {
            $uin = implode(",", array_map("intval", $userIds));
            $pdo->exec("DELETE FROM app_one_time_secrets WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM app_password_reset_requests WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM api_tokens WHERE user_id IN ($uin)");
            $pdo->exec("UPDATE users SET sales_employee_id = NULL WHERE id IN ($uin)");
            $pdo->exec("DELETE FROM users WHERE id IN ($uin)");
        }
        $pdo->exec("DELETE FROM sales_employees WHERE id IN ($in)");
    }
    $pdo->exec("DELETE FROM app_password_reset_requests WHERE email = 'amit.shah@example.test'");
    $pdo->exec("DELETE FROM products WHERE code LIKE 'YE25-%'");

    $insertProduct = $pdo->prepare(
        "INSERT INTO products (name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, created_at, updated_at)
         VALUES (?, ?, '10x10', 120, 90, 80, '1+1', 80, '2026-04-01', ?, ?)"
    );
    $insertProduct->execute(['Yori Tablet', 'YE25-TAB', $now, $now]);
    $productA = (int) $pdo->lastInsertId();
    $insertProduct->execute(['Yori Syrup', 'YE25-SYR', $now, $now]);
    $productB = (int) $pdo->lastInsertId();

    $insertEmployee = $pdo->prepare(
        'INSERT INTO sales_employees (first_name, last_name, email, employee_code, designation, phone, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertEmployee->execute(['Kiran', 'Patel', 'kiran.patel@example.test', 'ABM-YE25', 'ABM', '9000000001', $now, $now]);
    $managerId = (int) $pdo->lastInsertId();
    $insertEmployee->execute(['Neha', 'Desai', 'neha.desai@example.test', 'BO-YE25', 'BO', '9000000002', $now, $now]);
    $employeeId = (int) $pdo->lastInsertId();
    $insertEmployee->execute(['Amit', 'Shah', 'amit.shah@example.test', 'BO-YE25B', 'BO', '9000000003', $now, $now]);
    $pendingLoginId = (int) $pdo->lastInsertId();
    $insertEmployee->execute(['Left', 'Rep', 'left.rep@example.test', 'BO-LEFT', 'BO', null, $now, $now]);
    $leftId = (int) $pdo->lastInsertId();
    $insertEmployee->execute(['No', 'Mail', null, 'BO-NOMAIL', 'BO', null, $now, $now]);
    $noEmailId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO sales_employee_managers (employee_id, manager_employee_id, manager_designation) VALUES (?, ?, ?)')
        ->execute([$employeeId, $managerId, 'ABM']);

    $accounts = new AppAccountService();
    $adminRow = $pdo->query("SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = 'e2e-owner@example.test'")->fetch(\PDO::FETCH_ASSOC);
    $actor = is_array($adminRow) ? $adminRow : ['id' => 1, 'role_slug' => 'super_admin', 'status' => 'active'];

    $accounts->provisionForEmployee($managerId, $actor);
    $accounts->provisionForEmployee($employeeId, $actor);
    $accounts->provisionForEmployee($pendingLoginId, $actor);
    $pendingUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId($pendingLoginId);
    try {
        $accounts->provisionForEmployee($leftId, $actor);
        $accounts->revokeForEmployee($leftId, $actor);
    } catch (\Throwable) {
        // A left / disabled login is optional for the directory screenshot.
    }

    $user = (new \App\Repositories\UserRepository())->findBySalesEmployeeId($employeeId);
    if ($user) {
        $pdo->prepare('UPDATE users SET must_change_password = 0, last_login_at = ? WHERE id = ?')->execute([$now, (int) $user['id']]);
        (new AppOtpService())->clear((int) $user['id']);
    }
    $leftUser = (new \App\Repositories\UserRepository())->findBySalesEmployeeId($leftId);
    if ($leftUser) {
        $pdo->prepare("UPDATE users SET status = 'disabled' WHERE id = ?")->execute([(int) $leftUser['id']]);
    }

    $insertStockist = $pdo->prepare('INSERT INTO stockists (name, code, assigned_employee_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
    $insertStockist->execute(['Jay Medico', 'YE25-STK1', $employeeId, $now, $now]);
    $stockistA = (int) $pdo->lastInsertId();
    $insertStockist->execute(['City Pharma', 'YE25-STK2', $employeeId, $now, $now]);
    $stockistB = (int) $pdo->lastInsertId();

    $insertEntry = $pdo->prepare(
        'INSERT INTO app_month_entries (sales_employee_id, stockist_id, product_id, financial_year, month, sec_qty, closing_stock, status, submitted_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertEntry->execute([$employeeId, $stockistA, $productA, '2026-27', 11, '12.00', '3.00', 'submitted', $now, $now, $now]);
    $entrySubmitted = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistA, $productB, '2026-27', 11, '6.00', '1.00', 'approved', $now, $now, $now]);
    $entryApproved = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistB, $productA, '2026-27', 11, '4.00', '2.00', 'rejected', $now, $now, $now]);
    $entryRejected = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistB, $productB, '2026-27', 11, '2.00', '1.00', 'draft', null, $now, $now]);

    // Dated history for the product status pop-up: who submitted, who approved or rejected, with the role.
    $insertEvent = $pdo->prepare(
        'INSERT INTO app_entry_events (entry_id, event, actor_user_id, actor_role, note, occurred_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $employeeUserId = $user ? (int) $user['id'] : null;
    $adminUserId = (int) ($actor['id'] ?? 0) ?: null;
    $at = static fn (string $modify): string => (new \DateTimeImmutable($now))->modify($modify)->format('Y-m-d H:i:s');
    foreach ([$entrySubmitted, $entryApproved, $entryRejected] as $submittedEntryId) {
        $insertEvent->execute([$submittedEntryId, 'submitted', $employeeUserId, 'employee', null, $at('-2 days'), $at('-2 days')]);
    }
    $insertEvent->execute([$entryApproved, 'approved', $adminUserId, 'super_admin', null, $at('-1 day'), $at('-1 day')]);
    $insertEvent->execute([$entryRejected, 'rejected', $adminUserId, 'manager', 'Please recount closing stock for City Pharma.', $now, $now]);

    $pdo->prepare('INSERT INTO app_entry_comments (entry_id, author_user_id, body, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$entryRejected, (int) ($actor['id'] ?? 0), 'Please recount closing stock for City Pharma.', $now]);

    $fields = json_encode([
        'phone' => ['from' => '9000000002', 'to' => '9876543210'],
        'email' => ['from' => 'neha.desai@example.test', 'to' => 'neha.desai.office@example.test'],
    ], JSON_UNESCAPED_UNICODE);
    $pdo->prepare(
        'INSERT INTO app_profile_change_requests (sales_employee_id, user_id, status, fields, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$employeeId, (int) $user['id'], 'pending', $fields, $now, $now]);

    $pdo->prepare(
        'INSERT INTO app_password_reset_requests (email, user_id, status, created_at) VALUES (?, ?, ?, ?)'
    )->execute(['amit.shah@example.test', isset($pendingUser['id']) ? (int) $pendingUser['id'] : null, 'pending', $now]);

    fwrite(STDOUT, "Seeded App Administration demo data in {$database}.\n");
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
