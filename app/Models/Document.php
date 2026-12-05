<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Lang;
use App\Core\Model;
use App\Services\ImportException;

/**
 * Documentos: PDF, texto, Markdown, Python y cuadernos de Jupyter. Se guardan tal cual y nunca se ejecutan.
 * Solo se leen y se descargan; el propietario los ordena, los liga a un conjunto suyo y los comparte.
 */
final class Document extends Model
{
    /** Formato => tipo MIME con el que se descarga. */
    public const FORMATS = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain',
        'md' => 'text/markdown',
        'py' => 'text/x-python',
        'ipynb' => 'application/x-ipynb+json',
    ];
    public const TITLE_LENGTH = 250;
    private const MAX_SHARES = 100;

    protected string $table = 'documents';

    /** Documento que el usuario puede leer, con su nivel de acceso; con $minimum OWNER, solo si es suyo. */
    public function find(int $id, int $userId, int $minimum = Access::VIEW): ?array
    {
        $statement = $this->database->prepare(
            'SELECT doc.id, doc.owner_id, u.name AS owner_name, doc.project_id, doc.folder_id, doc.dataset_id, doc.title,
                    doc.format_code, doc.storage_path, doc.original_filename, doc.mime_type, doc.size_bytes,
                    doc.checksum_sha256, doc.created_at, ' . Access::DOCUMENT_SQL . ' AS access
             FROM documents doc INNER JOIN users u ON u.id = doc.owner_id
             WHERE doc.id = ? AND doc.deleted_at IS NULL HAVING access >= ?',
        );
        $statement->execute([...Access::documentValues($userId), $id, $minimum]);
        $row = $statement->fetch();
        return $row === false ? null : self::typed($row);
    }

    /** Documentos propios de una carpeta, con quién más puede verlos. */
    public function inFolder(int $ownerId, ?int $folderId): array
    {
        $statement = $this->database->prepare(
            "SELECT doc.id, doc.title, doc.format_code, doc.updated_at, p.id IS NOT NULL AS in_project,
                    EXISTS (SELECT 1 FROM document_shares s WHERE s.document_id = doc.id AND s.revoked_at IS NULL) AS is_shared,
                    COALESCE(d.visibility <> 'private', 0) AS via_dataset
             FROM documents doc
             LEFT JOIN projects p ON p.id = doc.project_id AND p.deleted_at IS NULL
             LEFT JOIN datasets d ON d.id = doc.dataset_id AND d.deleted_at IS NULL
             WHERE doc.owner_id = ? AND doc.folder_id <=> ? AND doc.deleted_at IS NULL
             ORDER BY doc.title, doc.id",
        );
        $statement->execute([$ownerId, $folderId]);
        return $statement->fetchAll();
    }

    /** Documentos ligados a un conjunto que el usuario puede leer. */
    public function ofDataset(int $datasetId, int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT doc.id, doc.title, doc.format_code, doc.size_bytes, doc.storage_path, doc.original_filename,
                    ' . Access::DOCUMENT_SQL . ' AS access
             FROM documents doc WHERE doc.dataset_id = ? AND doc.deleted_at IS NULL
             HAVING access >= ? ORDER BY doc.title, doc.id',
        );
        $statement->execute([...Access::documentValues($userId), $datasetId, Access::VIEW]);
        return array_map(self::typed(...), $statement->fetchAll());
    }

    /** Documentos que otras personas han compartido directamente con el usuario. */
    public function sharedWith(int $userId): array
    {
        $statement = $this->database->prepare(
            'SELECT doc.id, doc.title, doc.format_code, u.name AS owner_name
             FROM document_shares s
             INNER JOIN documents doc ON doc.id = s.document_id
             INNER JOIN users u ON u.id = doc.owner_id
             WHERE s.shared_with_id = ? AND s.revoked_at IS NULL AND doc.deleted_at IS NULL
             ORDER BY doc.title, doc.id',
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public function ofProject(int $projectId): array
    {
        $statement = $this->database->prepare(
            'SELECT doc.id, doc.title, doc.format_code, doc.owner_id, u.name AS owner_name FROM documents doc
             INNER JOIN users u ON u.id = doc.owner_id
             WHERE doc.project_id = ? AND doc.deleted_at IS NULL ORDER BY doc.title, doc.id',
        );
        $statement->execute([$projectId]);
        return $statement->fetchAll();
    }

    /** Personas con acceso directo a un documento propio. */
    public function sharesOf(int $id, int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT s.shared_with_id AS user_id, u.name, u.email FROM document_shares s
             INNER JOIN documents doc ON doc.id = s.document_id
             INNER JOIN users u ON u.id = s.shared_with_id
             WHERE s.document_id = ? AND doc.owner_id = ? AND s.revoked_at IS NULL ORDER BY u.name, u.id',
        );
        $statement->execute([$id, $ownerId]);
        return $statement->fetchAll();
    }

    /** Conjuntos propios a los que se puede ligar un documento. */
    public function datasetChoices(int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT id, title FROM datasets WHERE owner_id = ? AND deleted_at IS NULL ORDER BY title, id',
        );
        $statement->execute([$ownerId]);
        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'title' => $row['title']], $statement->fetchAll());
    }

    /** @param array{title: string, format: string, path: string, filename: string, size: int, checksum: string} $data */
    public function create(int $ownerId, ?int $folderId, array $data): int
    {
        return $this->locked($ownerId, function () use ($ownerId, $folderId, $data): int {
            $this->assertFolder($ownerId, $folderId);
            (new Dataset($this->database))->assertQuota($ownerId, $data['size']);
            $this->run(
                'INSERT INTO documents (owner_id, folder_id, title, format_code, storage_path, original_filename, mime_type,
                     size_bytes, checksum_sha256) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$ownerId, $folderId, $data['title'], $data['format'], $data['path'], $data['filename'],
                    self::FORMATS[$data['format']], $data['size'], $data['checksum']],
            );
            $id = (int) $this->database->lastInsertId();
            $this->audit($ownerId, 'document.uploaded', $id);
            return $id;
        });
    }

    public function rename(int $ownerId, int $id, string $title): void
    {
        $this->run('UPDATE documents SET title = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL', [$title, $id, $ownerId]);
        $this->audit($ownerId, 'document.renamed', $id);
    }

    public function move(int $ownerId, int $id, ?int $folderId): void
    {
        $this->locked($ownerId, function () use ($ownerId, $id, $folderId): void {
            $this->assertFolder($ownerId, $folderId);
            $this->run('UPDATE documents SET folder_id = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL', [$folderId, $id, $ownerId]);
            $this->audit($ownerId, 'document.moved', $id);
        });
    }

    /** Liga el documento a un conjunto propio, o lo deja suelto. */
    public function link(int $ownerId, int $id, ?int $datasetId): void
    {
        $this->locked($ownerId, function () use ($ownerId, $id, $datasetId): void {
            if ($datasetId !== null && !in_array($datasetId, array_column($this->datasetChoices($ownerId), 'id'), true)) {
                throw new ShareException(Lang::get('datasets.error.not_found'));
            }
            $this->run('UPDATE documents SET dataset_id = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL', [$datasetId, $id, $ownerId]);
            $this->audit($ownerId, 'document.linked', $id, ['dataset_id' => $datasetId]);
        });
    }

    /** Pone el documento en un proyecto donde el propietario puede editar, o lo saca. */
    public function place(int $ownerId, int $id, ?int $projectId): void
    {
        $this->locked($ownerId, function () use ($ownerId, $id, $projectId): void {
            if ($projectId !== null) {
                $project = (new Project($this->database))->find($projectId, $ownerId);
                if ($project === null || $project['level'] < Access::EDIT) {
                    throw new ShareException(Lang::get('projects.error.target'));
                }
            }
            $this->run('UPDATE documents SET project_id = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL', [$projectId, $id, $ownerId]);
            $this->audit($ownerId, 'document.project_changed', $id, ['project_id' => $projectId]);
        });
    }

    /** Saca el documento de un proyecto: lo pide su propietario o el del proyecto. */
    public function withdraw(int $actorId, int $projectId, int $id): bool
    {
        $statement = $this->database->prepare(
            'UPDATE documents doc INNER JOIN projects p ON p.id = doc.project_id SET doc.project_id = NULL
             WHERE doc.id = ? AND p.id = ? AND doc.deleted_at IS NULL AND (doc.owner_id = ? OR p.owner_id = ?)',
        );
        $statement->execute([$id, $projectId, $actorId, $actorId]);
        if ($statement->rowCount() === 0) {
            return false;
        }
        $this->audit($actorId, 'document.project_changed', $id, ['project_id' => null]);
        return true;
    }

    public function grant(int $ownerId, int $id, string $email): void
    {
        $this->locked($ownerId, function () use ($ownerId, $id, $email): void {
            $userId = (int) Sharing::recipient($this->database, $email, $ownerId)['id'];
            $statement = $this->database->prepare(
                'SELECT COUNT(*) FROM document_shares WHERE document_id = ? AND revoked_at IS NULL AND shared_with_id <> ?',
            );
            $statement->execute([$id, $userId]);
            if ((int) $statement->fetchColumn() >= self::MAX_SHARES) {
                throw new ShareException(Lang::get('sharing.error.limit', ['max' => self::MAX_SHARES]));
            }
            $this->run(
                'INSERT INTO document_shares (document_id, shared_with_id, shared_by_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE shared_by_id = VALUES(shared_by_id), created_at = CURRENT_TIMESTAMP, revoked_at = NULL',
                [$id, $userId, $ownerId],
            );
            $this->audit($ownerId, 'document.shared', $id, ['user_id' => $userId]);
        });
    }

    /** Quita el acceso. Lo puede pedir el propietario o la propia persona. */
    public function revoke(int $actorId, int $id, int $userId): bool
    {
        $statement = $this->database->prepare(
            'UPDATE document_shares s INNER JOIN documents doc ON doc.id = s.document_id
             SET s.revoked_at = CURRENT_TIMESTAMP
             WHERE s.document_id = ? AND s.shared_with_id = ? AND s.revoked_at IS NULL AND (doc.owner_id = ? OR s.shared_with_id = ?)',
        );
        $statement->execute([$id, $userId, $actorId, $actorId]);
        if ($statement->rowCount() === 0) {
            return false;
        }
        $this->audit($actorId, 'document.unshared', $id, ['user_id' => $userId]);
        return true;
    }

    public function softDelete(int $ownerId, int $id): void
    {
        $this->run('UPDATE documents SET deleted_at = CURRENT_TIMESTAMP WHERE id = ? AND owner_id = ? AND deleted_at IS NULL', [$id, $ownerId]);
        $this->audit($ownerId, 'document.deleted', $id);
    }

    public function trashOf(int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT id, title, format_code, size_bytes FROM documents WHERE owner_id = ? AND deleted_at IS NOT NULL
             ORDER BY deleted_at DESC, id DESC',
        );
        $statement->execute([$ownerId]);
        return $statement->fetchAll();
    }

    public function restore(int $ownerId, int $id): bool
    {
        $statement = $this->database->prepare(
            'UPDATE documents SET deleted_at = NULL WHERE id = ? AND owner_id = ? AND deleted_at IS NOT NULL',
        );
        $statement->execute([$id, $ownerId]);
        if ($statement->rowCount() === 0) {
            return false;
        }
        $this->audit($ownerId, 'document.restored', $id);
        return true;
    }

    /** Borra para siempre un documento de la papelera. Devuelve su archivo, o null si no estaba en la papelera. */
    public function purge(int $ownerId, int $id): ?string
    {
        return $this->locked($ownerId, function () use ($ownerId, $id): ?string {
            $statement = $this->database->prepare(
                'SELECT storage_path FROM documents WHERE id = ? AND owner_id = ? AND deleted_at IS NOT NULL FOR UPDATE',
            );
            $statement->execute([$id, $ownerId]);
            $path = $statement->fetchColumn();
            if ($path === false) {
                return null;
            }
            $this->run('DELETE FROM documents WHERE id = ?', [$id]);
            $this->audit($ownerId, 'document.purged', $id);
            return (string) $path;
        });
    }

    private static function typed(array $row): array
    {
        foreach (['id', 'owner_id', 'access', 'size_bytes'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        foreach (['project_id', 'folder_id', 'dataset_id'] as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = $row[$key] === null ? null : (int) $row[$key];
            }
        }
        return $row;
    }

    /** Mismo bloqueo que las carpetas y los conjuntos, para que el destino no desaparezca a la vez. */
    private function locked(int $ownerId, callable $work): mixed
    {
        $this->database->beginTransaction();
        try {
            $this->run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$ownerId]);
            $result = $work();
            $this->database->commit();
            return $result;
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

    private function run(string $sql, array $parameters): void
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);
        $statement->closeCursor();
    }

    private function audit(int $actorId, string $action, int $id, array $metadata = []): void
    {
        $this->run(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id, metadata_json) VALUES (?, ?, ?, ?, ?)',
            [$actorId, $action, 'document', $id, $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR)],
        );
    }
}
