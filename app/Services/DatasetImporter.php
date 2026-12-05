<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;
use App\Models\Dataset;

/** Importa un archivo subido como conjunto de datos nuevo. */
final class DatasetImporter
{
    /** @param array{name: string, tmp_name: string, error: int, size: int} $file */
    public static function import(int $ownerId, ?int $folderId, array $file, ?string $sourceUrl): void
    {
        self::assertUpload($file, (int) Config::get('app.max_upload_mb'));
        self::importFile($ownerId, $folderId, $file['tmp_name'], self::cleanName($file['name']), (int) $file['size'], $sourceUrl, true);
    }

    /**
     * Importa un archivo ya validado como subida. Con $uploaded false, el archivo viene de un ZIP y se mueve sin
     * comprobar que lo subió PHP.
     */
    public static function importFile(int $ownerId, ?int $folderId, string $temporary, string $name, int $size, ?string $sourceUrl, bool $uploaded): void
    {
        $maximum = (int) Config::get('app.max_upload_mb');
        if ($size > $maximum * 1024 * 1024) {
            throw self::error('size', ['max' => $maximum]);
        }
        $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($format, FileInspector::FORMATS, true)) {
            throw self::error('type');
        }

        $model = new Dataset();
        $jobId = $model->startJob($ownerId, $format, $name, $sourceUrl);
        $path = null;
        try {
            $info = FileInspector::inspect($temporary, $format);
            $checksum = (string) hash_file('sha256', $temporary);
            $path = DatasetStorage::store($ownerId, $temporary, $format, $checksum, $uploaded);
            $model->finishJob($jobId, $ownerId, $folderId, $info + [
                'title' => trim(pathinfo($name, PATHINFO_FILENAME)) ?: Lang::get('datasets.untitled'),
                'filename' => $name,
                'format' => $format,
                'path' => $path,
                'size' => $size,
                'checksum' => $checksum,
                'source_url' => $sourceUrl,
            ]);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                DatasetStorage::discard($path);
            }
            $error = $exception instanceof ImportException ? $exception : self::error('internal');
            $model->failJob($jobId, $error->errorCode(), $error->getMessage());
            if ($error !== $exception) {
                error_log((string) $exception);
            }
            throw $error;
        }
    }

    /**
     * Comprueba que PHP recibió el archivo entero y que no pasa del tamaño máximo.
     *
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     */
    public static function assertUpload(array $file, int $maximum): void
    {
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || $file['size'] > $maximum * 1024 * 1024) {
            throw self::error('size', ['max' => $maximum]);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw self::error('upload');
        }
    }

    public static function cleanName(string $name): string
    {
        $name = mb_scrub(basename(str_replace('\\', '/', $name)), 'UTF-8');
        $name = trim((string) preg_replace('/\p{C}+/u', '', $name));
        $extension = mb_substr(pathinfo($name, PATHINFO_EXTENSION), 0, 10);

        return mb_strlen($name) <= 200 ? $name : mb_substr($name, 0, 180) . ".$extension";
    }

    public static function error(string $code, array $values = []): ImportException
    {
        return new ImportException($code, Lang::get("import.error.$code", $values));
    }
}
