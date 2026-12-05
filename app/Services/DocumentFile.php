<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Lang;

/**
 * Comprueba y lee documentos sin ejecutarlos. Un cuaderno de Jupyter se muestra como texto: sus celdas, las salidas
 * de texto y las imágenes PNG o JPEG. Las salidas HTML o JavaScript se descartan, porque podrían ejecutarse en el
 * navegador de quien lo mira.
 */
final class DocumentFile
{
    /** Texto que se muestra en la página como máximo. */
    public const PREVIEW_BYTES = 512_000;
    /** Texto de un documento que se envía a Claude como máximo. */
    public const CHAT_TEXT_BYTES = 300_000;
    private const OUTPUT_BYTES = 20_000;
    private const MAX_CELLS = 2000;
    private const IMAGE_BYTES = 5 * 1024 * 1024;

    /** @throws ImportException si el archivo no es lo que dice su extensión. */
    public static function inspect(string $path, string $format): void
    {
        $head = (string) @file_get_contents($path, false, null, 0, 8);
        if ($format === 'pdf') {
            if (!str_starts_with($head, '%PDF-')) {
                throw self::error('content');
            }
            return;
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            throw self::error('unreadable');
        }
        if (str_contains($content, "\0")) {
            throw self::error('binary');
        }
        if ($format === 'ipynb') {
            $notebook = json_decode(self::utf8($content), true, 512);
            if (!is_array($notebook) || !is_array($notebook['cells'] ?? null) || (int) ($notebook['nbformat'] ?? 0) < 4) {
                throw self::error('notebook');
            }
        }
    }

    /** @return array{text: string, truncated: bool} */
    public static function text(string $path, int $maxBytes = self::PREVIEW_BYTES): array
    {
        $truncated = (int) @filesize($path) > $maxBytes;
        $raw = (string) @file_get_contents($path, false, null, 0, $maxBytes);
        // El corte puede partir un carácter UTF-8: se quita ese trozo para no confundirlo con otra codificación.
        for ($cut = 1; $truncated && $cut <= 3 && !mb_check_encoding($raw, 'UTF-8'); $cut++) {
            if (mb_check_encoding(substr($raw, 0, -$cut), 'UTF-8')) {
                $raw = substr($raw, 0, -$cut);
            }
        }
        $content = self::utf8($raw);
        return ['text' => $truncated ? mb_strcut($content, 0, $maxBytes, 'UTF-8') : $content, 'truncated' => $truncated];
    }

    /**
     * Celdas de un cuaderno, listas para mostrar como texto.
     *
     * @return array{language: string, cells: list<array{index: int, type: string, source: string, number: ?int, outputs: list<array{kind: string, text?: string, output?: int}>}>, truncated: bool}
     */
    public static function notebook(string $path): array
    {
        $notebook = json_decode(self::utf8((string) @file_get_contents($path)), true, 512);
        if (!is_array($notebook) || !is_array($notebook['cells'] ?? null)) {
            return ['language' => '', 'cells' => [], 'truncated' => false];
        }
        $language = $notebook['metadata']['kernelspec']['language'] ?? $notebook['metadata']['language_info']['name'] ?? '';
        $cells = [];
        foreach (array_slice($notebook['cells'], 0, self::MAX_CELLS) as $position => $cell) {
            if (!is_array($cell)) {
                continue;
            }
            $type = in_array($cell['cell_type'] ?? '', ['markdown', 'code'], true) ? $cell['cell_type'] : 'raw';
            $outputs = [];
            foreach ($type === 'code' && is_array($cell['outputs'] ?? null) ? array_values($cell['outputs']) : [] as $index => $output) {
                $outputs[] = is_array($output) ? self::output($output, $index) : ['kind' => 'omitted'];
            }
            $count = $cell['execution_count'] ?? null;
            $cells[] = [
                'index' => $position,
                'type' => $type,
                'source' => self::joined($cell['source'] ?? ''),
                'number' => is_int($count) ? $count : null,
                'outputs' => $outputs,
            ];
        }

        return [
            'language' => is_string($language) ? mb_substr($language, 0, 40) : '',
            'cells' => $cells,
            'truncated' => count($notebook['cells']) > self::MAX_CELLS,
        ];
    }

    /**
     * Imagen de una salida de un cuaderno, si es un PNG o JPEG de verdad.
     *
     * @return array{mime: string, bytes: string}|null
     */
    public static function notebookImage(string $path, int $cell, int $output): ?array
    {
        $notebook = json_decode(self::utf8((string) @file_get_contents($path)), true, 512);
        $data = $notebook['cells'][$cell]['outputs'][$output]['data'] ?? null;
        if (!is_array($data)) {
            return null;
        }
        foreach (['image/png' => IMAGETYPE_PNG, 'image/jpeg' => IMAGETYPE_JPEG] as $mime => $type) {
            $encoded = self::joined($data[$mime] ?? '');
            if ($encoded === '' || strlen($encoded) > self::IMAGE_BYTES * 4 / 3 + 1024) {
                continue;
            }
            $bytes = base64_decode(preg_replace('/\s+/', '', $encoded) ?? '', true);
            if ($bytes !== false && (@getimagesizefromstring($bytes)[2] ?? null) === $type) {
                return ['mime' => $mime, 'bytes' => $bytes];
            }
        }

        return null;
    }

    /**
     * Texto de un documento de texto, Python o Jupyter para enviarlo a Claude. Del cuaderno van las celdas y las
     * salidas de texto, sin imágenes.
     *
     * @throws ImportException con código «too_large» si pasa de CHAT_TEXT_BYTES.
     */
    public static function chatText(string $path, string $format): string
    {
        if ($format !== 'ipynb') {
            $text = self::text($path, self::CHAT_TEXT_BYTES);
            return $text['truncated'] ? throw self::error('too_large') : $text['text'];
        }
        $notebook = self::notebook($path);
        $parts = [];
        foreach ($notebook['cells'] as $index => $cell) {
            $title = '# %% Celda ' . ($index + 1) . ' (' . ['markdown' => 'Markdown', 'code' => 'código', 'raw' => 'texto'][$cell['type']] . ')';
            $parts[] = $title . "\n" . $cell['source'];
            foreach ($cell['outputs'] as $output) {
                $parts[] = match ($output['kind']) {
                    'text', 'error' => "# Salida:\n" . $output['text'],
                    'image' => '# Salida: [imagen no incluida]',
                    default => '# Salida: [contenido HTML o interactivo no incluido]',
                };
            }
        }
        $text = implode("\n\n", $parts);
        if ($notebook['truncated'] || strlen($text) > self::CHAT_TEXT_BYTES) {
            throw self::error('too_large');
        }
        return $text;
    }

    /** @return array{kind: string, text?: string, output?: int} */
    private static function output(array $output, int $index): array
    {
        $type = $output['output_type'] ?? '';
        if ($type === 'stream') {
            return ['kind' => 'text', 'text' => self::short(self::joined($output['text'] ?? ''))];
        }
        if ($type === 'error') {
            $trace = is_array($output['traceback'] ?? null) ? implode("\n", array_filter($output['traceback'], 'is_string')) : '';
            $text = $trace !== '' ? $trace : ($output['ename'] ?? '') . ': ' . ($output['evalue'] ?? '');
            // Quita los códigos de color de la terminal.
            return ['kind' => 'error', 'text' => self::short((string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', (string) $text))];
        }
        $data = is_array($output['data'] ?? null) ? $output['data'] : [];
        if (isset($data['image/png']) || isset($data['image/jpeg'])) {
            return ['kind' => 'image', 'output' => $index];
        }
        if (isset($data['text/plain'])) {
            return ['kind' => 'text', 'text' => self::short(self::joined($data['text/plain']))];
        }

        return ['kind' => 'omitted'];
    }

    /** En un cuaderno, un texto puede venir como cadena o como lista de líneas. */
    private static function joined(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode('', array_filter($value, 'is_string'));
        }
        return is_string($value) ? $value : '';
    }

    private static function short(string $text): string
    {
        return strlen($text) <= self::OUTPUT_BYTES ? $text : mb_strcut($text, 0, self::OUTPUT_BYTES, 'UTF-8') . "\n…";
    }

    /** Texto en UTF-8: sin la marca de orden de bytes y, si no lo era, convertido desde Windows-1252. */
    private static function utf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        return mb_check_encoding($content, 'UTF-8') ? $content : mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }

    private static function error(string $code): ImportException
    {
        return new ImportException($code, Lang::get("import.error.$code"));
    }
}
