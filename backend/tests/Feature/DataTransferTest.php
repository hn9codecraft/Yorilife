<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Database;
use App\Services\DataTransferCsv;
use App\Services\DataTransferModules;
use Tests\Support\ApiClient;
use Tests\Support\FeatureTestCase;
use Tests\Support\TestServer;

/**
 * Import & Export (CSV) for the 9 data-entry modules: access, sample templates,
 * preview (no writes), commit (partial, error CSV, stored files, history),
 * export (BOM, formula-safe cells, no passwords, Bonus Calc filters), history
 * and stored-file downloads. Files go to storage/test-data-transfers.
 */
final class DataTransferTest extends FeatureTestCase
{
    public function testOnlySuperAdminAndAdminCanUseImportExportAndPostsNeedCsrf(): void
    {
        $guest = new ApiClient();
        self::assertError($guest->request('GET', '/api/data-transfers/modules'), 401, 'unauthenticated');
        self::assertError($guest->request('GET', '/api/data-transfers/history'), 401, 'unauthenticated');

        foreach (['sales_manager', 'sales_user'] as $role) {
            $client = $this->signedInAs($role);
            self::assertError($client->request('GET', '/api/data-transfers/modules'), 403, 'forbidden');
            self::assertError($client->request('GET', '/api/data-transfers/sample/states'), 403, 'forbidden');
            self::assertError($client->request('GET', '/api/data-transfers/history'), 403, 'forbidden');
            self::assertError($client->request('POST', '/api/data-transfers/export/states', []), 403, 'forbidden');
            self::assertError($this->upload($client, 'states', "name,code\r\nKerala,KL\r\n", 'preview'), 403, 'forbidden');
        }
        foreach (['admin', 'super_admin'] as $role) {
            $client = $this->signedInAs($role);
            self::assertSame(200, $client->request('GET', '/api/data-transfers/modules')['status']);
            self::assertSame(200, $client->request('GET', '/api/data-transfers/history')['status']);
            self::assertError($client->request('POST', '/api/data-transfers/export/states', [], [], false), 403, 'csrf_token_invalid');
            self::assertError($this->upload($client, 'states', "name,code\r\nKerala,KL\r\n", 'commit', [], false), 403, 'csrf_token_invalid');
        }
        self::assertSame(0, self::rowsIn('data_transfers'));
        $admin = $this->signedInAs('admin', 'second-admin@example.test');
        self::assertError($admin->request('GET', '/api/data-transfers/sample/unknown'), 404, 'not_found');
    }

    public function testModulesListsAllNineWithMetadata(): void
    {
        $admin = $this->signedInAs('admin');
        $response = $admin->request('GET', '/api/data-transfers/modules');
        self::assertSame(200, $response['status'], $response['raw']);
        $modules = $response['body']['data']['modules'];
        self::assertSame(DataTransferModules::KEYS, array_column($modules, 'key'));
        self::assertSame(['states', 'headquarters', 'employees', 'stockists', 'product_categories', 'products', 'bonus_calc', 'announcement_employees', 'erp_users'], array_column($modules, 'key'));
        foreach ($modules as $module) {
            foreach (['label', 'group', 'description', 'columns', 'importColumns', 'requiredFields', 'filters', 'supportsImport', 'supportsExport', 'sampleUrl'] as $field) {
                self::assertArrayHasKey($field, $module, $module['key']);
            }
            self::assertTrue($module['supportsImport']);
            self::assertTrue($module['supportsExport']);
            self::assertNotEmpty($module['columns']);
            self::assertEmpty(array_diff($module['requiredFields'], $module['importColumns']), $module['key']);
        }
        $byKey = array_column($modules, null, 'key');
        self::assertSame(['financialYear', 'month', 'salesEmployeeId', 'stockistId'], array_column($byKey['bonus_calc']['filters'], 'key'));
        self::assertSame(['employee_name', 'stockist_name', 'product_name', 'net_rate'], $byKey['bonus_calc']['readOnlyColumns']);
        self::assertSame(['GM', 'ZSM', 'DSM', 'RBM', 'DBM', 'ABM', 'BO'], $byKey['employees']['designations']);
        self::assertNotContains('password', $byKey['erp_users']['columns']);
        self::assertSame(5 * 1024 * 1024, $response['body']['data']['maxBytes']);
    }

    public function testSampleTemplatesForEveryModule(): void
    {
        $admin = $this->signedInAs('super_admin');
        foreach (DataTransferModules::definitions() as $key => $definition) {
            $response = $admin->request('GET', "/api/data-transfers/sample/{$key}");
            self::assertSame(200, $response['status'], $key . ' ' . $response['raw']);
            self::assertStringStartsWith('text/csv', $response['headers']['content-type']);
            self::assertStringContainsString("filename=\"sample-{$key}.csv\"", $response['headers']['content-disposition']);
            self::assertStringStartsWith("\xEF\xBB\xBF", $response['raw'], 'UTF-8 BOM');
            $parsed = DataTransferCsv::parse($response['raw']);
            self::assertSame($definition['columns'], $parsed['header'], $key);
            self::assertGreaterThanOrEqual(2, count($parsed['rows']), $key);
            foreach ($parsed['rows'] as $row) {
                self::assertCount(count($definition['columns']), $row['cells'], $key);
            }
        }
        self::assertSame(0, self::rowsIn('data_transfers'), 'samples are not history');
    }

    public function testPreviewValidatesWithoutWritingAnything(): void
    {
        $admin = $this->signedInAs('admin');
        $locationsBefore = self::rowsIn('locations');
        $csv = "\xEF\xBB\xBFName,Code\r\nKerala,KL\r\nGujarat State,GUJ\r\n,XX\r\nKerala Again,KL\r\n";
        $response = $this->upload($admin, 'states', $csv, 'preview');
        self::assertSame(200, $response['status'], $response['raw']);
        $preview = $response['body']['data']['preview'];
        self::assertSame('states', $preview['module']);
        self::assertSame('states.csv', $preview['fileName']);
        self::assertSame(['total' => 4, 'valid' => 2, 'invalid' => 2, 'toCreate' => 1, 'toUpdate' => 1, 'unchanged' => 0], $preview['counts']);
        self::assertSame(['name', 'code'], $preview['columns']);
        self::assertSame(['create', 'update', 'error', 'error'], array_column($preview['previewRows'], 'action'));
        self::assertSame([2, 3, 4, 5], array_column($preview['previewRows'], 'row'));
        self::assertSame([4, 'name', 'This field is required.'], [$preview['errors'][0]['row'], $preview['errors'][0]['field'], $preview['errors'][0]['message']]);
        self::assertSame(['name' => '', 'code' => 'XX'], $preview['errors'][0]['data']);
        self::assertSame(5, $preview['errors'][1]['row']);
        self::assertStringContainsString('row 2', $preview['errors'][1]['message']);

        self::assertSame($locationsBefore, self::rowsIn('locations'));
        self::assertSame('Gujarat', Database::connection()->query("SELECT name FROM locations WHERE code = 'GUJ'")->fetchColumn());
        self::assertSame(0, self::rowsIn('data_transfers'));
        self::assertSame(0, (int) Database::connection()->query("SELECT COUNT(*) FROM audit_logs WHERE module = 'sales_office'")->fetchColumn());

        $bad = $this->upload($admin, 'states', "code\r\nKL\r\n", 'preview');
        self::assertError($bad, 422, 'validation_failed');
        self::assertStringContainsString('Missing columns: name', $bad['body']['error']['details']['fields']['file']);
        self::assertError($this->upload($admin, 'states', "name,code\r\n", 'preview'), 422, 'validation_failed');
        self::assertError($this->upload($admin, 'states', "name,code\r\nA,B\r\n", 'preview', [], true, 'data.xlsx'), 422, 'validation_failed');
    }

    public function testCommitSavesValidRowsStoresFilesAndWritesHistory(): void
    {
        $admin = $this->signedInAs('admin');
        $csv = "name,code\r\nKerala,KL\r\nGujarat State,GUJ\r\n,XX\r\nKerala Again,KL\r\n";
        $response = $this->upload($admin, 'states', $csv, 'commit');
        self::assertSame(201, $response['status'], $response['raw']);
        $import = $response['body']['data']['import'];
        self::assertSame('completed_with_errors', $import['status']);
        self::assertSame(['total' => 4, 'created' => 1, 'updated' => 1, 'unchanged' => 0, 'failed' => 2], $import['counts']);
        self::assertSame([4, 5], array_values(array_unique(array_column($import['errors'], 'row'))));
        $id = $import['transferId'];
        self::assertSame("/api/data-transfers/{$id}/download", $import['downloadUrl']);
        self::assertSame("/api/data-transfers/{$id}/download?type=errors", $import['errorDownloadUrl']);
        self::assertSame('Kerala', Database::connection()->query("SELECT name FROM locations WHERE code = 'KL'")->fetchColumn());
        self::assertSame('Gujarat State', Database::connection()->query("SELECT name FROM locations WHERE code = 'GUJ'")->fetchColumn());

        $row = Database::connection()->query("SELECT * FROM data_transfers WHERE id = {$id}")->fetch();
        self::assertSame(['import', 'states', 'states.csv', 4, 1, 1, 2, 'completed_with_errors'], [
            $row['direction'], $row['module'], $row['file_name'], (int) $row['total_rows'], (int) $row['created_count'],
            (int) $row['updated_count'], (int) $row['failed_count'], $row['status'],
        ]);
        self::assertMatchesRegularExpression('#^\d{4}/\d{2}/[a-f0-9]{32}\.csv$#', $row['stored_path']);
        self::assertMatchesRegularExpression('#^\d{4}/\d{2}/[a-f0-9]{32}-errors\.csv$#', $row['error_file_path']);
        self::assertSame($csv, file_get_contents(TestServer::dataTransferPath() . '/' . $row['stored_path']), 'original CSV stored byte for byte');
        self::assertFileExists(TestServer::dataTransferPath() . '/' . $row['error_file_path']);

        $original = $admin->request('GET', "/api/data-transfers/{$id}/download");
        self::assertSame(200, $original['status']);
        self::assertSame($csv, $original['raw']);
        self::assertSame((string) $id, $original['headers']['x-transfer-id']);
        $errors = $admin->request('GET', "/api/data-transfers/{$id}/download?type=errors");
        self::assertSame(200, $errors['status'], $errors['raw']);
        self::assertStringContainsString('filename="states-errors.csv"', $errors['headers']['content-disposition']);
        $parsed = DataTransferCsv::parse($errors['raw']);
        self::assertSame(['name', 'code', 'line', 'errors'], $parsed['header']);
        self::assertSame(['', 'XX', '4', 'name: This field is required.'], $parsed['rows'][0]['cells']);
        self::assertSame('5', $parsed['rows'][1]['cells'][2]);
        self::assertSame(1, (int) Database::connection()->query("SELECT COUNT(*) FROM audit_logs WHERE module = 'data_transfers' AND action = 'import'")->fetchColumn());

        // All rows valid: completed, no error file. All rows invalid: failed.
        $ok = $this->upload($admin, 'states', "name,code\r\nKerala,KL\r\n", 'commit')['body']['data']['import'];
        self::assertSame(['completed', 0, 1, null], [$ok['status'], $ok['counts']['failed'], $ok['counts']['unchanged'], $ok['errorDownloadUrl']]);
        self::assertError($admin->request('GET', "/api/data-transfers/{$ok['transferId']}/download?type=errors"), 404, 'not_found');
        $failed = $this->upload($admin, 'states', "name,code\r\n,ZZ\r\n", 'commit')['body']['data']['import'];
        self::assertSame('failed', $failed['status']);
    }

    public function testEmployeesImportCreatesAppLoginsManagersAndExportsWithoutPasswords(): void
    {
        $admin = $this->signedInAs('admin');
        $this->commitOk($admin, 'headquarters', "state_code,state_name,name,code,address,pincode,phone,email\r\nGUJ,,Ahmedabad,HQ-101,Main Road,380009,9876543210,ahd@example.com\r\n,Gujarat,Surat,HQ-102,,,,\r\n", 2);
        $csv = "employee_code,first_name,last_name,designation,email,phone,states,headquarters,reports_to\r\n"
            . "YL-001,Ramesh,Patel,ZSM,Ramesh.Patel@Example.com,9876500001,GUJ,HQ-101,\r\n"
            . "YL-002,Suresh,Shah,BO,suresh.shah@example.com,9876500002,,HQ-101; HQ-102,YL-001\r\n"
            . "YL-003,No,Email,BO,,9876500003,GUJ,,\r\n"
            . "YL-004,Bad,Boss,BO,,9876500004,GUJ,,YL-404\r\n";
        $import = $this->upload($admin, 'employees', $csv, 'commit')['body']['data']['import'];
        self::assertSame(['total' => 4, 'created' => 3, 'updated' => 0, 'unchanged' => 0, 'failed' => 1], $import['counts'], json_encode($import));
        self::assertSame(2, $import['appLoginsCreated']);
        self::assertSame(['reports_to'], array_values(array_unique(array_column($import['errors'], 'field'))));
        self::assertStringNotContainsString('password', strtolower(json_encode($import)));

        $pdo = Database::connection();
        $ids = $pdo->query("SELECT employee_code, id FROM sales_employees WHERE deleted_at IS NULL")->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'field_staff' AND u.sales_employee_id IS NOT NULL")->fetchColumn());
        self::assertSame('ramesh.patel@example.com', $pdo->query("SELECT email FROM users WHERE sales_employee_id = {$ids['YL-001']}")->fetchColumn());
        self::assertSame((int) $ids['YL-001'], (int) $pdo->query("SELECT manager_employee_id FROM sales_employee_managers WHERE employee_id = {$ids['YL-002']} AND manager_designation = 'ZSM'")->fetchColumn());
        self::assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM sales_employee_headquarters WHERE employee_id = {$ids['YL-002']}")->fetchColumn());
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM sales_employee_states WHERE employee_id = {$ids['YL-002']}")->fetchColumn(), 'states come from the headquarters');

        $again = $this->upload($admin, 'employees', "employee_code,first_name,phone\r\nYL-001,Ramesh,9876511111\r\nYL-002,Suresh,\r\n", 'commit')['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 0, 'updated' => 1, 'unchanged' => 1, 'failed' => 0], $again['counts'], json_encode($again));
        self::assertSame('9876511111', $pdo->query("SELECT phone FROM sales_employees WHERE id = {$ids['YL-001']}")->fetchColumn());
        self::assertSame('ZSM', $pdo->query("SELECT designation FROM sales_employees WHERE id = {$ids['YL-001']}")->fetchColumn(), 'blank cells keep saved values');

        $export = $admin->request('POST', '/api/data-transfers/export/employees', []);
        self::assertSame(200, $export['status'], $export['raw']);
        self::assertStringNotContainsStringIgnoringCase('password', $export['raw']);
        self::assertStringNotContainsString('$2y$', $export['raw']);
        self::assertStringNotContainsString('$argon', $export['raw']);
        $rows = DataTransferCsv::parse($export['raw']);
        self::assertSame(DataTransferModules::definition('employees')['columns'], $rows['header']);
        $byCode = [];
        foreach ($rows['rows'] as $row) {
            $byCode[$row['cells'][0]] = array_combine($rows['header'], $row['cells']);
        }
        self::assertSame('YL-001', $byCode['YL-002']['reports_to']);
        self::assertSame('HQ-101; HQ-102', $byCode['YL-002']['headquarters']);
        self::assertSame('9876511111', $byCode['YL-001']['phone'], 'the Excel text tab is removed on read');

        $roundTrip = $this->upload($admin, 'employees', $export['raw'], 'preview', [], true, 'employees-export.csv')['body']['data']['preview'];
        self::assertSame(['total' => 3, 'valid' => 3, 'invalid' => 0, 'toCreate' => 0, 'toUpdate' => 0, 'unchanged' => 3], $roundTrip['counts'], json_encode($roundTrip['errors']));
    }

    public function testCategoriesProductsWithOpeningRatesAndStockists(): void
    {
        $admin = $this->signedInAs('super_admin');
        $this->commitOk($admin, 'product_categories', "kind,name\r\ntype,Tablet\r\nProduct Group,Cardiac\r\n", 2);
        self::assertSame(1, self::rowsIn('product_types'));
        self::assertSame(1, self::rowsIn('product_groups'));
        $again = $this->upload($admin, 'product_categories', "kind,name\r\ntype,tablet\r\nfoo,Bar\r\n", 'preview')['body']['data']['preview'];
        self::assertSame(['update', 'error'], array_column($again['previewRows'], 'action'));
        self::assertSame('kind', $again['errors'][0]['field']);

        $products = "sku,name,introduced_in,product_type,packaging_unit,product_group,mrp,ptr,pts,scheme,net_rate\r\n"
            . "ROSUYOR-10,Rosuyor 10,2025-04,Tablet,10 x 10,Cardiac,120.00,96.00,91.43,10+1,83.12\r\n"
            . "BAD-TYPE,Bad,2025-04,Capsule,,,10,9,8,,7\r\n";
        $import = $this->upload($admin, 'products', $products, 'commit')['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 1, 'updated' => 0, 'unchanged' => 0, 'failed' => 1], $import['counts'], json_encode($import));
        self::assertSame('product_type', $import['errors'][0]['field']);
        $pdo = Database::connection();
        $productId = (int) $pdo->query("SELECT id FROM products WHERE code = 'ROSUYOR-10'")->fetchColumn();
        self::assertSame(['2025-04-01', '120.00', '83.12', '10+1'], array_values($pdo->query("SELECT introduced_from, mrp, net_rate, scheme FROM products WHERE id = {$productId}")->fetch(\PDO::FETCH_ASSOC)));
        self::assertSame(['2025-04-01', '1', '120.00'], array_map('strval', array_values($pdo->query("SELECT effective_from, is_opening, mrp FROM product_rates WHERE product_id = {$productId}")->fetch(\PDO::FETCH_ASSOC))), 'opening rate recorded');

        $changedRate = $this->upload($admin, 'products', "sku,name,mrp\r\nROSUYOR-10,Rosuyor 10 Tab,130.00\r\n", 'preview')['body']['data']['preview'];
        self::assertSame('mrp', $changedRate['errors'][0]['field']);
        self::assertStringContainsString('Rate History', $changedRate['errors'][0]['message']);
        $rename = $this->upload($admin, 'products', "sku,name,mrp\r\nROSUYOR-10,Rosuyor 10 Tab,120.00\r\n", 'commit')['body']['data']['import'];
        self::assertSame(1, $rename['counts']['updated'], json_encode($rename));

        $this->commitOk($admin, 'headquarters', "state_code,name,code\r\nGUJ,Ahmedabad,HQ-101\r\n", 1);
        $this->commitOk($admin, 'employees', "employee_code,first_name,designation,phone,states\r\nYL-001,Ramesh,BO,9876500001,GUJ\r\n", 1);
        $stockists = "code,name,headquarter,assigned_to,address,email,phone,pincode,drug_20b_no,drug_20b_valid_upto,fssai_no,fssai_valid_upto\r\n"
            . "STK-1,Shree Medical,HQ-101,YL-001,Relief Road,shree@example.com,9876511111,380001,20B-1,31-03-2027,FS-1,2027-06-30\r\n"
            . "STK-2,No HQ,HQ-999,,,,,,,,,\r\n";
        $import = $this->upload($admin, 'stockists', $stockists, 'commit')['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 1, 'updated' => 0, 'unchanged' => 0, 'failed' => 1], $import['counts'], json_encode($import));
        self::assertSame('headquarter', $import['errors'][0]['field']);
        $stockist = $pdo->query("SELECT s.drug_licence_20b_valid_upto, s.fssai_licence_no, lh.code, e.employee_code FROM stockists s JOIN location_headquarters lh ON lh.id = s.location_headquarters_id JOIN sales_employees e ON e.id = s.assigned_employee_id WHERE s.code = 'STK-1'")->fetch(\PDO::FETCH_NUM);
        self::assertSame(['2027-03-31', 'FS-1', 'HQ-101', 'YL-001'], $stockist);

        $export = $admin->request('POST', '/api/data-transfers/export/stockists', []);
        $rows = DataTransferCsv::parse($export['raw']);
        $first = array_combine($rows['header'], $rows['rows'][0]['cells']);
        self::assertSame(['STK-1', 'HQ-101', 'YL-001', '2027-03-31'], [$first['code'], $first['headquarter'], $first['assigned_to'], $first['drug_20b_valid_upto']]);
    }

    public function testBonusCalcImportAndExportByFinancialYearAndMonth(): void
    {
        $admin = $this->signedInAs('super_admin');
        $this->commitOk($admin, 'product_categories', "kind,name\r\ntype,Tablet\r\n", 1);
        $this->commitOk($admin, 'products', "sku,name,introduced_in,product_type,mrp,ptr,pts,net_rate\r\nROSUYOR-10,Rosuyor 10,2025-04,Tablet,120,96,91.43,83.12\r\n", 1);
        $this->commitOk($admin, 'headquarters', "state_code,name,code\r\nGUJ,Ahmedabad,HQ-101\r\n", 1);
        $this->commitOk($admin, 'employees', "employee_code,first_name,designation,states\r\nYL-001,Ramesh,BO,GUJ\r\nYL-002,Other,BO,GUJ\r\n", 2);
        $this->commitOk($admin, 'stockists', "code,name,headquarter,assigned_to\r\nSTK-1,Shree Medical,HQ-101,YL-001\r\n", 1);
        $pdo = Database::connection();
        $employeeId = (int) $pdo->query("SELECT id FROM sales_employees WHERE employee_code = 'YL-001'")->fetchColumn();
        $added = $admin->request('POST', '/api/bonus-calc/rows', ['financialYear' => '2025-26', 'employeeIds' => [$employeeId]]);
        self::assertSame(201, $added['status'], $added['raw']);

        $csv = "financial_year,month,employee_code,stockist_code,sku,sec_qty,extra_qty,closing_stock\r\n"
            . "2025-26,4,YL-001,STK-1,ROSUYOR-10,28,4,6\r\n"
            . ",May,YL-001,STK-1,ROSUYOR-10,10,,2\r\n"
            . "2025-26,4,YL-002,STK-1,ROSUYOR-10,1,,\r\n"
            . "2025-26,4,YL-001,STK-1,NOPE,1,,\r\n"
            . "2025-26,4,YL-001,STK-1,ROSUYOR-10,-3,,\r\n";
        $preview = $this->upload($admin, 'bonus_calc', $csv, 'preview', ['financialYear' => '2025-2026'])['body']['data']['preview'];
        self::assertSame(['total' => 5, 'valid' => 2, 'invalid' => 3, 'toCreate' => 2, 'toUpdate' => 0, 'unchanged' => 0], $preview['counts'], json_encode($preview['errors']));
        self::assertSame(['employee_code', 'sku', 'financial_year'], array_column($preview['errors'], 'field'));
        self::assertSame(0, self::rowsIn('bonus_calc_lines'));

        $fixed = "financial_year,month,employee_code,stockist_code,sku,sec_qty,extra_qty,closing_stock\r\n"
            . "2025-26,4,YL-001,STK-1,ROSUYOR-10,28,4,6\r\n"
            . ",5,YL-001,STK-1,ROSUYOR-10,10,,2\r\n";
        $import = $this->upload($admin, 'bonus_calc', $fixed, 'commit', ['financialYear' => '2025-26'])['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 2, 'updated' => 0, 'unchanged' => 0, 'failed' => 0], $import['counts'], json_encode($import));
        self::assertSame(['28.00', '4.00', '6.00', '83.12'], array_values($pdo->query("SELECT sec_qty, extra_qty, closing_stock, net_rate FROM bonus_calc_lines WHERE month = 4")->fetch(\PDO::FETCH_ASSOC)));
        self::assertSame(['financialYear' => '2025-26'], json_decode((string) $pdo->query("SELECT filters_json FROM data_transfers WHERE id = {$import['transferId']}")->fetchColumn(), true));

        $update = $this->upload($admin, 'bonus_calc', "financial_year,month,employee_code,stockist_code,sku,sec_qty\r\n2025-26,4,YL-001,STK-1,ROSUYOR-10,30\r\n2025-26,5,YL-001,STK-1,ROSUYOR-10,10\r\n", 'commit')['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 0, 'updated' => 1, 'unchanged' => 1, 'failed' => 0], $update['counts'], json_encode($update));
        self::assertSame('4.00', $pdo->query("SELECT extra_qty FROM bonus_calc_lines WHERE month = 4")->fetchColumn(), 'a blank cell keeps the saved quantity');

        self::assertError($admin->request('POST', '/api/data-transfers/export/bonus_calc', []), 422, 'validation_failed');
        $export = $admin->request('POST', '/api/data-transfers/export/bonus_calc', ['financialYear' => '2025-26', 'month' => 4]);
        self::assertSame(200, $export['status'], $export['raw']);
        $rows = DataTransferCsv::parse($export['raw']);
        self::assertCount(1, $rows['rows']);
        self::assertSame(['2025-26', '4', 'YL-001', 'STK-1', 'ROSUYOR-10', '30.00', '4.00', '6.00', 'Ramesh', 'Shree Medical', 'Rosuyor 10', '83.12'], $rows['rows'][0]['cells']);
        $transferId = (int) $export['headers']['x-transfer-id'];
        $saved = $pdo->query("SELECT * FROM data_transfers WHERE id = {$transferId}")->fetch();
        self::assertSame(['export', 'bonus_calc', 1, 'completed'], [$saved['direction'], $saved['module'], (int) $saved['total_rows'], $saved['status']]);
        self::assertEquals(['financialYear' => '2025-26', 'month' => 4], json_decode((string) $saved['filters_json'], true));
        self::assertStringContainsString('bonus-calc-2025-26-m4-export-', $saved['file_name']);
        self::assertSame($export['raw'], file_get_contents(TestServer::dataTransferPath() . '/' . $saved['stored_path']));
        $year = $admin->request('POST', '/api/data-transfers/export/bonus_calc?financial_year=2025-2026', []);
        self::assertCount(2, DataTransferCsv::parse($year['raw'])['rows'], 'query-string filters, whole year');
    }

    public function testExportIsFormulaSafeAndUsersNeverIncludePasswords(): void
    {
        $admin = $this->signedInAs('admin');
        $csv = "name,email,phone,role,location,headquarters,status\r\n"
            . "\"=HYPERLINK(\"\"http://x\"\")\",evil@example.com,+91 98765 43210,@SUM(1),GUJ,,active\r\n"
            . "-2+3,minus@example.com,,+cmd,Gujarat,,inactive\r\n";
        $import = $this->upload($admin, 'announcement_employees', $csv, 'commit')['body']['data']['import'];
        self::assertSame(2, $import['counts']['created'], json_encode($import));
        self::assertSame('=HYPERLINK("http://x")', Database::connection()->query("SELECT name FROM employees WHERE email = 'evil@example.com'")->fetchColumn());

        $export = $admin->request('POST', '/api/data-transfers/export/announcement_employees', []);
        self::assertSame(200, $export['status'], $export['raw']);
        self::assertStringStartsWith("\xEF\xBB\xBF", $export['raw']);
        self::assertStringContainsString('"\'=HYPERLINK(""http://x"")"', $export['raw']);
        self::assertStringContainsString("'@SUM(1)", $export['raw']);
        self::assertStringContainsString("'+91 98765 43210", $export['raw']);
        self::assertStringContainsString("'-2+3", $export['raw']);
        self::assertStringContainsString("'+cmd", $export['raw']);
        self::assertDoesNotMatchRegularExpression('/(^|,)[=+\-@]/m', $export['raw'], 'no cell starts with a formula character');
        self::assertSame('Content-Disposition, X-Transfer-Id, X-Row-Count', $export['headers']['access-control-expose-headers']);
        self::assertSame('2', $export['headers']['x-row-count']);
        $roundTrip = $this->upload($admin, 'announcement_employees', $export['raw'], 'preview')['body']['data']['preview'];
        self::assertSame(2, $roundTrip['counts']['unchanged'], 'the apostrophe is removed again on import: ' . json_encode($roundTrip));

        $users = $admin->request('POST', '/api/data-transfers/export/erp_users', []);
        self::assertSame(200, $users['status'], $users['raw']);
        self::assertSame(['name', 'email', 'role', 'status'], DataTransferCsv::parse($users['raw'])['header']);
        self::assertStringContainsString('admin@example.test', $users['raw']);
        self::assertStringNotContainsStringIgnoringCase('password', $users['raw']);
        self::assertStringNotContainsString('$2y$', $users['raw']);
        self::assertStringNotContainsString('$argon', $users['raw']);
    }

    public function testUsersImportOnlyAdminSalesManagerAndSalesUser(): void
    {
        $this->createUser('boss@example.test', 'super_admin', 'active', 'Boss');
        $admin = $this->signedInAs('admin');
        $csv = "name,email,role,status\r\n"
            . "Neha Mehta,neha@example.com,Sales Manager,active\r\n"
            . "Karan Trivedi,karan@example.com,sales_user,disabled\r\n"
            . "Root,root@example.com,Super Admin,active\r\n"
            . "Peer Admin,peer@example.com,Admin,active\r\n"
            . "Boss Renamed,boss@example.test,Sales User,active\r\n";
        $import = $this->upload($admin, 'erp_users', $csv, 'commit')['body']['data']['import'];
        self::assertSame(['total' => 5, 'created' => 2, 'updated' => 0, 'unchanged' => 0, 'failed' => 3], $import['counts'], json_encode($import));
        self::assertSame([4, 5, 6], array_column($import['errors'], 'row'));
        self::assertSame(['role', 'record', 'email'], array_column($import['errors'], 'field'));
        self::assertStringNotContainsStringIgnoringCase('password', json_encode($import));
        $pdo = Database::connection();
        self::assertSame(['sales_manager', 'active'], array_values($pdo->query("SELECT r.slug, u.status FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = 'neha@example.com'")->fetch(\PDO::FETCH_ASSOC)));
        self::assertSame('disabled', $pdo->query("SELECT status FROM users WHERE email = 'karan@example.com'")->fetchColumn());
        self::assertNotSame('', (string) $pdo->query("SELECT password_hash FROM users WHERE email = 'neha@example.com'")->fetchColumn());
        self::assertSame('Boss', $pdo->query("SELECT name FROM users WHERE email = 'boss@example.test'")->fetchColumn());

        $update = $this->upload($admin, 'erp_users', "name,email,role,status\r\nNeha M,neha@example.com,Sales User,\r\nKaran Trivedi,karan@example.com,Sales User,disabled\r\n", 'commit')['body']['data']['import'];
        self::assertSame(['total' => 2, 'created' => 0, 'updated' => 1, 'unchanged' => 1, 'failed' => 0], $update['counts'], json_encode($update));

        $super = $this->signedInAs('super_admin');
        $byOwner = $this->upload($super, 'erp_users', "name,email,role\r\nNew Admin,new.admin@example.com,Admin\r\n", 'commit')['body']['data']['import'];
        self::assertSame(1, $byOwner['counts']['created'], json_encode($byOwner));
    }

    public function testHistoryFiltersSearchPaginationAndDownloads(): void
    {
        $admin = $this->signedInAs('admin');
        $states = $admin->request('POST', '/api/data-transfers/export/states', []);
        self::assertSame(200, $states['status'], $states['raw']);
        $admin->request('POST', '/api/data-transfers/export/products', []);
        $this->commitOk($admin, 'states', "name,code\r\nKerala,KL\r\n", 1, 0, 'my-states.csv');

        $all = $admin->request('GET', '/api/data-transfers/history')['body']['data'];
        self::assertSame(3, $all['total']);
        self::assertSame(['import', 'export', 'export'], array_column($all['items'], 'direction'), 'newest first');
        $item = $all['items'][0];
        self::assertSame(['states', 'State List', 'my-states.csv', 'completed', 1, 1, 0, 0], [
            $item['module'], $item['moduleLabel'], $item['fileName'], $item['status'], $item['totalRows'], $item['createdCount'], $item['updatedCount'], $item['failedCount'],
        ]);
        self::assertSame('Admin', $item['performedBy']['name']);
        self::assertTrue($item['hasFile']);
        self::assertFalse($item['hasErrorFile']);
        self::assertNull($item['errorDownloadUrl']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $item['createdAt']);

        self::assertSame(2, $admin->request('GET', '/api/data-transfers/history?direction=export')['body']['data']['total']);
        self::assertSame(2, $admin->request('GET', '/api/data-transfers/history?module=states')['body']['data']['total']);
        self::assertSame(1, $admin->request('GET', '/api/data-transfers/history?search=my-states')['body']['data']['total']);
        self::assertSame(3, $admin->request('GET', '/api/data-transfers/history?search=Admin')['body']['data']['total'], 'search matches the performer');
        $page = $admin->request('GET', '/api/data-transfers/history?per_page=1&page=2')['body']['data'];
        self::assertSame([1, 2, 1, 3], [count($page['items']), $page['page'], $page['perPage'], $page['totalPages']]);
        self::assertSame('products', $page['items'][0]['module']);
        self::assertError($admin->request('GET', '/api/data-transfers/history?direction=sideways'), 422, 'validation_failed');

        $exportId = (int) $states['headers']['x-transfer-id'];
        $download = $admin->request('GET', "/api/data-transfers/{$exportId}/download");
        self::assertSame(200, $download['status']);
        self::assertSame($states['raw'], $download['raw'], 'the saved export is streamed exactly');
        self::assertStringStartsWith('text/csv', $download['headers']['content-type']);
        self::assertError($admin->request('GET', "/api/data-transfers/{$exportId}/download?type=errors"), 404, 'not_found');
        self::assertError($admin->request('GET', '/api/data-transfers/999999/download'), 404, 'not_found');
        self::assertError($admin->request('GET', '/api/data-transfers/abc/download'), 404, 'not_found');
        $salesUser = $this->signedInAs('sales_user');
        self::assertError($salesUser->request('GET', "/api/data-transfers/{$exportId}/download"), 403, 'forbidden');
    }

    public function testJsonBodyUploadSemicolonFilesAndBom(): void
    {
        $admin = $this->signedInAs('admin');
        $response = $admin->request('POST', '/api/data-transfers/import/states/preview', ['csv' => "name;code\nKerala;KL\n", 'fileName' => 'states.csv']);
        self::assertSame(200, $response['status'], $response['raw']);
        self::assertSame(1, $response['body']['data']['preview']['counts']['toCreate']);
        self::assertError($admin->request('POST', '/api/data-transfers/import/states/preview', ['csv' => '']), 422, 'validation_failed');
        self::assertError($admin->request('POST', '/api/data-transfers/import/nope/preview', ['csv' => "a\n1"]), 404, 'not_found');
        $extra = $this->upload($admin, 'states', "\xEF\xBB\xBFname,code,notes\r\nKerala,KL,hello\r\n", 'preview')['body']['data']['preview'];
        self::assertSame(['Column "notes" is not used and was ignored.'], $extra['warnings']);
    }

    // ---- helpers ----------------------------------------------------------------

    /** @param array<string, string> $fields */
    private function upload(ApiClient $client, string $module, string $csv, string $action, array $fields = [], bool $withCsrf = true, string $name = ''): array
    {
        $name = $name !== '' ? $name : "{$module}.csv";
        $boundary = '----yorilife' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($fields as $field => $value) {
            $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$field}\"\r\n\r\n{$value}\r\n";
        }
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$name}\"\r\nContent-Type: text/csv\r\n\r\n{$csv}\r\n--{$boundary}--\r\n";

        return $client->request('POST', "/api/data-transfers/import/{$module}/{$action}", $body, ['Content-Type' => "multipart/form-data; boundary={$boundary}"], $withCsrf);
    }

    private function commitOk(ApiClient $client, string $module, string $csv, int $created, int $unchanged = 0, string $name = ''): array
    {
        $response = $this->upload($client, $module, $csv, 'commit', [], true, $name);
        self::assertSame(201, $response['status'], $response['raw']);
        $import = $response['body']['data']['import'];
        self::assertSame(0, $import['counts']['failed'], json_encode($import['errors']));
        self::assertSame($created, $import['counts']['created'], json_encode($import));
        self::assertSame($unchanged, $import['counts']['unchanged'], json_encode($import));

        return $import;
    }

    private static function rowsIn(string $table): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }
}
