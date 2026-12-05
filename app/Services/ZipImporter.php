<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderException;

/**
 * Abre un ZIP subido y guarda su contenido: las tablas como conjuntos de datos y el resto de formatos admitidos como
 * documentos, en subcarpetas como las del ZIP. Se defiende de las «bombas ZIP» (límite de archivos y de tamaño
 * descomprimido, contado al extraer) y de las rutas peligrosas. Un ZIP dentro de otro no se abre.
 */
final class ZipImporter
{
    private const IGNORED = ['.ds_store', 'thumbs.db', 'desktop.ini'];

    /** Qué se hace con un archivo según su extensión: «dataset», «document», «zip» o null si no se admite. */
    public static function kind(string $name): ?string
    {
        $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return match (true) {
            in_array($format, FileInspector::FORMATS, true) => 'dataset',
            isset(Document::FORMATS[$format]) => 'document',
            $format === 'zip' => 'zip',
            default => null,
        };
    }

    /**
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @return array{datasets: int, documents: int, ignored: list<string>, errors: list<string>}
     * @throws ImportException si el ZIP no se puede abrir o pasa de los límites.
     */
    public static function import(int $ownerId, ?int $folderId, array $file, ?string $sourceUrl): array
    {
        DatasetImporter::assertUpload($file, (int) Config::get('app.max_upload_mb'));
        $zip = new \ZipArchive();
        if ($zip->open($file['tmp_name'], \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) !== true) {
            throw self::error('zip');
        }
        try {
            [$entries, $ignored] = self::plan($zip);
            $result = ['datasets' => 0, 'documents' => 0, 'ignored' => $ignored, 'errors' => []];
            $folders = [];
            foreach ($entries as $entry) {
                $temporary = (string) tempnam(sys_get_temp_dir(), 'econ-view-zip-');
                try {
                    $size = self::extract($zip, $entry, $temporary);
                    $target = self::folder($ownerId, $folderId, $entry['dirs'], $folders);
                    if ($entry['kind'] === 'dataset') {
                        DatasetImporter::importFile($ownerId, $target, $temporary, $entry['name'], $size, $sourceUrl, false);
                        $result['datasets']++;
                    } else {
                        DocumentImporter::importFile($ownerId, $target, $temporary, $entry['name'], $size, false);
                        $result['documents']++;
                    }
                } catch (ImportException $exception) {
                    $result['errors'][] = '«' . $entry['path'] . '»: ' . $exception->getMessage();
                } finally {
                    if (is_file($temporary)) {
                        @unlink($temporary);
                    }
                }
            }
            self::audit($ownerId, $result);
            return $result;
        } finally {
            $zip->close();
        }
    }

    /**
     * Lista lo que se va a importar sin extraer nada todavía.
     *
     * @return array{0: list<array{index: int, path: string, dirs: list<string>, name: string, size: int, kind: string}>, 1: list<string>}
     */
    private static function plan(\ZipArchive $zip): array
    {
        $maxFiles = max(1, (int) Config::get('app.zip_max_files', 200));
        if ($zip->numFiles > $maxFiles * 2) {
            throw self::error('zip_files', ['max' => $maxFiles]);
        }
        $entries = [];
        $ignored = [];
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if ($stat === false) {
                throw self::error('zip');
            }
            $path = mb_scrub(str_replace('\\', '/', (string) $stat['name']), 'UTF-8');
            if (str_ends_with($path, '/')) {
                continue;
            }
            $parts = array_values(array_filter(explode('/', $path), static fn (string $part): bool => $part !== '' && $part !== '.'));
            $name = DatasetImporter::cleanName((string) end($parts));
            if ($parts === [] || $parts[0] === '__MACOSX' || str_starts_with($name, '.') || in_array(strtolower($name), self::IGNORED, true)) {
                continue;
            }
            $shown = implode('/', $parts);
            if (str_starts_with($path, '/') || preg_match('/\A[A-Za-z]:/', $path) || in_array('..', $parts, true)
                || self::isLink($zip, $index) || ($stat['encryption_method'] ?? 0) !== 0) {
                $ignored[] = $shown;
                continue;
            }
            $kind = self::kind($name);
            if ($kind === null || $kind === 'zip') {
                $ignored[] = $shown;
                continue;
            }
            $total += (int) $stat['size'];
            $entries[] = [
                'index' => $index,
                'path' => $shown,
                'dirs' => array_slice($parts, 0, -1),
                'name' => $name,
                'size' => (int) $stat['size'],
                'kind' => $kind,
            ];
        }
        if (count($entries) > $maxFiles) {
            throw self::error('zip_files', ['max' => $maxFiles]);
        }
        if ($total > self::maxBytes()) {
            throw self::error('zip_size', ['max' => (int) Config::get('app.zip_max_mb', 200)]);
        }

        return [$entries, $ignored];
    }

    /**
     * Extrae un archivo sin fiarse del tamaño que declara el ZIP: deja de copiar al pasar el límite.
     *
     * @return int Bytes extraídos.
     */
    private static function extract(\ZipArchive $zip, array $entry, string $temporary): int
    {
        $limit = $entry['kind'] === 'dataset'
            ? (int) Config::get('app.max_upload_mb') * 1024 * 1024
            : DocumentImporter::maxMb() * 1024 * 1024;
        if ($entry['size'] > $limit) {
            throw DatasetImporter::error('size', ['max' => intdiv($limit, 1024 * 1024)]);
        }
        $input = $zip->getStreamIndex($entry['index']);
        $output = @fopen($temporary, 'wb');
        if ($input === false || $output === false) {
            throw self::error('zip');
        }
        try {
            $copied = stream_copy_to_stream($input, $output, $limit + 1);
        } finally {
            fclose($input);
            fclose($output);
        }
        if ($copied === false || $copied !== $entry['size']) {
            throw self::error('zip');
        }

        return $copied;
    }

    /**
     * Carpeta para un archivo del ZIP: recrea sus subcarpetas dentro de la de destino, reutilizando las que ya
     * existen con el mismo nombre. Si una no se puede crear (nombre no válido, límite), se queda en la anterior.
     *
     * @param list<string> $dirs
     * @param array<string, ?int> $cache
     */
    private static function folder(int $ownerId, ?int $parentId, array $dirs, array &$cache): ?int
    {
        $key = '';
        foreach ($dirs as $dir) {
            $key .= '/' . mb_strtolower($dir);
            if (array_key_exists($key, $cache)) {
                $parentId = $cache[$key];
                continue;
            }
            $model = new Folder();
            $existing = null;
            foreach (Folder::children($model->allOf($ownerId), $parentId) as $child) {
                if (mb_strtolower($child['name']) === mb_strtolower(trim($dir))) {
                    $existing = $child['id'];
                }
            }
            try {
                $parentId = $existing ?? $model->create($ownerId, $parentId, mb_substr($dir, 0, Folder::NAME_LENGTH));
            } catch (FolderException) {
                $cache[$key] = $parentId;
                return $parentId;
            }
            $cache[$key] = $parentId;
        }

        return $parentId;
    }

    /** Un enlace simbólico podría apuntar fuera: no se extrae. */
    private static function isLink(\ZipArchive $zip, int $index): bool
    {
        $system = 0;
        $attributes = 0;
        return $zip->getExternalAttributesIndex($index, $system, $attributes)
            && $system === \ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
    }

    private static function maxBytes(): int
    {
        return max(1, (int) Config::get('app.zip_max_mb', 200)) * 1024 * 1024;
    }

    private static function audit(int $ownerId, array $result): void
    {
        \App\Core\Database::connection()->prepare(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id, metadata_json) VALUES (?, ?, ?, ?, ?)',
        )->execute([$ownerId, 'zip.imported', 'user', $ownerId, json_encode([
            'datasets' => $result['datasets'],
            'documents' => $result['documents'],
            'ignored' => count($result['ignored']),
            'errors' => count($result['errors']),
        ], JSON_THROW_ON_ERROR)]);
    }

    private static function error(string $code, array $values = []): ImportException
    {
        return new ImportException($code, Lang::get("import.error.$code", $values));
    }
}
