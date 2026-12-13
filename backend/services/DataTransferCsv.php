<?php

declare(strict_types=1);

namespace App\Services;

/**
 * CSV reading and writing for Import & Export (data transfers).
 *
 * Writing: UTF-8 BOM first, CRLF lines, RFC 4180 quoting. Every cell that starts
 * with =, +, -, @, a tab or a carriage return gets a leading apostrophe so
 * Excel never runs it as a formula (no module exports negative numbers). A cell
 * of 6+ digits only (phone, pincode) gets a leading tab inside quotes so Excel
 * keeps it as text.
 *
 * Reading: the BOM is dropped, CRLF / LF / CR all end a line, a header line
 * with ";" and no "," is read as semicolon-separated (Excel in some locales),
 * cells are trimmed, and the apostrophe added on export is removed again, so an
 * exported file can be imported back unchanged.
 */
final class DataTransferCsv
{
    public const BOM = "\xEF\xBB\xBF";

    public static function safeCell(mixed $value): string
    {
        $text = $value === null ? '' : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        if ($text === '') {
            return '';
        }
        if (preg_match('/^[=+\-@\t\r]/', $text) === 1) {
            return "'" . $text;
        }

        return $text;
    }

    /** @param list<mixed> $cells */
    public static function line(array $cells): string
    {
        return implode(',', array_map(static function (mixed $value): string {
            $text = self::safeCell($value);
            if (preg_match('/^[0-9]{6,}$/', $text) === 1) {
                $text = "\t" . $text;
            }
            if (preg_match('/[",\r\n]/', $text) === 1 || $text !== trim($text)) {
                return '"' . str_replace('"', '""', $text) . '"';
            }

            return $text;
        }, $cells)) . "\r\n";
    }

    /**
     * @param list<string> $header
     * @param list<list<mixed>> $rows
     */
    public static function document(array $header, array $rows): string
    {
        $out = self::BOM . self::line($header);
        foreach ($rows as $row) {
            $out .= self::line($row);
        }

        return $out;
    }

    /**
     * @return array{header: list<string>, rows: list<array{line: int, cells: list<string>}>, unterminatedQuote: bool}
     */
    public static function parse(string $text): array
    {
        if (str_starts_with($text, self::BOM)) {
            $text = substr($text, 3);
        }
        $firstLine = strtok($text, "\r\n");
        $delimiter = ($firstLine !== false && !str_contains($firstLine, ',') && str_contains($firstLine, ';')) ? ';' : ',';

        $records = [];
        $row = [];
        $cell = '';
        $inQuotes = false;
        $line = 1;
        $rowLine = 1;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($inQuotes) {
                if ($char === '"') {
                    if ($i + 1 < $length && $text[$i + 1] === '"') {
                        $cell .= '"';
                        $i++;
                    } else {
                        $inQuotes = false;
                    }
                } else {
                    if ($char === "\n" || ($char === "\r" && ($text[$i + 1] ?? '') !== "\n")) {
                        $line++;
                    }
                    $cell .= $char;
                }
                continue;
            }
            if ($char === '"') {
                $inQuotes = true;
            } elseif ($char === $delimiter) {
                $row[] = $cell;
                $cell = '';
            } elseif ($char === "\r" || $char === "\n") {
                if ($char === "\r" && $i + 1 < $length && $text[$i + 1] === "\n") {
                    $i++;
                }
                $row[] = $cell;
                $records[] = ['line' => $rowLine, 'cells' => $row];
                $row = [];
                $cell = '';
                $line++;
                $rowLine = $line;
            } else {
                $cell .= $char;
            }
        }
        if ($cell !== '' || $row !== []) {
            $row[] = $cell;
            $records[] = ['line' => $rowLine, 'cells' => $row];
        }

        $records = array_values(array_filter(
            array_map(static fn (array $r): array => ['line' => $r['line'], 'cells' => array_map([self::class, 'cleanCell'], $r['cells'])], $records),
            static fn (array $r): bool => implode('', $r['cells']) !== '',
        ));
        if ($records === []) {
            return ['header' => [], 'rows' => [], 'unterminatedQuote' => $inQuotes];
        }
        $header = array_shift($records);

        return ['header' => $header['cells'], 'rows' => $records, 'unterminatedQuote' => $inQuotes];
    }

    /** Trim, and undo the formula-safety apostrophe written on export. */
    public static function cleanCell(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\'[=+\-@\t\r]/', $value) === 1) {
            $value = trim(substr($value, 1));
        }

        return $value;
    }

    /** Header name as a column key: "Employee Code" and "employee_code" both become employee_code. */
    public static function headerKey(string $header): string
    {
        $key = mb_strtolower(trim($header));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;

        return trim($key, '_');
    }
}
