<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\DataTransferModules;
use App\Services\DataTransferService;
use App\Services\Input;
use App\Utils\HttpException;
use App\Utils\JsonResponse;
use App\Utils\Request;

/**
 * Import & Export (Super Admin and Admin): module list, sample CSVs, import
 * preview / commit, export, unified history and stored-file downloads.
 */
final class DataTransferController
{
    public function modules(Request $request): void
    {
        JsonResponse::success((new DataTransferService())->modules());
    }

    public function sample(Request $request): void
    {
        self::csv((new DataTransferService())->sample(self::module($request)));
    }

    public function preview(Request $request): void
    {
        $module = self::module($request);
        [$file, $options] = self::upload($request);
        JsonResponse::success(['preview' => (new DataTransferService())->preview($module, $file, $options, $request->user)]);
    }

    public function commit(Request $request): void
    {
        $module = self::module($request);
        [$file, $options] = self::upload($request);
        JsonResponse::success(['import' => (new DataTransferService())->commit($module, $file, $options, $request->user)], 201);
    }

    /** Streams the CSV; the history id is in the X-Transfer-Id header. */
    public function export(Request $request): void
    {
        $module = self::module($request);
        $input = $_GET;
        $contentType = strtolower($request->header('Content-Type') ?? '');
        if (str_starts_with($contentType, 'application/json')) {
            $input = $request->json() + $input;
        } elseif ($_POST !== []) {
            $input = $_POST + $input;
        }
        $file = (new DataTransferService())->export($module, $input, $request->user);
        self::csv($file, ['X-Transfer-Id' => (string) $file['transferId'], 'X-Row-Count' => (string) $file['rows']]);
    }

    public function history(Request $request): void
    {
        JsonResponse::success((new DataTransferService())->history($_GET));
    }

    public function download(Request $request): void
    {
        $id = Input::pathId($request->params, 'Import / export not found.');
        $type = $request->query('type');
        $type = is_string($type) && $type !== '' ? $type : 'file';
        $file = (new DataTransferService())->download($id, $type);
        self::csv($file, ['X-Transfer-Id' => (string) $id]);
    }

    private static function module(Request $request): string
    {
        $module = (string) ($request->params['module'] ?? '');
        if (!DataTransferModules::exists($module)) {
            throw HttpException::notFound('Unknown import / export module.');
        }

        return $module;
    }

    /**
     * The CSV comes as multipart/form-data (field "file", recommended) or as JSON
     * { "csv": "...", "fileName": "..." } (small files; the JSON body limit is 64 KB).
     * Options (financialYear, month) come from the same form / JSON body or the query string.
     *
     * @return array{0: array{name: string, content: string}, 1: array<string, mixed>}
     */
    private static function upload(Request $request): array
    {
        $upload = $_FILES['file'] ?? null;
        if (is_array($upload)) {
            return [DataTransferService::readUpload($upload), $_POST + $_GET];
        }
        $contentType = strtolower($request->header('Content-Type') ?? '');
        if (str_starts_with($contentType, 'application/json')) {
            $body = $request->json();
            $csv = $body['csv'] ?? null;
            if (!is_string($csv) || $csv === '') {
                throw HttpException::validation(['file' => 'Choose a CSV file.']);
            }
            $name = is_string($body['fileName'] ?? null) && $body['fileName'] !== '' ? $body['fileName'] : 'import.csv';

            return [DataTransferService::checkFile($name, $csv), $body + $_GET];
        }

        throw HttpException::validation(['file' => 'Choose a CSV file.']);
    }

    /**
     * @param array{filename: string, content: string} $file
     * @param array<string, string> $headers
     */
    private static function csv(array $file, array $headers = []): void
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file['filename']) ?: 'download.csv';
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . strlen($file['content']));
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('Access-Control-Expose-Headers: Content-Disposition, X-Transfer-Id, X-Row-Count');
            foreach ($headers as $header => $value) {
                header($header . ': ' . $value);
            }
        }
        echo $file['content'];
    }
}
