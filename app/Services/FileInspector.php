<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;
use XMLReader;
use ZipArchive;

/** Comprueba el contenido real de un archivo y crea su perfil técnico. No ejecuta fórmulas ni macros. */
final class FileInspector
{
    public const FORMATS = ['csv', 'xls', 'xlsx', 'json', 'xml', 'sql'];
    public const MAX_COLUMNS = 1000;
    private const MAX_ENTRIES = 2000;
    private const MAX_UNZIPPED = 300 * 1024 * 1024;
    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** @return array{mime: string, rows: int, columns: int, headers: list<string>, profile: array<string, mixed>} */
    public static function inspect(string $path, string $format, ?string $delimiter = null): array
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return match ($format) {
            'csv' => self::csv($path, $mime, $delimiter),
            'xls' => self::xls($path, $mime),
            'xlsx' => self::xlsx($path, $mime),
            'json', 'xml', 'sql' => self::structured($path, $format, $mime),
            default => throw self::error('type'),
        };
    }

    /** JSON, XML y SQL los lee Python, que nunca ejecuta su contenido. */
    private static function structured(string $path, string $format, string $mime): array
    {
        $accepted = str_starts_with($mime, 'text/') || in_array($mime, [
            'application/json', 'application/x-ndjson', 'application/xml', 'application/sql', 'application/x-sql',
        ], true);
        if (!$accepted || in_array($mime, ['text/html', 'text/x-php', 'text/rtf'], true)) {
            throw self::error('content');
        }
        try {
            return PythonRunner::run(0, ['operation' => 'inspect', 'input' => $path, 'format' => $format], static function (array $manifest) use ($format): array {
                $headers = $manifest['headers'] ?? null;
                if (!is_array($headers) || count($headers) !== $manifest['columns'] || $headers !== array_filter($headers, 'is_string')
                    || !is_string($manifest['table'] ?? null) || !is_int($manifest['tables'] ?? null)) {
                    throw PythonRunner::error('internal');
                }
                self::assertRows($manifest['rows']);
                self::assertColumns($manifest['columns']);

                return [
                    'mime' => ['json' => 'application/json', 'xml' => 'application/xml', 'sql' => 'application/sql'][$format],
                    'rows' => $manifest['rows'],
                    'columns' => $manifest['columns'],
                    'headers' => array_map(static fn (string $value): string => self::text($value, true), $headers),
                    'profile' => ['table' => self::text($manifest['table'], true), 'tables' => $manifest['tables']],
                ];
            });
        } catch (ImportException $exception) {
            $code = $exception->errorCode();
            throw in_array($code, ['content', 'no_table', 'empty', 'too_large', 'python', 'timeout', 'rows', 'columns'], true)
                ? self::error($code, [
                    'max' => $code === 'columns' ? self::MAX_COLUMNS : number_format((int) Config::get('app.max_import_rows'), 0, ',', '.'),
                ]) : self::error('internal');
        }
    }

    private static function csv(string $path, string $mime, ?string $delimiter): array
    {
        $isText = str_starts_with($mime, 'text/') || $mime === 'application/csv';
        if (!$isText || in_array($mime, ['text/html', 'text/xml', 'text/x-php', 'text/rtf'], true)) {
            throw self::error('content');
        }

        $file = fopen($path, 'rb');
        if ($file === false) {
            throw self::error('unreadable');
        }
        try {
            $utf8 = true;
            $sample = '';
            while (($line = fgets($file)) !== false) {
                if (str_contains($line, "\0")) {
                    throw self::error('encoding');
                }
                $utf8 = $utf8 && mb_check_encoding($line, 'UTF-8');
                if ($sample === '' && trim($line, "\xEF\xBB\xBF \t\r\n") !== '') {
                    $sample = $line;
                }
            }

            rewind($file);
            if (fread($file, 3) !== "\xEF\xBB\xBF") {
                rewind($file);
            }
            $delimiter ??= self::delimiter($sample);
            $headers = null;
            $rows = 0;
            $columns = 0;
            while (($record = fgetcsv($file, null, $delimiter, '"', '')) !== false) {
                if ($record === [null]) {
                    continue;
                }
                $columns = max($columns, count($record));
                self::assertColumns($columns);
                if ($headers === null) {
                    $headers = array_map(
                        static fn (?string $value): string => self::text((string) $value, $utf8),
                        $record,
                    );
                    continue;
                }
                self::assertRows(++$rows);
            }
        } finally {
            fclose($file);
        }
        if ($headers === null || $rows === 0) {
            throw self::error('empty');
        }

        return [
            'mime' => 'text/csv',
            'rows' => $rows,
            'columns' => $columns,
            'headers' => $headers,
            'profile' => ['delimiter' => $delimiter, 'encoding' => $utf8 ? 'UTF-8' : 'Windows-1252'],
        ];
    }

    private static function delimiter(string $line): string
    {
        $best = ',';
        $most = 1;
        foreach ([',', ';', "\t", '|'] as $delimiter) {
            $count = count(str_getcsv($line, $delimiter, '"', ''));
            if ($count > $most) {
                [$best, $most] = [$delimiter, $count];
            }
        }

        return $best;
    }

    private static function xls(string $path, string $mime): array
    {
        if (self::startsWith($path, "PK\x03\x04")) {
            throw self::error('is_xlsx');
        }
        if (!self::startsWith($path, XlsReader::SIGNATURE)) {
            throw self::error(str_starts_with($mime, 'text/') ? 'xls_text' : 'content');
        }
        $sheets = XlsReader::sheets($path, (int) Config::get('app.max_import_sheets'));
        $profile = [];
        $main = null;
        foreach ($sheets as $sheet) {
            $name = self::text($sheet['name'], true);
            $profile[] = ['name' => $name, 'rows' => max(0, $sheet['rows'] - 1), 'columns' => $sheet['columns']];
            if ($main === null && $sheet['rows'] > 1) {
                $main = $sheet;
            }
        }
        if ($main === null) {
            throw self::error('empty');
        }

        return self::combined($path, 'xls', $profile, [
            'mime' => 'application/vnd.ms-excel',
            'rows' => $main['rows'] - 1,
            'columns' => $main['columns'],
            'headers' => array_map(static fn (string $value): string => self::text($value, true), $main['headers']),
            'profile' => ['sheets' => $profile],
        ]);
    }

    private static function startsWith(string $path, string $signature): bool
    {
        return file_get_contents($path, false, null, 0, strlen($signature)) === $signature;
    }

    private static function xlsx(string $path, string $mime): array
    {
        if (self::startsWith($path, XlsReader::SIGNATURE)) {
            throw self::error('is_xls');
        }
        if (!in_array($mime, [self::XLSX_MIME, 'application/zip', 'application/octet-stream'], true)) {
            throw self::error('content');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw self::error('content');
        }
        try {
            self::assertSafeZip($zip);
            $sheets = self::sheets($zip, $path);
        } finally {
            $zip->close();
        }
        $maximum = (int) Config::get('app.max_import_sheets');
        if ($sheets === []) {
            throw self::error('content');
        }
        if (count($sheets) > $maximum) {
            throw self::error('sheets', ['max' => $maximum]);
        }

        $total = 0;
        $profile = [];
        $main = null;
        foreach ($sheets as [$name, $entry]) {
            $sheet = self::sheet($path, $entry, $total);
            $profile[] = ['name' => $name, 'rows' => max(0, $sheet['rows'] - 1), 'columns' => $sheet['columns']];
            if ($main === null && $sheet['rows'] > 1) {
                $main = $sheet;
            }
        }
        if ($main === null) {
            throw self::error('empty');
        }

        return self::combined($path, 'xlsx', $profile, [
            'mime' => self::XLSX_MIME,
            'rows' => $main['rows'] - 1,
            'columns' => $main['columns'],
            'headers' => self::headers($path, $main['first']),
            'profile' => ['sheets' => $profile],
        ]);
    }

    /**
     * Un Excel con varias hojas con datos se usa como una sola tabla: Python apila las hojas, con una primera
     * columna «Hoja» que dice de dónde viene cada fila. «combined» en el perfil indica cuántas hojas se juntaron.
     * Con una sola hoja con datos, el resultado de PHP ya es el correcto.
     *
     * @param list<array{name: string, rows: int, columns: int}> $sheets
     */
    private static function combined(string $path, string $format, array $sheets, array $single): array
    {
        $count = count(array_filter($sheets, static fn (array $sheet): bool => $sheet['rows'] > 0));
        if ($count < 2) {
            return $single;
        }
        try {
            return PythonRunner::run(0, ['operation' => 'inspect', 'input' => $path, 'format' => $format, 'combine_sheets' => true],
                static function (array $manifest) use ($single, $count): array {
                    $headers = $manifest['headers'] ?? null;
                    if (!is_array($headers) || count($headers) !== $manifest['columns'] || $headers !== array_filter($headers, 'is_string')) {
                        throw PythonRunner::error('internal');
                    }
                    self::assertRows($manifest['rows']);
                    self::assertColumns($manifest['columns']);

                    return [
                        'rows' => $manifest['rows'],
                        'columns' => $manifest['columns'],
                        'headers' => array_map(static fn (string $value): string => self::text($value, true), $headers),
                        'profile' => $single['profile'] + ['combined' => $count],
                    ] + $single;
                });
        } catch (ImportException $exception) {
            $code = $exception->errorCode();
            throw in_array($code, ['content', 'empty', 'too_large', 'python', 'timeout', 'rows', 'columns', 'library'], true)
                ? self::error($code === 'library' ? 'python' : $code, [
                    'max' => $code === 'columns' ? self::MAX_COLUMNS : number_format((int) Config::get('app.max_import_rows'), 0, ',', '.'),
                ]) : self::error('internal');
        }
    }

    private static function assertSafeZip(ZipArchive $zip): void
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw self::error('too_large');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if ($entry === false || ($size += $entry['size']) > self::MAX_UNZIPPED) {
                throw self::error('too_large');
            }
            if (str_contains(strtolower($entry['name']), 'vbaproject')) {
                throw self::error('macros');
            }
        }
        if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
            throw self::error('content');
        }
    }

    /** @return list<array{string, string}> Nombre y archivo de cada hoja. */
    private static function sheets(ZipArchive $zip, string $path): array
    {
        $targets = [];
        self::read($path, 'xl/_rels/workbook.xml.rels', static function (XMLReader $xml) use (&$targets): void {
            if ($xml->localName === 'Relationship') {
                $target = (string) $xml->getAttribute('Target');
                $targets[(string) $xml->getAttribute('Id')] = str_starts_with($target, '/')
                    ? ltrim($target, '/') : 'xl/' . $target;
            }
        });
        $sheets = [];
        self::read($path, 'xl/workbook.xml', static function (XMLReader $xml) use (&$sheets, $targets, $zip): void {
            if ($xml->localName !== 'sheet') {
                return;
            }
            $id = '';
            while ($xml->moveToNextAttribute()) {
                if ($xml->localName === 'id') {
                    $id = $xml->value;
                }
            }
            $xml->moveToElement();
            $entry = $targets[$id] ?? '';
            // Las hojas de gráfico no contienen datos.
            if (preg_match('#\Axl/worksheets/[^/]+\.xml\z#', $entry) && $zip->locateName($entry) !== false) {
                $sheets[] = [(string) $xml->getAttribute('name'), $entry];
            }
        });

        return $sheets;
    }

    /** Filas con contenido, columnas y celdas de la primera fila. */
    private static function sheet(string $path, string $entry, int &$total): array
    {
        $rows = 0;
        $columns = 0;
        $first = [];
        $hasContent = false;
        $position = 0;
        $cell = null;
        self::read($path, $entry, static function (XMLReader $xml) use (
            &$rows, &$columns, &$first, &$hasContent, &$position, &$cell, &$total
        ): void {
            if ($xml->localName === 'row') {
                $hasContent = false;
                $position = 0;
            } elseif ($xml->localName === 'c') {
                $position = self::column((string) $xml->getAttribute('r')) ?: $position + 1;
                $cell = [$position, (string) $xml->getAttribute('t')];
            } elseif (($xml->localName === 'v' || $xml->localName === 't') && $cell !== null) {
                $text = self::innerText($xml);
                if ($text === '') {
                    return;
                }
                if (!$hasContent) {
                    $hasContent = true;
                    $rows++;
                    self::assertRows(++$total);
                }
                $columns = max($columns, $cell[0]);
                self::assertColumns($columns);
                if ($rows === 1) {
                    $first[$cell[0]] = [$cell[1], ($first[$cell[0]][1] ?? '') . $text];
                }
            }
        });

        return ['rows' => $rows, 'columns' => $columns, 'first' => $first];
    }

    /** @return list<string> */
    private static function headers(string $path, array $cells): array
    {
        $wanted = [];
        foreach ($cells as [$type, $text]) {
            if ($type === 's') {
                $wanted[(int) $text] = '';
            }
        }
        if ($wanted !== []) {
            $index = -1;
            $phonetic = null;
            self::read($path, 'xl/sharedStrings.xml', static function (XMLReader $xml) use (&$wanted, &$index, &$phonetic): void {
                if ($phonetic !== null && $xml->depth <= $phonetic) {
                    $phonetic = null;
                }
                if ($xml->localName === 'si') {
                    $index++;
                } elseif ($xml->localName === 'rPh') {
                    $phonetic = $xml->depth;
                } elseif ($xml->localName === 't' && $phonetic === null && isset($wanted[$index])) {
                    $wanted[$index] .= self::innerText($xml);
                }
            });
        }
        $headers = [];
        foreach (range(1, max([1, ...array_keys($cells)])) as $column) {
            [$type, $text] = $cells[$column] ?? ['', ''];
            $headers[] = self::text($type === 's' ? ($wanted[(int) $text] ?? '') : $text, true);
        }

        return $headers;
    }

    /** @param callable(XMLReader): void $onElement */
    private static function read(string $path, string $entry, callable $onElement): void
    {
        $previous = libxml_use_internal_errors(true);
        $xml = new XMLReader();
        try {
            if (!@$xml->open("zip://$path#$entry", null, LIBXML_NONET)) {
                throw self::error('content');
            }
            while (@$xml->read()) {
                if ($xml->nodeType === XMLReader::DOC_TYPE) {
                    throw self::error('content');
                }
                if ($xml->nodeType === XMLReader::ELEMENT) {
                    $onElement($xml);
                }
            }
            if (libxml_get_errors() !== []) {
                throw self::error('content');
            }
        } finally {
            @$xml->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function innerText(XMLReader $xml): string
    {
        return $xml->isEmptyElement ? '' : $xml->readString();
    }

    private static function column(string $reference): int
    {
        $number = 0;
        if (preg_match('/\A([A-Z]{1,3})\d+\z/', $reference, $match)) {
            foreach (str_split($match[1]) as $letter) {
                $number = $number * 26 + ord($letter) - 64;
            }
        }

        return $number;
    }

    private static function text(string $value, bool $utf8): string
    {
        $value = $utf8 ? mb_scrub($value, 'UTF-8') : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        return mb_substr(trim((string) preg_replace('/\p{C}+/u', ' ', $value)), 0, 200);
    }

    public static function assertRows(int $rows): void
    {
        $maximum = (int) Config::get('app.max_import_rows');
        if ($rows > $maximum) {
            throw self::error('rows', ['max' => number_format($maximum, 0, ',', '.')]);
        }
    }

    public static function assertColumns(int $columns): void
    {
        if ($columns > self::MAX_COLUMNS) {
            throw self::error('columns', ['max' => self::MAX_COLUMNS]);
        }
    }

    public static function error(string $code, array $values = []): ImportException
    {
        return new ImportException($code, Lang::get("import.error.$code", $values));
    }
}
