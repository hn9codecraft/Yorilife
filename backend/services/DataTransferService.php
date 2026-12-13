<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Repositories\DataTransferRepository;
use App\Utils\Env;
use App\Utils\HttpException;

/**
 * Enterprise CSV Import & Export for the 9 data-entry modules (Super Admin and Admin).
 *
 * - Preview: the CSV is parsed and every row is saved through the module's own
 *   service inside a transaction that is always rolled back, so the counts
 *   (to create / to update / invalid) and the error lines are exact. Nothing is
 *   stored.
 * - Commit: the same, in one transaction that is committed. Each row runs in
 *   its own savepoint: a valid row is saved, an invalid row is rolled back and
 *   listed (partial import). The original CSV and, when rows failed, an error
 *   CSV are saved under storage/data-transfers/, and a data_transfers history
 *   row is written in the same transaction.
 * - Export: the module's rows as a CSV (UTF-8 BOM, formula-safe cells), saved
 *   under storage/data-transfers/ and recorded in data_transfers.
 *
 * Stored files use random names in YYYY/MM folders; only that relative path is
 * kept in the database and it is checked against a strict pattern before use,
 * so no user-supplied path segment ever reaches the filesystem.
 */
final class DataTransferService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS = 5000;
    public const PREVIEW_ROWS = 500;
    public const MAX_ERRORS = 1000;

    private const STORED_PATH = '#^\d{4}/\d{2}/[a-f0-9]{32}(-errors)?\.csv$#';

    public function __construct(
        private readonly DataTransferRepository $records = new DataTransferRepository(),
        private readonly DataTransferModules $modules = new DataTransferModules(),
    ) {
    }

    public static function storageRoot(): string
    {
        $configured = Env::get('DATA_TRANSFER_STORAGE_PATH', '');
        $root = is_string($configured) && $configured !== '' ? $configured : dirname(__DIR__) . '/storage/data-transfers';

        return rtrim(str_replace('\\', '/', $root), '/');
    }

    /** @return array<string, mixed> */
    public function modules(): array
    {
        return [
            'modules' => DataTransferModules::metadata(),
            'maxBytes' => self::MAX_BYTES,
            'maxRows' => self::MAX_ROWS,
        ];
    }

    /** @return array{filename: string, content: string} */
    public function sample(string $module): array
    {
        $definition = DataTransferModules::definition($module);

        return [
            'filename' => "sample-{$module}.csv",
            'content' => DataTransferCsv::document($definition['columns'], $definition['sample']),
        ];
    }

    /**
     * @param array{name: string, content: string} $file
     * @param array<string, mixed> $options
     * @param array<string, mixed> $actor
     */
    public function preview(string $module, array $file, array $options, array $actor): array
    {
        $definition = DataTransferModules::definition($module);
        $sheet = $this->read($module, $file['content']);
        $result = $this->run($module, $sheet, self::options($options), $actor, false);
        $rows = array_slice($result['rows'], 0, self::PREVIEW_ROWS);

        return [
            'module' => $module,
            'fileName' => self::cleanFilename($file['name']),
            'counts' => [
                'total' => $result['total'],
                'valid' => $result['total'] - $result['failed'],
                'invalid' => $result['failed'],
                'toCreate' => $result['created'],
                'toUpdate' => $result['updated'],
                'unchanged' => $result['unchanged'],
            ],
            'columns' => $definition['columns'],
            'importColumns' => DataTransferModules::importColumns($module),
            'previewRows' => $rows,
            'previewTruncated' => count($result['rows']) > count($rows),
            'errors' => array_slice($result['errors'], 0, self::MAX_ERRORS),
            'errorsTruncated' => count($result['errors']) > self::MAX_ERRORS,
            'warnings' => $sheet['warnings'],
        ];
    }

    /**
     * @param array{name: string, content: string} $file
     * @param array<string, mixed> $options
     * @param array<string, mixed> $actor
     */
    public function commit(string $module, array $file, array $options, array $actor): array
    {
        $definition = DataTransferModules::definition($module);
        $sheet = $this->read($module, $file['content']);
        $parsedOptions = self::options($options);
        $fileName = self::cleanFilename($file['name']);
        $storedPath = null;
        $errorPath = null;

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $result = $this->run($module, $sheet, $parsedOptions, $actor, true);
            $storedPath = $this->store($file['content'], false);
            if ($result['failed'] > 0) {
                $errorPath = $this->store($this->errorCsv($definition['columns'], $sheet, $result), true);
            }
            $status = $result['failed'] === 0 ? 'completed' : ($result['failed'] === $result['total'] ? 'failed' : 'completed_with_errors');
            $filters = array_filter(['financialYear' => $parsedOptions['financialYear'], 'month' => $parsedOptions['month']], static fn ($v): bool => $v !== null);
            $id = $this->records->insert([
                'direction' => 'import',
                'module' => $module,
                'file_name' => $fileName,
                'stored_path' => $storedPath,
                'error_file_path' => $errorPath,
                'total_rows' => $result['total'],
                'created_count' => $result['created'],
                'updated_count' => $result['updated'],
                'failed_count' => $result['failed'],
                'status' => $status,
                'filters_json' => $filters === [] ? null : json_encode($filters, JSON_THROW_ON_ERROR),
                'performed_by' => (int) $actor['id'],
                'created_at' => UtcTime::now(),
            ]);
            AuditLogger::record([
                'module' => 'data_transfers',
                'action' => 'import',
                'targetType' => 'data_transfer',
                'targetId' => $id,
                'targetLabel' => mb_substr($fileName, 0, 255),
                'details' => [
                    'module' => $module, 'rows' => $result['total'], 'created' => $result['created'], 'updated' => $result['updated'],
                    'unchanged' => $result['unchanged'], 'failed' => $result['failed'],
                ],
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ([$storedPath, $errorPath] as $path) {
                if ($path !== null && is_file(self::storageRoot() . '/' . $path)) {
                    @unlink(self::storageRoot() . '/' . $path);
                }
            }
            throw $e;
        }

        $out = [
            'transferId' => $id,
            'module' => $module,
            'fileName' => $fileName,
            'status' => $status,
            'counts' => [
                'total' => $result['total'],
                'created' => $result['created'],
                'updated' => $result['updated'],
                'unchanged' => $result['unchanged'],
                'failed' => $result['failed'],
            ],
            'errors' => array_slice($result['errors'], 0, self::MAX_ERRORS),
            'errorsTruncated' => count($result['errors']) > self::MAX_ERRORS,
            'warnings' => $sheet['warnings'],
            'downloadUrl' => "/api/data-transfers/{$id}/download",
            'errorDownloadUrl' => $errorPath === null ? null : "/api/data-transfers/{$id}/download?type=errors",
        ];
        if ($module === 'employees') {
            $out['appLoginsCreated'] = $result['appLogins'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     * @return array{filename: string, content: string, transferId: int, rows: int}
     */
    public function export(string $module, array $input, array $actor): array
    {
        $definition = DataTransferModules::definition($module);
        $filters = $this->exportFilters($module, $input);
        $rows = $this->modules->exportRows($module, $filters);
        $content = DataTransferCsv::document($definition['columns'], $rows);
        $stamp = (new \DateTimeImmutable('now', new \DateTimeZone(UtcTime::INDIA)))->format('Ymd-His');
        $suffix = $module === 'bonus_calc' ? '-' . $filters['financialYear'] . ($filters['month'] !== null ? '-m' . $filters['month'] : '') : '';
        $filename = str_replace('_', '-', $module) . $suffix . '-export-' . $stamp . '.csv';
        $storedPath = $this->store($content, false);
        try {
            $id = $this->records->insert([
                'direction' => 'export',
                'module' => $module,
                'file_name' => $filename,
                'stored_path' => $storedPath,
                'error_file_path' => null,
                'total_rows' => count($rows),
                'created_count' => 0,
                'updated_count' => 0,
                'failed_count' => 0,
                'status' => 'completed',
                'filters_json' => array_filter($filters, static fn ($v): bool => $v !== null) === [] ? null
                    : json_encode(array_filter($filters, static fn ($v): bool => $v !== null), JSON_THROW_ON_ERROR),
                'performed_by' => (int) $actor['id'],
                'created_at' => UtcTime::now(),
            ]);
        } catch (\Throwable $e) {
            @unlink(self::storageRoot() . '/' . $storedPath);
            throw $e;
        }
        ExportAudit::record('data_transfer_' . $module, $filename, count($rows), ['transferId' => $id]);

        return ['filename' => $filename, 'content' => $content, 'transferId' => $id, 'rows' => count($rows)];
    }

    /** @param array<string, mixed> $query */
    public function history(array $query): array
    {
        $direction = self::text($query['direction'] ?? null);
        if ($direction !== null && !in_array($direction, ['import', 'export'], true)) {
            throw HttpException::validation(['direction' => 'Use import or export.']);
        }
        $module = self::text($query['module'] ?? null);
        if ($module !== null && !DataTransferModules::exists($module)) {
            throw HttpException::validation(['module' => 'Unknown module.']);
        }
        $search = self::text($query['search'] ?? null);
        $search = $search === null ? null : mb_substr($search, 0, 100);
        $page = max(1, (int) (self::text($query['page'] ?? null) ?? 1));
        $perPage = (int) (self::text($query['per_page'] ?? $query['perPage'] ?? null) ?? 20);
        $perPage = min(100, max(1, $perPage));
        $result = $this->records->history(['direction' => $direction, 'module' => $module, 'search' => $search], $perPage, ($page - 1) * $perPage);

        return [
            'items' => array_map($this->present(...), $result['rows']),
            'total' => $result['total'],
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => (int) max(1, ceil($result['total'] / $perPage)),
        ];
    }

    /** @return array{filename: string, content: string} */
    public function download(int $id, string $type): array
    {
        $transfer = $this->records->find($id) ?? throw HttpException::notFound('Import / export not found.');
        if (!in_array($type, ['file', 'errors'], true)) {
            throw HttpException::validation(['type' => 'Use file or errors.']);
        }
        $relative = $type === 'errors' ? $transfer['error_file_path'] : $transfer['stored_path'];
        if (!is_string($relative) || $relative === '') {
            throw HttpException::notFound($type === 'errors' ? 'This import has no error file.' : 'This file is not stored.');
        }
        $content = $this->readStored($relative);
        $base = preg_replace('/\.csv$/i', '', (string) $transfer['file_name']) ?: 'data-transfer';
        $filename = $type === 'errors' ? "{$base}-errors.csv" : (str_ends_with(strtolower((string) $transfer['file_name']), '.csv') ? (string) $transfer['file_name'] : "{$base}.csv");
        ExportAudit::record('data_transfer_download', $filename, max(0, substr_count($content, "\n") - 1), ['transferId' => $id, 'type' => $type]);

        return ['filename' => $filename, 'content' => $content];
    }

    /**
     * Read an upload ($_FILES entry).
     *
     * @param array<string, mixed> $upload
     * @return array{name: string, content: string}
     */
    public static function readUpload(array $upload): array
    {
        if (!isset($upload['error']) || is_array($upload['error'])) {
            throw HttpException::validation(['file' => 'Choose a CSV file.']);
        }
        $error = (int) $upload['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw HttpException::validation(['file' => 'The file is larger than the server allows (limit ' . ini_get('upload_max_filesize') . ').']);
        }
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw HttpException::validation(['file' => 'Choose a CSV file.']);
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) $upload['tmp_name'])) {
            throw HttpException::validation(['file' => 'The file could not be uploaded. Try again.']);
        }
        $name = (string) ($upload['name'] ?? 'import.csv');
        if ((int) ($upload['size'] ?? 0) > self::MAX_BYTES) {
            throw HttpException::validation(['file' => 'The file is larger than 5 MB.']);
        }
        $content = file_get_contents((string) $upload['tmp_name']);
        if ($content === false) {
            throw HttpException::validation(['file' => 'The file could not be read.']);
        }

        return self::checkFile($name, $content);
    }

    /** @return array{name: string, content: string} */
    public static function checkFile(string $name, string $content): array
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, ['csv', 'txt'], true)) {
            throw HttpException::validation(['file' => 'Only .csv files can be imported. In Excel use Save As > CSV UTF-8.']);
        }
        if (trim(str_replace(DataTransferCsv::BOM, '', $content)) === '') {
            throw HttpException::validation(['file' => 'The file is empty.']);
        }
        if (strlen($content) > self::MAX_BYTES) {
            throw HttpException::validation(['file' => 'The file is larger than 5 MB.']);
        }
        if (str_starts_with($content, "PK\x03\x04") || str_contains(substr($content, 0, 1024), "\0")) {
            throw HttpException::validation(['file' => 'This is not a CSV file. In Excel use Save As > CSV UTF-8.']);
        }

        return ['name' => $name, 'content' => $content];
    }

    // ---- internals ------------------------------------------------------------

    /**
     * @return array{columns: array<string, int>, rows: list<array{line: int, values: array<string, string>, cells: list<string>}>, warnings: list<string>, header: list<string>}
     */
    private function read(string $module, string $content): array
    {
        if (!mb_check_encoding($content, 'UTF-8')) {
            // Excel "CSV (Comma delimited)" is saved in the Windows code page, not UTF-8.
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $parsed = DataTransferCsv::parse($content);
        if ($parsed['unterminatedQuote']) {
            throw HttpException::validation(['file' => 'The file has a quote (") that is never closed.']);
        }
        if ($parsed['header'] === []) {
            throw HttpException::validation(['file' => 'The file is empty.']);
        }
        $importColumns = DataTransferModules::importColumns($module);
        $allColumns = DataTransferModules::definition($module)['columns'];
        $required = DataTransferModules::definition($module)['required'];
        $index = [];
        $warnings = [];
        foreach ($parsed['header'] as $position => $header) {
            $key = DataTransferCsv::headerKey($header);
            if ($key === '') {
                continue;
            }
            if (isset($index[$key])) {
                throw HttpException::validation(['file' => "Duplicate column: {$header}."]);
            }
            if (in_array($key, $importColumns, true)) {
                $index[$key] = $position;
            } elseif (!in_array($key, $allColumns, true) && !in_array($key, ['errors', 'line'], true)) {
                $warnings[] = "Column \"{$header}\" is not used and was ignored.";
            }
        }
        $missing = array_values(array_filter($required, static fn (string $c): bool => !isset($index[$c])));
        if ($module === 'headquarters' && !isset($index['state_code']) && !isset($index['state_name'])) {
            $missing[] = 'state_code or state_name';
        }
        if ($missing !== []) {
            throw HttpException::validation(['file' => 'Missing columns: ' . implode(', ', $missing) . '. Download the sample CSV for the exact headers.']);
        }
        if ($parsed['rows'] === []) {
            throw HttpException::validation(['file' => 'The file has a header row but no data rows.']);
        }
        if (count($parsed['rows']) > self::MAX_ROWS) {
            throw HttpException::validation(['file' => 'A file can contain up to ' . self::MAX_ROWS . ' data rows. This file has ' . count($parsed['rows']) . '.']);
        }
        $rows = [];
        foreach ($parsed['rows'] as $row) {
            $values = [];
            foreach ($importColumns as $column) {
                $values[$column] = isset($index[$column]) ? (string) ($row['cells'][$index[$column]] ?? '') : '';
            }
            if (isset($values['email'])) {
                $values['email'] = mb_strtolower($values['email']);
            }
            $rows[] = ['line' => $row['line'], 'values' => $values, 'cells' => $row['cells']];
        }

        return ['columns' => $index, 'rows' => $rows, 'warnings' => $warnings, 'header' => $parsed['header']];
    }

    /**
     * @param array{financialYear: ?string, month: ?int} $options
     * @param array<string, mixed> $actor
     * @return array{rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, failedLines: array<int, list<string>>, total: int, created: int, updated: int, unchanged: int, failed: int, appLogins: int}
     */
    private function run(string $module, array $sheet, array $options, array $actor, bool $apply): array
    {
        $definition = DataTransferModules::definition($module);
        $pdo = Database::connection();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        $summary = ['rows' => [], 'errors' => [], 'failedLines' => [], 'total' => count($sheet['rows']), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'failed' => 0, 'appLogins' => 0];
        $seen = [];
        try {
            foreach ($sheet['rows'] as $row) {
                $line = (int) $row['line'];
                $values = $row['values'];
                $errors = [];
                foreach ($definition['required'] as $column) {
                    if (($values[$column] ?? '') === '') {
                        $errors[] = [$column, 'This field is required.'];
                    }
                }
                if ($errors === []) {
                    $key = DataTransferModules::rowKey($module, $values);
                    if ($key !== null && isset($seen[$key])) {
                        $errors[] = [$definition['key'][0], 'The same record is already on row ' . $seen[$key] . ' of this file.'];
                    } elseif ($key !== null) {
                        $seen[$key] = $line;
                    }
                }
                $outcome = null;
                if ($errors === []) {
                    $pdo->exec('SAVEPOINT data_transfer_row');
                    try {
                        $outcome = $this->modules->apply($module, $values, $actor, $options, $apply);
                        $pdo->exec('RELEASE SAVEPOINT data_transfer_row');
                    } catch (HttpException $e) {
                        $pdo->exec('ROLLBACK TO SAVEPOINT data_transfer_row');
                        $fields = $e->details['fields'] ?? [];
                        if (!is_array($fields) || $fields === []) {
                            $errors[] = ['record', $e->getMessage()];
                        } else {
                            foreach ($fields as $field => $message) {
                                $errors[] = [DataTransferModules::column($module, (string) $field), (string) $message];
                            }
                        }
                    } catch (\PDOException $e) {
                        $pdo->exec('ROLLBACK TO SAVEPOINT data_transfer_row');
                        error_log('[data-transfer] ' . $module . ' row ' . $line . ': ' . $e->getMessage());
                        $errors[] = ['record', 'The database rejected this row. Check the codes it refers to.'];
                    }
                }
                if ($errors !== []) {
                    $summary['failed']++;
                    $summary['failedLines'][$line] = array_map(static fn (array $e): string => "{$e[0]}: {$e[1]}", $errors);
                    foreach ($errors as [$field, $message]) {
                        $summary['errors'][] = ['row' => $line, 'field' => $field, 'message' => $message, 'data' => $values];
                    }
                    $summary['rows'][] = ['row' => $line, 'action' => 'error', 'label' => self::rowLabel($values), 'data' => $values,
                        'messages' => $summary['failedLines'][$line]];
                    continue;
                }
                $summary[$outcome['action']]++;
                if (!empty($outcome['appLogin'])) {
                    $summary['appLogins']++;
                }
                $summary['rows'][] = ['row' => $line, 'action' => self::actionName($outcome['action']), 'label' => $outcome['label'], 'data' => $values, 'messages' => []];
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if ($ownTransaction) {
            $apply ? $pdo->commit() : $pdo->rollBack();
        } elseif (!$apply) {
            throw new \LogicException('A preview must run in its own transaction.');
        }

        return $summary;
    }

    private static function actionName(string $action): string
    {
        return ['created' => 'create', 'updated' => 'update', 'unchanged' => 'unchanged'][$action] ?? $action;
    }

    /** @param array<string, string> $values */
    private static function rowLabel(array $values): string
    {
        foreach (['name', 'first_name', 'code', 'employee_code', 'sku', 'email'] as $column) {
            if (($values[$column] ?? '') !== '') {
                return $values[$column];
            }
        }

        return '';
    }

    /** Error CSV: the module columns as uploaded, then the row number and the errors. */
    private function errorCsv(array $columns, array $sheet, array $result): string
    {
        $rows = [];
        foreach ($sheet['rows'] as $row) {
            $messages = $result['failedLines'][(int) $row['line']] ?? null;
            if ($messages === null) {
                continue;
            }
            $out = [];
            foreach ($columns as $column) {
                $out[] = isset($sheet['columns'][$column]) ? (string) ($row['cells'][$sheet['columns'][$column]] ?? '') : '';
            }
            $out[] = (string) $row['line'];
            $out[] = implode('; ', $messages);
            $rows[] = $out;
        }

        return DataTransferCsv::document([...$columns, 'line', 'errors'], $rows);
    }

    /** Write a file under storage/data-transfers/YYYY/MM/ with a random name; returns the relative path. */
    private function store(string $content, bool $errors): string
    {
        $folder = gmdate('Y') . '/' . gmdate('m');
        $directory = self::storageRoot() . '/' . $folder;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the data transfer folder.');
        }
        $relative = $folder . '/' . bin2hex(random_bytes(16)) . ($errors ? '-errors' : '') . '.csv';
        if (file_put_contents(self::storageRoot() . '/' . $relative, $content, LOCK_EX) !== strlen($content)) {
            throw new \RuntimeException('Could not store the data transfer file.');
        }

        return $relative;
    }

    private function readStored(string $relative): string
    {
        if (preg_match(self::STORED_PATH, $relative) !== 1) {
            throw HttpException::notFound('This file is not stored.');
        }
        $path = self::storageRoot() . '/' . $relative;
        $content = is_file($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw HttpException::notFound('This file is no longer stored.');
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{financialYear: ?string, month: ?int, salesEmployeeId: ?int, stockistId: ?int}
     */
    private function exportFilters(string $module, array $input): array
    {
        $filters = ['financialYear' => null, 'month' => null, 'salesEmployeeId' => null, 'stockistId' => null];
        if ($module !== 'bonus_calc') {
            return $filters;
        }
        $errors = [];
        $yearRaw = self::text($input['financialYear'] ?? $input['financial_year'] ?? null);
        $filters['financialYear'] = $yearRaw === null ? null : DataTransferModules::financialYear($yearRaw);
        if ($filters['financialYear'] === null) {
            $errors['financialYear'] = 'Choose a financial year such as 2026-27.';
        }
        $monthRaw = self::text($input['month'] ?? null);
        if ($monthRaw !== null) {
            $filters['month'] = DataTransferModules::month($monthRaw);
            if ($filters['month'] === null) {
                $errors['month'] = 'Choose a month 1-12.';
            }
        }
        foreach (['salesEmployeeId' => ['sales_employee_id', 'Choose an employee.'], 'stockistId' => ['stockist_id', 'Choose a stockist.']] as $field => [$snake, $message]) {
            $raw = self::text($input[$field] ?? $input[$snake] ?? null);
            if ($raw !== null) {
                $filters[$field] = Input::id($raw);
                if ($filters[$field] === null) {
                    $errors[$field] = $message;
                }
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return $filters;
    }

    /** @param array<string, mixed> $input @return array{financialYear: ?string, month: ?int} */
    private static function options(array $input): array
    {
        $errors = [];
        $year = self::text($input['financialYear'] ?? $input['financial_year'] ?? null);
        $month = self::text($input['month'] ?? null);
        $out = ['financialYear' => null, 'month' => null];
        if ($year !== null) {
            $out['financialYear'] = DataTransferModules::financialYear($year);
            if ($out['financialYear'] === null) {
                $errors['financialYear'] = 'Choose a financial year such as 2026-27.';
            }
        }
        if ($month !== null) {
            $out['month'] = DataTransferModules::month($month);
            if ($out['month'] === null) {
                $errors['month'] = 'Choose a month 1-12.';
            }
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return $out;
    }

    private static function text(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    public static function cleanFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^\pL\pN ._()-]+/u', '_', $base) ?? 'import.csv';
        $base = ltrim($base, '.');

        return mb_substr($base === '' ? 'import.csv' : $base, 0, 200);
    }

    /** @param array<string, mixed> $row */
    private function present(array $row): array
    {
        $id = (int) $row['id'];
        $hasFile = is_string($row['stored_path']) && $row['stored_path'] !== '' && preg_match(self::STORED_PATH, $row['stored_path']) === 1
            && is_file(self::storageRoot() . '/' . $row['stored_path']);
        $hasErrorFile = is_string($row['error_file_path']) && $row['error_file_path'] !== '' && preg_match(self::STORED_PATH, $row['error_file_path']) === 1
            && is_file(self::storageRoot() . '/' . $row['error_file_path']);
        $module = (string) $row['module'];

        return [
            'id' => $id,
            'direction' => $row['direction'],
            'module' => $module,
            'moduleLabel' => DataTransferModules::exists($module) ? DataTransferModules::definition($module)['label'] : $module,
            'fileName' => $row['file_name'],
            'status' => $row['status'],
            'totalRows' => (int) $row['total_rows'],
            'createdCount' => (int) $row['created_count'],
            'updatedCount' => (int) $row['updated_count'],
            'failedCount' => (int) $row['failed_count'],
            'filters' => $row['filters_json'] === null ? null : json_decode((string) $row['filters_json'], true),
            'performedBy' => $row['performed_by'] === null ? null : ['id' => (int) $row['performed_by'], 'name' => $row['performer_name']],
            'createdAt' => UtcTime::iso($row['created_at']),
            'hasFile' => $hasFile,
            'hasErrorFile' => $hasErrorFile,
            'downloadUrl' => $hasFile ? "/api/data-transfers/{$id}/download" : null,
            'errorDownloadUrl' => $hasErrorFile ? "/api/data-transfers/{$id}/download?type=errors" : null,
        ];
    }
}
