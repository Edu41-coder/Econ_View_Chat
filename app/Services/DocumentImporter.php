<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Lang;
use App\Models\Document;

/** Guarda un PDF, texto, Markdown, Python o cuaderno de Jupyter como documento. Nunca lo ejecuta. */
final class DocumentImporter
{
    /** @param array{name: string, tmp_name: string, error: int, size: int} $file */
    public static function import(int $ownerId, ?int $folderId, array $file): void
    {
        DatasetImporter::assertUpload($file, self::maxMb());
        self::importFile($ownerId, $folderId, $file['tmp_name'], DatasetImporter::cleanName($file['name']), (int) $file['size'], true);
    }

    public static function importFile(int $ownerId, ?int $folderId, string $temporary, string $name, int $size, bool $uploaded): int
    {
        if ($size > self::maxMb() * 1024 * 1024) {
            throw DatasetImporter::error('size', ['max' => self::maxMb()]);
        }
        $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(Document::FORMATS[$format])) {
            throw DatasetImporter::error('type');
        }
        DocumentFile::inspect($temporary, $format);
        $checksum = (string) hash_file('sha256', $temporary);
        $path = DatasetStorage::storeDocument($ownerId, $temporary, $format, $checksum, $uploaded);
        try {
            $title = mb_substr(trim(pathinfo($name, PATHINFO_FILENAME)), 0, Document::TITLE_LENGTH);
            return (new Document())->create($ownerId, $folderId, [
                'title' => $title !== '' ? $title : Lang::get('documents.untitled'),
                'format' => $format,
                'path' => $path,
                'filename' => $name,
                'size' => $size,
                'checksum' => $checksum,
            ]);
        } catch (\Throwable $exception) {
            DatasetStorage::discard($path);
            if ($exception instanceof ImportException) {
                throw $exception;
            }
            error_log((string) $exception);
            throw DatasetImporter::error('internal');
        }
    }

    public static function maxMb(): int
    {
        return max(1, (int) Config::get('app.document_max_mb', 20));
    }
}
