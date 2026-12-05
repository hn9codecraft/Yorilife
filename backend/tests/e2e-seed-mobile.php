<?php

declare(strict_types=1);

/**
 * Seeds the TEST database only with a Yorilife Team app fixture for YE-26
 * screenshots and local checks. Does not touch the development database.
 *
 *   php tests/e2e-seed-mobile.php
 *
 * Login (test DB only): ye26.mobile@example.test / Yorilife-Mobile-Test-26A
 * After the forced password change, use Yorilife-Mobile-Test-26B.
 */

use App\Database\Database;
use App\Database\Migrator;
use App\Services\PasswordHasher;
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

const YE26_EMAIL = 'ye26.mobile@example.test';
const YE26_PASSWORD = 'Yorilife-Mobile-Test-26A';
const YE26_NEW_PASSWORD = 'Yorilife-Mobile-Test-26B';
const YE26_CODE = 'BO-YE26';
const YE26_MANAGER_CODE = 'ABM-YE26';

try {
    $pdo = Database::connection();
    (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate(static fn () => null);

    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (!str_ends_with($database, '_test')) {
        fwrite(STDERR, "Refusing to seed non-test database \"{$database}\".\n");
        exit(1);
    }

    $now = UtcTime::now();
    // Display dates should match the app's test clock (X-Test-Today: 2026-11-03).
    $fixtureAt = '2026-11-02 10:00:00';

    $codes = [YE26_CODE, YE26_MANAGER_CODE];
    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $idsStmt = $pdo->prepare("SELECT id FROM sales_employees WHERE employee_code IN ($placeholders)");
    $idsStmt->execute($codes);
    $employeeIds = array_map('intval', $idsStmt->fetchAll(PDO::FETCH_COLUMN));
    if ($employeeIds !== []) {
        $in = implode(',', $employeeIds);
        $pdo->exec("DELETE FROM app_entry_events WHERE entry_id IN (SELECT id FROM app_month_entries WHERE sales_employee_id IN ($in))");
        $pdo->exec("DELETE FROM app_entry_comments WHERE entry_id IN (SELECT id FROM app_month_entries WHERE sales_employee_id IN ($in))");
        $pdo->exec("DELETE FROM bonus_calc_lines WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM bonus_calc_rows WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM app_month_entries WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM app_profile_change_requests WHERE sales_employee_id IN ($in)");
        $pdo->exec("DELETE FROM sales_employee_managers WHERE employee_id IN ($in) OR manager_employee_id IN ($in)");
        $pdo->exec("DELETE FROM stockists WHERE assigned_employee_id IN ($in)");
        $userIds = $pdo->query("SELECT id FROM users WHERE sales_employee_id IN ($in) OR email IN ('ye26.mobile@example.test', 'ye26.manager@example.test')")->fetchAll(PDO::FETCH_COLUMN);
        if ($userIds) {
            $uin = implode(',', array_map('intval', $userIds));
            $pdo->exec("DELETE FROM app_notification_preferences WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM app_notifications WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM app_one_time_secrets WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM app_password_reset_requests WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM api_tokens WHERE user_id IN ($uin)");
            $pdo->exec("DELETE FROM audit_logs WHERE actor_id IN ($uin) OR (target_type = 'user' AND target_id IN ($uin))");
            $pdo->exec("UPDATE users SET sales_employee_id = NULL WHERE id IN ($uin)");
            $pdo->exec("DELETE FROM users WHERE id IN ($uin)");
        }
        $pdo->exec("DELETE FROM sales_employees WHERE id IN ($in)");
    }
    $leftoverUsers = $pdo->query("SELECT id FROM users WHERE email IN ('ye26.mobile@example.test', 'ye26.manager@example.test')")->fetchAll(PDO::FETCH_COLUMN);
    if ($leftoverUsers) {
        $uin = implode(',', array_map('intval', $leftoverUsers));
        $pdo->exec("DELETE FROM app_notification_preferences WHERE user_id IN ($uin)");
        $pdo->exec("DELETE FROM app_notifications WHERE user_id IN ($uin)");
        $pdo->exec("DELETE FROM app_one_time_secrets WHERE user_id IN ($uin)");
        $pdo->exec("DELETE FROM app_password_reset_requests WHERE user_id IN ($uin)");
        $pdo->exec("DELETE FROM api_tokens WHERE user_id IN ($uin)");
        $pdo->exec("DELETE FROM audit_logs WHERE actor_id IN ($uin) OR (target_type = 'user' AND target_id IN ($uin))");
        $pdo->exec("UPDATE users SET sales_employee_id = NULL WHERE id IN ($uin)");
        $pdo->exec("DELETE FROM users WHERE id IN ($uin)");
    }
    $pdo->exec("DELETE FROM announcement_recipients WHERE announcement_id IN (SELECT id FROM announcements WHERE title LIKE 'YE26 %')");
    $pdo->exec("DELETE FROM announcement_audience_rules WHERE announcement_id IN (SELECT id FROM announcements WHERE title LIKE 'YE26 %')");
    $pdo->exec("DELETE FROM announcements WHERE title LIKE 'YE26 %'");
    $rateProducts = $pdo->query("SELECT id FROM products WHERE code LIKE 'YE26-%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($rateProducts) {
        $pin = implode(',', array_map('intval', $rateProducts));
        $pdo->exec("DELETE FROM product_rates WHERE product_id IN ($pin)");
        $pdo->exec("DELETE FROM products WHERE id IN ($pin)");
    }

    $insertProduct = $pdo->prepare(
        "INSERT INTO products (name, code, packaging_unit, mrp, ptr, pts, scheme, net_rate, introduced_from, created_at, updated_at)
         VALUES (?, ?, '10x10', ?, ?, ?, ?, ?, '2026-04-01', ?, ?)"
    );
    $products = [
        ['Yori Tablet', 'YE26-TAB', '120.00', '90.00', '80.00', '20+10', '80.00'],
        ['Yori Syrup', 'YE26-SYR', '90.00', '70.00', '60.00', '10+2', '60.00'],
        ['Yori Capsule', 'YE26-CAP', '150.00', '110.00', '100.00', '10+5', '100.00'],
    ];
    $productIds = [];
    foreach ($products as $row) {
        $insertProduct->execute([$row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6], $now, $now]);
        $productIds[$row[1]] = (int) $pdo->lastInsertId();
    }

    $insertRate = $pdo->prepare(
        'INSERT INTO product_rates (product_id, effective_from, mrp, ptr, pts, scheme, net_rate, reason, is_opening, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
    );
    foreach ($products as $row) {
        $insertRate->execute([$productIds[$row[1]], '2026-10-01', $row[2], $row[3], $row[4], $row[5], $row[6], 'YE-26 mobile test opening rate', $now]);
    }

    $insertEmployee = $pdo->prepare(
        'INSERT INTO sales_employees (first_name, last_name, email, employee_code, designation, phone, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertEmployee->execute(['Kiran', 'Patel', 'ye26.manager@example.test', YE26_MANAGER_CODE, 'ABM', '9000000021', $now, $now]);
    $managerId = (int) $pdo->lastInsertId();
    $insertEmployee->execute(['Meera', 'Shah', YE26_EMAIL, YE26_CODE, 'BO', '9000000022', $now, $now]);
    $employeeId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO sales_employee_managers (employee_id, manager_employee_id, manager_designation) VALUES (?, ?, ?)')
        ->execute([$employeeId, $managerId, 'ABM']);

    $roleId = $pdo->prepare('SELECT id FROM roles WHERE slug = ?');
    $roleId->execute(['field_staff']);
    $fieldStaffId = (int) $roleId->fetchColumn();
    if ($fieldStaffId < 1) {
        throw new RuntimeException('The field_staff role is missing. Apply migrations on the test database first.');
    }
    $roleId->execute(['admin']);
    $adminRoleId = (int) $roleId->fetchColumn();

    $hash = PasswordHasher::hash(YE26_PASSWORD);
    $insertUser = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role_id, status, must_change_password, sales_employee_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertUser->execute(['Kiran Patel', 'ye26.manager@example.test', $hash, $adminRoleId ?: $fieldStaffId, 'active', 0, $managerId]);
    $managerUserId = (int) $pdo->lastInsertId();
    $insertUser->execute(['Meera Shah', YE26_EMAIL, $hash, $fieldStaffId, 'active', 1, $employeeId]);
    $userId = (int) $pdo->lastInsertId();

    $insertStockist = $pdo->prepare('INSERT INTO stockists (name, code, assigned_employee_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
    $insertStockist->execute(['Jay Medico', 'YE26-STK1', $employeeId, $now, $now]);
    $stockistA = (int) $pdo->lastInsertId();
    $insertStockist->execute(['City Pharma', 'YE26-STK2', $employeeId, $now, $now]);
    $insertStockist->execute(['Kiran Counter', 'YE26-STK-MGR', $managerId, $now, $now]);
    $stockistB = (int) $pdo->lastInsertId();

    // Open month under X-Test-Today: 2026-11-03 is October 2026 (FY 2026-27).
    $insertEntry = $pdo->prepare(
        'INSERT INTO app_month_entries (
            sales_employee_id, stockist_id, product_id, financial_year, month,
            sec_qty, closing_stock, status, submitted_at, submitted_by,
            approved_at, approved_by, rejected_at, rejected_by, reject_reason, resubmit_until,
            created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $tab = $productIds['YE26-TAB'];
    $syr = $productIds['YE26-SYR'];
    $cap = $productIds['YE26-CAP'];

    $insertEntry->execute([$employeeId, $stockistA, $tab, '2026-27', 10, '12.00', '3.00', 'draft', null, null, null, null, null, null, null, null, $now, $now]);
    $insertEntry->execute([$employeeId, $stockistA, $syr, '2026-27', 10, '8.00', '2.00', 'submitted', $fixtureAt, $userId, null, null, null, null, null, null, $fixtureAt, $fixtureAt]);
    $submittedId = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistA, $cap, '2026-27', 10, '5.00', '1.00', 'approved', $fixtureAt, $userId, $fixtureAt, $managerUserId, null, null, null, null, $fixtureAt, $fixtureAt]);
    $approvedId = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistB, $tab, '2026-27', 10, '4.00', '2.00', 'rejected', $fixtureAt, $userId, null, null, $fixtureAt, $managerUserId, 'Please recount closing stock for City Pharma.', '2026-11-05', $fixtureAt, $fixtureAt]);
    $rejectedId = (int) $pdo->lastInsertId();
    $insertEntry->execute([$employeeId, $stockistB, $syr, '2026-27', 10, '2.00', '1.00', 'draft', null, null, null, null, null, null, null, null, $now, $now]);
    // Capsule at City Pharma is intentionally missing (not started).

    // Dated history for the status pop-up (same events the API now records on submit, approve and reject).
    $insertEvent = $pdo->prepare('INSERT INTO app_entry_events (entry_id, event, actor_user_id, actor_role, note, occurred_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ([$submittedId, $approvedId, $rejectedId] as $historyEntryId) {
        $insertEvent->execute([$historyEntryId, 'submitted', $userId, 'employee', null, $fixtureAt, $fixtureAt]);
    }
    $insertEvent->execute([$approvedId, 'approved', $managerUserId, 'manager', null, $fixtureAt, $fixtureAt]);
    $insertEvent->execute([$rejectedId, 'rejected', $managerUserId, 'manager', 'Please recount closing stock for City Pharma.', $fixtureAt, $fixtureAt]);
    $insertComment = $pdo->prepare('INSERT INTO app_entry_comments (entry_id, author_user_id, body, created_at) VALUES (?, ?, ?, ?)');
    $insertComment->execute([$submittedId, $managerUserId, 'Please check the closing stock once more.', $fixtureAt]);
    $submittedCommentId = (int) $pdo->lastInsertId();
    $insertComment->execute([$rejectedId, $managerUserId, 'Please recount closing stock for City Pharma.', $fixtureAt]);

    $insertAnnouncement = $pdo->prepare(
        'INSERT INTO announcements (title, body_html, body_text, type, priority, status, is_pinned, audience_all, published_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)'
    );
    $insertAnnouncement->execute([
        'YE26 Submit October figures by 5 November',
        '<p>Please enter Sec. Qty and Closing Stock for October and submit by 5 November.</p>',
        'Please enter Sec. Qty and Closing Stock for October and submit by 5 November.',
        'sales',
        'important',
        'published',
        1,
        $fixtureAt,
        $fixtureAt,
        $fixtureAt,
    ]);
    $noticeId = (int) $pdo->lastInsertId();
    $insertAnnouncement->execute([
        'YE26 New packing for Yori Syrup',
        '<p>Yori Syrup now ships in a 10x10 pack. Rates are unchanged for October.</p>',
        'Yori Syrup now ships in a 10x10 pack. Rates are unchanged for October.',
        'general',
        'normal',
        'published',
        0,
        $fixtureAt,
        $fixtureAt,
        $fixtureAt,
    ]);

    $insertNote = $pdo->prepare('INSERT INTO app_notifications (user_id, type, payload, read_at, created_at) VALUES (?, ?, ?, NULL, ?)');
    $insertNote->execute([$userId, 'reminder_day3', json_encode(['financialYear' => '2026-27', 'month' => 10], JSON_UNESCAPED_UNICODE), $fixtureAt]);
    $insertNote->execute([$userId, 'entry_rejected', json_encode(['entryId' => $rejectedId, 'stockistId' => $stockistB, 'productId' => $tab], JSON_UNESCAPED_UNICODE), $fixtureAt]);
    $insertNote->execute([$userId, 'entry_comment', json_encode([
        'entryId' => $submittedId,
        'commentId' => $submittedCommentId,
        'stockistId' => $stockistA,
        'productId' => $syr,
        'authorName' => 'Kiran Patel',
        'productName' => 'Yori Syrup',
        'snippet' => 'Please check the closing stock once more.',
    ], JSON_UNESCAPED_UNICODE), $fixtureAt]);
    $insertNote->execute([$userId, 'announcement_published', json_encode(['announcementId' => $noticeId, 'title' => 'YE26 Submit October figures by 5 November'], JSON_UNESCAPED_UNICODE), $fixtureAt]);

    // The approved capsule is also on Bonus Calc, with an office-only Extra Qty.
    // Sec. Qty 5.00 and Closing Stock 1.00 match the app. Scheme 10+5, PTS 100.
    $pdo->prepare(
        'INSERT INTO bonus_calc_rows (financial_year, sales_employee_id, created_at, updated_at) VALUES (?, ?, ?, ?)'
    )->execute(['2026-27', $employeeId, $fixtureAt, $fixtureAt]);
    $pdo->prepare(
        'INSERT INTO bonus_calc_lines (
            financial_year, sales_employee_id, month, stockist_id, product_id,
            product_name, packaging_unit, mrp, ptr, pts, scheme, net_rate,
            sec_qty, extra_qty, closing_stock, created_at, updated_at
        ) VALUES (?, ?, 10, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        '2026-27', $employeeId, $stockistA, $cap,
        'Yori Capsule', '10x10', '150.00', '110.00', '100.00', '10+5', '100.00',
        '5.00', '2.00', '1.00', $fixtureAt, $fixtureAt,
    ]);

    $pdo->prepare(
        'INSERT INTO app_profile_change_requests (sales_employee_id, user_id, status, fields, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $employeeId,
        $userId,
        'pending',
        json_encode(['phone' => ['from' => '9000000022', 'to' => '9876543210']], JSON_UNESCAPED_UNICODE),
        $fixtureAt,
        $fixtureAt,
    ]);

    $pdo->prepare(
        'INSERT INTO app_notification_preferences (user_id, category, push_enabled, updated_at) VALUES (?, ?, 0, ?)'
    )->execute([$userId, 'entries', $fixtureAt]);

    $pdo->prepare(
        'INSERT INTO api_tokens (user_id, name, token_hash, token_prefix, expires_at, last_used_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId,
        'Office tablet',
        hash('sha256', 'ye26-office-tablet-fixture'),
        'ylt_tab',
        '2027-06-01 00:00:00',
        $fixtureAt,
        $fixtureAt,
    ]);

    fwrite(STDOUT, "Seeded YE-26 mobile fixture in {$database}.\n");
    fwrite(STDOUT, 'Login: ' . YE26_EMAIL . " (must change password on first sign-in)\n");
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
