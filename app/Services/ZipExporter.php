<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;
use App\Models\Dataset;
use App\Models\Folder;

/**
 * Comprime una carpeta propia, con sus subcarpetas, en un ZIP temporal: de cada conjunto, la versión en uso (y, si se
 * pide, todas las demás) y los documentos. Añade un LEEME.txt con la procedencia de cada conjunto.
 * Con una selección, solo entran las subcarpetas, los conjuntos y los documentos marcados de esa carpeta.
 * Solo entra lo que es del usuario: las carpetas son privadas.
 */
final class ZipExporter
{
    private const NAME_LENGTH = 120;

    /**
     * @param array{folders: list<int>, datasets: list<int>, documents: list<int>}|null $selection Elementos marcados
     *        en la carpeta $folderId; null para toda la carpeta. Lo que no esté directamente en ella se ignora.
     * @return array{file: string, name: string} El ZIP temporal (hay que borrarlo tras enviarlo) y su nombre.
     * @throws ImportException con código «zip_export_size» si pasa del tamaño máximo, o «zip_export_empty».
     */
    public static function export(int $ownerId, ?int $folderId, bool $allVersions, ?array $selection = null): array
    {
        $model = new Folder();
        $folders = $model->allOf($ownerId);
        $ids = $folderId === null ? null : Folder::withDescendants($folders, $folderId);
        $contents = $model->contents($ownerId, $ids);
        if ($selection !== null) {
            $contents = self::selected($contents, $folders, $folderId, $selection);
        }
        $versions = [];
        foreach ($contents['versions'] as $version) {
            $versions[(int) $version['dataset_id']][] = $version;
        }

        // Ruta de cada carpeta dentro del ZIP, relativa a la que se exporta.
        $base = count(Folder::path($folders, $folderId));
        $directory = static function (?int $id) use ($folders, $base): string {
            $names = array_map(static fn (array $folder): string => self::safe($folder['name']), array_slice(Folder::path($folders, $id), $base));
            return $names === [] ? '' : implode('/', $names) . '/';
        };

        $files = [];
        $used = [];
        $readme = [];
        $total = 0;
        $add = static function (string $path, string $storage) use (&$files, &$total): bool {
            $file = DatasetStorage::file($storage);
            if (!is_file($file)) {
                return false;
            }
            $files[$path] = $file;
            $total += (int) filesize($file);
            return true;
        };
        $unique = static function (string $directory, string $name, string $extension) use (&$used): string {
            $candidate = $name;
            for ($number = 2; isset($used[mb_strtolower($directory . $candidate . $extension)]); $number++) {
                $candidate = "$name ($number)";
            }
            $used[mb_strtolower($directory . $candidate . $extension)] = true;
            return $directory . $candidate . $extension;
        };

        foreach ($contents['datasets'] as $dataset) {
            $folder = $directory($dataset['folder_id'] === null ? null : (int) $dataset['folder_id']);
            $list = $versions[(int) $dataset['id']] ?? [];
            $current = array_values(array_filter($list, static fn (array $version): bool => (int) $version['id'] === (int) $dataset['current_version_id']))[0] ?? null;
            if ($current === null) {
                continue;
            }
            $name = self::safe($dataset['title']);
            $path = $unique($folder, $name, '.' . $current['format_code']);
            $missing = !$add($path, $current['storage_path']);
            $readme[] = '- ' . $path . ($missing ? ' ' . Lang::get('zip.readme.missing') : '');
            $readme[] = '  ' . Lang::get('zip.readme.dataset', ['title' => $dataset['title']]);
            $readme[] = '  ' . Lang::get('zip.readme.version', [
                'number' => $current['version_number'],
                'stage' => Lang::get('versions.stage.' . $current['stage']),
                'file' => $list[0]['original_filename'] ?? '',
            ]);
            $readme[] = '  ' . Lang::get('details.country') . ': ' . ($dataset['country'] ?? Lang::get('details.no_country'))
                . ' · ' . Lang::get('details.years') . ': ' . Dataset::yearsText($dataset)
                . ' · ' . Lang::get('details.source') . ': ' . ($dataset['source_code'] === Dataset::NO_SOURCE ? Lang::get('details.no_source') : $dataset['source']);
            if ($dataset['source_reference'] !== null) {
                $readme[] = '  ' . Lang::get('import.source_url') . ': ' . $dataset['source_reference'];
            }
            if ($allVersions && count($list) > 1) {
                $others = $unique($folder, $name . ' - ' . Lang::get('zip.versions'), '/');
                foreach ($list as $version) {
                    $add($others . 'v' . $version['version_number'] . ' - ' . self::safe(Lang::get('versions.stage.' . $version['stage']))
                        . '.' . $version['format_code'], $version['storage_path']);
                }
                $readme[] = '  ' . Lang::get('zip.readme.versions', ['path' => $others]);
            }
        }
        $documents = [];
        foreach ($contents['documents'] as $document) {
            $path = $unique($directory($document['folder_id'] === null ? null : (int) $document['folder_id']), self::safe($document['title']), '.' . $document['format_code']);
            $missing = !$add($path, $document['storage_path']);
            $documents[] = '- ' . $path . ($missing ? ' ' . Lang::get('zip.readme.missing') : '');
        }
        if ($files === []) {
            throw new ImportException('zip_export_empty', Lang::get('zip.error.empty'));
        }
        $maximum = max(1, (int) Config::get('app.zip_max_mb', 200));
        if ($total > $maximum * 1024 * 1024) {
            throw new ImportException('zip_export_size', Lang::get('zip.error.size', ['max' => $maximum]));
        }

        $root = $folderId === null ? Lang::get('folders.title') : $folders[$folderId]['name'];
        $name = $selection === null ? $root : Lang::get('zip.selection_name', ['folder' => $root]);
        $text = [Lang::get('zip.readme.title', ['folder' => $name, 'date' => date('d/m/Y H:i')]), ''];
        if ($readme !== []) {
            array_push($text, Lang::get('zip.readme.datasets'), ...$readme);
            $text[] = '';
        }
        if ($documents !== []) {
            array_push($text, Lang::get('zip.readme.documents'), ...$documents);
        }

        $temporary = (string) tempnam(sys_get_temp_dir(), 'econ-view-export-');
        $zip = new \ZipArchive();
        if ($zip->open($temporary, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el ZIP.');
        }
        $zip->addFromString($unique('', self::safe(Lang::get('zip.readme.name')), '.txt'), implode("\r\n", $text) . "\r\n");
        foreach ($files as $path => $file) {
            $zip->addFile($file, $path);
        }
        if (!$zip->close()) {
            @unlink($temporary);
            throw new \RuntimeException('No se pudo escribir el ZIP.');
        }
        \App\Core\Database::connection()->prepare(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id, metadata_json) VALUES (?, ?, ?, ?, ?)',
        )->execute([$ownerId, 'folder.exported', 'folder', $folderId, json_encode([
            'files' => count($files),
            'all_versions' => $allVersions,
            'selection' => $selection !== null,
        ], JSON_THROW_ON_ERROR)]);

        return ['file' => $temporary, 'name' => self::safe($name) . '.zip'];
    }

    /** Deja solo lo marcado: las subcarpetas con todo su contenido y los conjuntos y documentos sueltos de la carpeta. */
    private static function selected(array $contents, array $folders, ?int $folderId, array $selection): array
    {
        $inside = [];
        foreach ($selection['folders'] as $id) {
            if (isset($folders[$id]) && $folders[$id]['parent_id'] === $folderId) {
                $inside += array_fill_keys(Folder::withDescendants($folders, $id), true);
            }
        }
        $keep = static function (array $items, array $chosen) use ($inside, $folderId): array {
            $chosen = array_fill_keys($chosen, true);
            return array_values(array_filter($items, static function (array $item) use ($inside, $chosen, $folderId): bool {
                $folder = $item['folder_id'] === null ? null : (int) $item['folder_id'];
                return ($folder !== null && isset($inside[$folder])) || ($folder === $folderId && isset($chosen[(int) $item['id']]));
            }));
        };
        $contents['datasets'] = $keep($contents['datasets'], $selection['datasets']);
        $contents['documents'] = $keep($contents['documents'], $selection['documents']);
        return $contents;
    }

    /** Nombre válido en Windows, macOS y Linux. */
    private static function safe(string $name): string
    {
        $name = trim((string) preg_replace('#[\\\\/:*?"<>|\p{C}]+#u', '_', $name), " .");
        $name = mb_substr($name, 0, self::NAME_LENGTH);
        if ($name === '' || preg_match('/\A(CON|PRN|AUX|NUL|COM\d|LPT\d)\z/i', $name)) {
            $name = '_' . $name;
        }
        return $name;
    }
}
