<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Lang;
use App\Core\Model;
use App\Services\ImportException;

/** Conjuntos de datos propios y sus importaciones. */
final class Dataset extends Model
{
    public const TITLE_LENGTH = 250;
    public const MIN_YEAR = 1500;
    public const MAX_YEAR = 2200;
    /** Fuente de los conjuntos que no indican ninguna. */
    public const NO_SOURCE = 'manual-upload';
    private const QUOTA_MB = 500;

    protected string $table = 'datasets';

    public function findOwned(int $id, int $ownerId): ?array
    {
        return $this->findAccessible($id, $ownerId, Access::OWNER);
    }

    /** Conjunto propio, compartido o de un proyecto, si el usuario tiene al menos ese nivel de acceso. */
    public function findAccessible(int $id, int $userId, int $minimum = Access::VIEW): ?array
    {
        $statement = $this->database->prepare(
            'SELECT d.id, d.owner_id, u.name AS owner_name, d.project_id, d.folder_id, d.title, d.source_reference, d.created_at,
                    d.year_from, d.year_to, c.iso2 AS country_code, c.name_es AS country, s.code AS source_code, s.name AS source,
                    ' . Access::SQL . ' AS access, v.id AS version_id, v.version_number,
                    v.storage_path, v.original_filename, v.format_code, v.mime_type, v.size_bytes,
                    v.checksum_sha256, v.row_count, v.column_count, v.schema_json, v.profile_json
             FROM datasets d
             INNER JOIN users u ON u.id = d.owner_id
             INNER JOIN data_sources s ON s.id = d.source_id
             LEFT JOIN countries c ON c.id = d.country_id
             INNER JOIN dataset_versions v ON v.id = d.current_version_id AND v.dataset_id = d.id
             WHERE d.id = ? AND d.deleted_at IS NULL HAVING access >= ?',
        );
        $statement->execute([...Access::values($userId), $id, $minimum]);
        $dataset = $statement->fetch();
        if ($dataset === false) {
            return null;
        }
        $dataset['access'] = (int) $dataset['access'];
        $dataset['owner_id'] = (int) $dataset['owner_id'];
        $dataset['project_id'] = $dataset['project_id'] === null ? null : (int) $dataset['project_id'];
        $dataset['folder_id'] = $dataset['folder_id'] === null ? null : (int) $dataset['folder_id'];
        $dataset['headers'] = json_decode((string) $dataset['schema_json'], true)['columns'] ?? [];
        $dataset['profile'] = json_decode((string) $dataset['profile_json'], true) ?: [];
        $dataset['sheets'] = $dataset['profile']['sheets'] ?? [];

        return $dataset;
    }

    /** Año válido, o null. */
    public static function year(string $value): ?int
    {
        $year = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::MIN_YEAR, 'max_range' => self::MAX_YEAR]]);
        return $year === false ? null : $year;
    }

    public static function yearsText(array $dataset): string
    {
        if ($dataset['year_from'] === null) {
            return Lang::get('details.no_years');
        }
        return $dataset['year_from'] . ($dataset['year_to'] === $dataset['year_from'] ? '' : '–' . $dataset['year_to']);
    }

    /** Guarda país, años y fuente de un conjunto propio. */
    public function describe(int $ownerId, int $id, ?int $countryId, ?int $from, ?int $to, int $sourceId): void
    {
        $this->run(
            'UPDATE datasets SET country_id = ?, year_from = ?, year_to = ?, source_id = ?
             WHERE id = ? AND owner_id = ? AND deleted_at IS NULL',
            [$countryId, $from, $to, $sourceId, $id, $ownerId],
        );
        $this->audit($ownerId, 'dataset.described', $id);
    }

    /** Número de conjuntos propios, sin contar la papelera. */
    public function countOf(int $ownerId): int
    {
        $statement = $this->database->prepare('SELECT COUNT(*) FROM datasets WHERE owner_id = ? AND deleted_at IS NULL');
        $statement->execute([$ownerId]);
        return (int) $statement->fetchColumn();
    }

    /** Los últimos conjuntos propios que han cambiado. */
    public function recentOf(int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT id, title, updated_at FROM datasets WHERE owner_id = ? AND deleted_at IS NULL
             ORDER BY updated_at DESC, id DESC LIMIT 5',
        );
        $statement->execute([$ownerId]);
        return $statement->fetchAll();
    }

    /** Versiones de un conjunto accesible, de la más reciente a la original. */
    public function versionsOf(int $id, int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT v.id, v.version_number, v.stage, v.row_count, v.column_count, v.storage_path, v.original_filename,
                    v.format_code, v.mime_type
             FROM dataset_versions v
             INNER JOIN datasets d ON d.id = v.dataset_id
             WHERE d.id = ? AND d.deleted_at IS NULL AND ' . Access::SQL . ' >= ?
             ORDER BY v.version_number DESC',
        );
        $statement->execute([$id, ...Access::values($userId), Access::VIEW]);
        return $statement->fetchAll();
    }

    /** Cambia la versión actual por otra del mismo conjunto. */
    public function useVersion(int $actorId, int $ownerId, int $id, int $versionId): void
    {
        $this->locked($ownerId, function () use ($actorId, $ownerId, $id, $versionId): void {
            $this->run(
                'UPDATE datasets d INNER JOIN dataset_versions v ON v.dataset_id = d.id
                 SET d.current_version_id = v.id
                 WHERE d.id = ? AND v.id = ? AND d.owner_id = ? AND d.deleted_at IS NULL AND ' . Access::SQL . ' >= ?',
                [$id, $versionId, $ownerId, ...Access::values($actorId), Access::EDIT],
            );
            $this->audit($actorId, 'dataset.version_changed', $id);
        });
    }

    /** Comprueba que un archivo nuevo cabe en el espacio del usuario. */
    public function assertQuota(int $ownerId, int $size): void
    {
        $statement = $this->database->prepare(
            'SELECT (SELECT COALESCE(SUM(v.size_bytes), 0) FROM dataset_versions v
                     INNER JOIN datasets d ON d.id = v.dataset_id WHERE d.owner_id = ?)
                  + (SELECT COALESCE(SUM(size_bytes), 0) FROM documents WHERE owner_id = ?)',
        );
        $statement->execute([$ownerId, $ownerId]);
        if ((int) $statement->fetchColumn() + $size > self::QUOTA_MB * 1024 * 1024) {
            throw new ImportException('quota', Lang::get('import.error.quota', ['max' => self::QUOTA_MB]));
        }
    }

    public function startJob(int $ownerId, string $format, string $filename, ?string $sourceUrl): int
    {
        $this->run(
            "INSERT INTO ingestion_jobs (created_by_id, source_id, mode, format_code, request_json)
             SELECT ?, id, 'upload', ?, ? FROM data_sources WHERE code = 'manual-upload'",
            [$ownerId, $format, self::json(['filename' => $filename, 'source_url' => $sourceUrl])],
        );
        $id = (int) $this->database->lastInsertId();
        $this->run(
            "UPDATE ingestion_jobs SET status = 'running', started_at = CURRENT_TIMESTAMP
             WHERE id = ? AND status = 'queued'",
            [$id],
        );

        return $id;
    }

    public function failJob(int $jobId, string $code, string $message): void
    {
        $this->run(
            "UPDATE ingestion_jobs SET status = 'failed', error_code = ?, error_message = ?,
                    finished_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'running'",
            [$code, $message, $jobId],
        );
    }

    /** Crea el conjunto con su versión original y cierra la importación. */
    public function finishJob(int $jobId, int $ownerId, ?int $folderId, array $data): void
    {
        $this->locked($ownerId, function () use ($jobId, $ownerId, $folderId, $data): void {
            $this->assertFolder($ownerId, $folderId);
            $this->assertQuota($ownerId, $data['size']);

            $this->run(
                "INSERT INTO datasets (owner_id, folder_id, source_id, title, slug, status, source_reference)
                 SELECT ?, ?, id, ?, ?, 'ready', ? FROM data_sources WHERE code = 'manual-upload'",
                [$ownerId, $folderId, $data['title'], bin2hex(random_bytes(16)), $data['source_url']],
            );
            $datasetId = (int) $this->database->lastInsertId();
            $this->run(
                "INSERT INTO dataset_versions
                    (dataset_id, created_by_id, version_number, source_job_id, storage_path, original_filename,
                     format_code, mime_type, size_bytes, checksum_sha256, row_count, column_count,
                     schema_json, profile_json, stage)
                 VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'original')",
                [
                    $datasetId, $ownerId, $jobId, $data['path'], $data['filename'], $data['format'], $data['mime'],
                    $data['size'], $data['checksum'], $data['rows'], $data['columns'],
                    self::json(['columns' => $data['headers']]), self::json($data['profile']),
                ],
            );
            $versionId = (int) $this->database->lastInsertId();
            $this->run('UPDATE datasets SET current_version_id = ? WHERE id = ?', [$versionId, $datasetId]);
            $this->run(
                "UPDATE ingestion_jobs SET status = 'completed', progress = 100, dataset_id = ?,
                        output_version_id = ?, finished_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'running'",
                [$datasetId, $versionId, $jobId],
            );
            $this->audit($ownerId, 'dataset.imported', $datasetId);
        });
    }

    public function rename(int $ownerId, int $id, string $title): void
    {
        $this->run(
            'UPDATE datasets SET title = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL',
            [$title, $id, $ownerId],
        );
        $this->audit($ownerId, 'dataset.renamed', $id);
    }

    public function move(int $ownerId, int $id, ?int $folderId): void
    {
        $this->locked($ownerId, function () use ($ownerId, $id, $folderId): void {
            $this->assertFolder($ownerId, $folderId);
            $this->run(
                'UPDATE datasets SET folder_id = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL',
                [$folderId, $id, $ownerId],
            );
            $this->audit($ownerId, 'dataset.moved', $id);
        });
    }

    /** Lleva el conjunto a la papelera. */
    public function softDelete(int $ownerId, int $id): void
    {
        $this->run(
            "UPDATE datasets SET deleted_at = CURRENT_TIMESTAMP, status = 'archived'
             WHERE id = ? AND owner_id = ? AND deleted_at IS NULL",
            [$id, $ownerId],
        );
        $this->audit($ownerId, 'dataset.deleted', $id);
    }

    public function trashOf(int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT d.id, d.title, COALESCE(SUM(v.size_bytes), 0) AS size_bytes
             FROM datasets d
             LEFT JOIN dataset_versions v ON v.dataset_id = d.id
             WHERE d.owner_id = ? AND d.deleted_at IS NOT NULL
             GROUP BY d.id, d.title, d.deleted_at
             ORDER BY d.deleted_at DESC, d.id DESC',
        );
        $statement->execute([$ownerId]);
        return $statement->fetchAll();
    }

    public function restore(int $ownerId, int $id): bool
    {
        $statement = $this->database->prepare(
            "UPDATE datasets SET deleted_at = NULL, status = 'ready'
             WHERE id = ? AND owner_id = ? AND deleted_at IS NOT NULL",
        );
        $statement->execute([$id, $ownerId]);
        if ($statement->rowCount() === 0) {
            return false;
        }
        $this->audit($ownerId, 'dataset.restored', $id);
        return true;
    }

    /**
     * Borra para siempre un conjunto de la papelera.
     *
     * @return list<string>|null Archivos que hay que quitar del disco; null si no está en la papelera.
     */
    public function purge(int $ownerId, int $id): ?array
    {
        $paths = null;
        $this->locked($ownerId, function () use ($ownerId, $id, &$paths): void {
            $statement = $this->database->prepare(
                'SELECT id FROM datasets WHERE id = ? AND owner_id = ? AND deleted_at IS NOT NULL FOR UPDATE',
            );
            $statement->execute([$id, $ownerId]);
            if ($statement->fetch() === false) {
                return;
            }
            $statement = $this->database->prepare(
                'SELECT storage_path FROM dataset_versions WHERE dataset_id = ?
                 UNION SELECT storage_path FROM visualizations WHERE dataset_id = ? AND storage_path IS NOT NULL',
            );
            $statement->execute([$id, $id]);
            $paths = $statement->fetchAll(\PDO::FETCH_COLUMN);

            $this->run('DELETE FROM visualizations WHERE dataset_id = ?', [$id]);
            $this->run('DELETE FROM processing_jobs WHERE dataset_id = ?', [$id]);
            $this->run('UPDATE dataset_versions SET parent_version_id = NULL WHERE dataset_id = ?', [$id]);
            $this->run('DELETE FROM datasets WHERE id = ?', [$id]);
            $this->audit($ownerId, 'dataset.purged', $id);
        });

        return $paths;
    }

    /** Mismo bloqueo que las carpetas, para que el destino no desaparezca a la vez. */
    private function locked(int $ownerId, callable $work): void
    {
        $this->database->beginTransaction();
        try {
            $this->run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$ownerId]);
            $work();
            $this->database->commit();
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    private function assertFolder(int $ownerId, ?int $folderId): void
    {
        if ($folderId === null) {
            return;
        }
        $statement = $this->database->prepare('SELECT COUNT(*) FROM folders WHERE id = ? AND owner_id = ?');
        $statement->execute([$folderId, $ownerId]);
        if ((int) $statement->fetchColumn() === 0) {
            throw new ImportException('folder', Lang::get('folders.error.target'));
        }
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function run(string $sql, array $parameters): void
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);
        $statement->closeCursor();
    }

    private function audit(int $actorId, string $action, int $datasetId): void
    {
        $this->run(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id) VALUES (?, ?, ?, ?)',
            [$actorId, $action, 'dataset', $datasetId],
        );
    }
}
