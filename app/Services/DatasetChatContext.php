<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Models\Dataset;

/**
 * Lo que el chat envía a Claude sobre una versión de un conjunto: los datos descriptivos, un resumen por columna,
 * una muestra de filas y la tabla completa en CSV para analizarla con código.
 * Nunca incluye el nombre ni el correo del propietario.
 */
final class DatasetChatContext
{
    public const SAMPLE_ROWS = 200;
    public const SAMPLE_BYTES = 50_000;
    private const KINDS = ['number' => 'número', 'year' => 'año', 'date' => 'fecha', 'text' => 'texto'];

    /**
     * @param array $dataset Conjunto accesible, como lo devuelve Dataset::findAccessible().
     * @param array $version Versión de la conversación, como la devuelve Chat::version().
     * @return array{text: string, csv: ?string, rows: int}
     * @throws ChatException con una clave de traducción como mensaje.
     */
    public static function build(array $dataset, array $version): array
    {
        $input = [
            'storage_path' => $version['storage_path'],
            'checksum_sha256' => $version['checksum_sha256'],
            'format_code' => $version['format_code'],
            'profile' => $version['profile'],
        ];
        try {
            $summary = PythonRunner::run(
                0,
                ['sample_rows' => self::SAMPLE_ROWS, 'sample_bytes' => self::SAMPLE_BYTES] + DatasetCleaner::input($input),
                static function (array $manifest, string $csv): array {
                    $columns = $manifest['list'] ?? null;
                    if (!is_array($columns) || count($columns) !== $manifest['columns'] || !is_string($manifest['sample'] ?? null)
                        || !is_int($manifest['sample_rows'] ?? null) || !is_file($csv) || is_link($csv)) {
                        throw PythonRunner::error('internal');
                    }
                    foreach ($columns as $column) {
                        if (!is_string($column['name'] ?? null) || !isset(self::KINDS[$column['kind'] ?? ''])
                            || !is_int($column['missing'] ?? null)) {
                            throw PythonRunner::error('internal');
                        }
                    }
                    $size = (int) filesize($csv);
                    $manifest['csv'] = $size <= self::maxBytes() ? (string) file_get_contents($csv) : null;

                    return $manifest;
                },
                'context',
            );
        } catch (ImportException $exception) {
            $code = $exception->errorCode();
            throw new ChatException(in_array($code, ['damaged', 'too_large', 'timeout', 'python'], true)
                ? "chat.data.error.$code" : 'chat.data.error.internal', 0, $exception);
        }

        return [
            'text' => self::text($dataset, $version, $summary),
            'csv' => $summary['csv'],
            'rows' => $summary['rows'],
        ];
    }

    public static function maxBytes(): int
    {
        return max(1, (int) Config::get('app.chat_data_max_mb', 20)) * 1024 * 1024;
    }

    private static function text(array $dataset, array $version, array $summary): string
    {
        $lines = [
            'Conjunto de datos: «' . $dataset['title'] . '»',
            'Versión: ' . $version['version_number'] . ($version['stage'] === 'original' ? ' (archivo original)' : ' (resultado de una limpieza)'),
            'Formato del archivo original: ' . $version['format_code'],
            'País: ' . ($dataset['country'] ?? 'sin indicar'),
            'Años: ' . ($dataset['year_from'] === null ? 'sin indicar' : Dataset::yearsText($dataset)),
            'Fuente: ' . ($dataset['source_code'] === Dataset::NO_SOURCE ? 'sin indicar' : $dataset['source']),
        ];
        if ($dataset['source_reference'] !== null) {
            $lines[] = 'Enlace de origen: ' . $dataset['source_reference'];
        }
        $lines[] = 'Filas: ' . $summary['rows'] . '. Columnas: ' . $summary['columns'] . '.';
        if (!empty($version['profile']['combined'])) {
            $lines[] = 'La tabla junta las ' . $version['profile']['combined'] . ' hojas con datos del Excel original. '
                . 'La primera columna dice de qué hoja viene cada fila.';
        }
        $lines[] = '';
        $lines[] = 'Resumen por columna (los números usan punto decimal):';
        foreach ($summary['list'] as $index => $column) {
            $lines[] = ($index + 1) . '. ' . self::column($column);
        }
        $lines[] = '';
        $shown = $summary['sample_rows'];
        $lines[] = $shown === $summary['rows']
            ? "Todas las filas ($shown), en CSV:"
            : "Primeras $shown filas de {$summary['rows']}, en CSV:";
        $lines[] = '```csv';
        $lines[] = rtrim($summary['sample']);
        $lines[] = '```';
        $lines[] = '';
        $lines[] = $summary['csv'] === null
            ? 'La tabla completa es demasiado grande para enviarla: trabaja con el resumen y la muestra.'
            : 'La tabla completa está en tu entorno de ejecución de código como un archivo CSV en UTF-8, separado por '
                . 'comas y con cabecera. Úsalo con pandas cuando necesites calcular algo con todas las filas. '
                . 'Sus celdas conservan el texto del archivo original: los números pueden usar coma decimal o '
                . 'separador de miles.';

        return implode("\n", $lines);
    }

    private static function column(array $column): string
    {
        $name = $column['name'] === '' ? '(sin nombre)' : '«' . $column['name'] . '»';
        $parts = [self::KINDS[$column['kind']], 'faltan ' . $column['missing']];
        foreach (['min' => 'mín.', 'max' => 'máx.', 'mean' => 'media', 'median' => 'mediana', 'stdev' => 'desv. típica',
            'first' => 'primer valor', 'last' => 'último valor', 'distinct' => 'valores distintos'] as $key => $label) {
            if (isset($column[$key]) && is_scalar($column[$key])) {
                $parts[] = $label . ' ' . self::value($column[$key]);
            }
        }
        if (isset($column['top']) && is_array($column['top']) && $column['top'] !== []) {
            $top = [];
            foreach ($column['top'] as $item) {
                if (is_array($item) && is_string($item[0] ?? null) && is_int($item[1] ?? null)) {
                    $top[] = '«' . $item[0] . '» (' . $item[1] . ')';
                }
            }
            $parts[] = 'más frecuentes: ' . implode(', ', $top);
        }

        return $name . ' — ' . implode('; ', $parts);
    }

    private static function value(mixed $value): string
    {
        return is_float($value) ? sprintf('%.10G', $value) : (string) $value;
    }
}
