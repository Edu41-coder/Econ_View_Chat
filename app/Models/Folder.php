<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Lang;
use App\Core\Model;

/** Carpetas privadas de un usuario. Sin parent_id, la carpeta está en la raíz. */
final class Folder extends Model
{
    public const MAX_DEPTH = 10;
    public const MAX_PER_USER = 1000;
    public const NAME_LENGTH = 100;

    protected string $table = 'folders';

    /** @return array<int, array<string, mixed>> Carpetas por id, en orden alfabético. */
    public function allOf(int $ownerId): array
    {
        $statement = $this->database->prepare(
            'SELECT id, parent_id, name FROM folders WHERE owner_id = :owner_id ORDER BY name, id',
        );
        $statement->execute(['owner_id' => $ownerId]);

        $folders = [];
        foreach ($statement->fetchAll() as $row) {
            $id = (int) $row['id'];
            $folders[$id] = [
                'id' => $id,
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'name' => (string) $row['name'],
            ];
        }

        return $folders;
    }

    public function datasetsIn(int $ownerId, ?int $folderId): array
    {
        $statement = $this->database->prepare(
            'SELECT d.id, d.title, d.updated_at, p.id IS NOT NULL AS in_project,
                    EXISTS (SELECT 1 FROM dataset_shares s WHERE s.dataset_id = d.id AND s.revoked_at IS NULL
                        AND (s.expires_at IS NULL OR s.expires_at > CURRENT_TIMESTAMP)) AS is_shared
             FROM datasets d
             LEFT JOIN projects p ON p.id = d.project_id AND p.deleted_at IS NULL
             WHERE d.owner_id = :owner_id AND d.folder_id <=> :folder_id AND d.deleted_at IS NULL
             ORDER BY d.title, d.id',
        );
        $statement->execute(['owner_id' => $ownerId, 'folder_id' => $folderId]);
        return $statement->fetchAll();
    }

    /**
     * Lo que se exporta en ZIP: conjuntos (con sus versiones) y documentos propios de esas carpetas,
     * o de todas con $folderIds null.
     *
     * @param list<int>|null $folderIds
     * @return array{datasets: list<array>, versions: list<array>, documents: list<array>}
     */
    public function contents(int $ownerId, ?array $folderIds): array
    {
        $where = $folderIds === null ? '' : ' AND folder_id IN (' . implode(',', array_fill(0, max(1, count($folderIds)), '?')) . ')';
        $ids = $folderIds === null ? [] : ($folderIds === [] ? [0] : $folderIds);
        $statement = $this->database->prepare(
            "SELECT d.id, d.folder_id, d.title, d.current_version_id, d.source_reference, d.year_from, d.year_to,
                    c.name_es AS country, s.code AS source_code, s.name AS source
             FROM datasets d INNER JOIN data_sources s ON s.id = d.source_id LEFT JOIN countries c ON c.id = d.country_id
             WHERE d.owner_id = ? AND d.deleted_at IS NULL" . str_replace('folder_id', 'd.folder_id', $where) . ' ORDER BY d.title, d.id',
        );
        $statement->execute([$ownerId, ...$ids]);
        $datasets = $statement->fetchAll();
        $versions = [];
        if ($datasets !== []) {
            $statement = $this->database->prepare(
                'SELECT id, dataset_id, version_number, stage, storage_path, format_code, original_filename, size_bytes
                 FROM dataset_versions WHERE dataset_id IN (' . implode(',', array_fill(0, count($datasets), '?')) . ')
                 ORDER BY dataset_id, version_number',
            );
            $statement->execute(array_column($datasets, 'id'));
            $versions = $statement->fetchAll();
        }
        $statement = $this->database->prepare(
            "SELECT id, folder_id, title, format_code, storage_path, size_bytes FROM documents
             WHERE owner_id = ? AND deleted_at IS NULL$where ORDER BY title, id",
        );
        $statement->execute([$ownerId, ...$ids]);

        return ['datasets' => $datasets, 'versions' => $versions, 'documents' => $statement->fetchAll()];
    }

    public static function children(array $folders, ?int $parentId): array
    {
        return array_values(array_filter(
            $folders,
            static fn (array $folder): bool => $folder['parent_id'] === $parentId,
        ));
    }

    /** Árbol aplanado, con la clave extra depth (1 en el primer nivel). */
    public static function tree(array $folders, ?int $parentId = null, int $depth = 1): array
    {
        $tree = [];
        foreach (self::children($folders, $parentId) as $folder) {
            $tree[] = $folder + ['depth' => $depth];
            array_push($tree, ...self::tree($folders, $folder['id'], $depth + 1));
        }

        return $tree;
    }

    /** De la raíz a la carpeta. */
    public static function path(array $folders, ?int $id): array
    {
        $path = [];
        while ($id !== null && isset($folders[$id])) {
            array_unshift($path, $folders[$id]);
            $id = $folders[$id]['parent_id'];
        }

        return $path;
    }

    /** La carpeta y todas las que contiene. */
    public static function withDescendants(array $folders, int $id): array
    {
        return [$id, ...array_column(self::tree($folders, $id), 'id')];
    }

    public function create(int $ownerId, ?int $parentId, string $name): int
    {
        $name = self::validName($name);

        return $this->locked($ownerId, function (array $folders) use ($ownerId, $parentId, $name): int {
            self::assertTarget($folders, $parentId);
            if (count($folders) >= self::MAX_PER_USER) {
                throw new FolderException(Lang::get('folders.error.limit', ['max' => self::MAX_PER_USER]));
            }
            self::assertDepth(count(self::path($folders, $parentId)) + 1);
            self::assertFree($folders, $parentId, $name);

            $this->run(
                'INSERT INTO folders (owner_id, parent_id, name) VALUES (?, ?, ?)',
                [$ownerId, $parentId, $name],
            );
            $id = (int) $this->database->lastInsertId();
            $this->audit($ownerId, 'folder.created', $id);
            return $id;
        });
    }

    public function rename(int $ownerId, int $id, string $name): void
    {
        $name = self::validName($name);
        $this->locked($ownerId, function (array $folders) use ($ownerId, $id, $name): void {
            self::assertExists($folders, $id);
            self::assertFree($folders, $folders[$id]['parent_id'], $name, $id);
            $this->run('UPDATE folders SET name = ? WHERE id = ? AND owner_id = ?', [$name, $id, $ownerId]);
            $this->audit($ownerId, 'folder.renamed', $id);
        });
    }

    public function move(int $ownerId, int $id, ?int $target): void
    {
        $this->locked($ownerId, function (array $folders) use ($ownerId, $id, $target): void {
            self::assertExists($folders, $id);
            self::assertTarget($folders, $target);
            if ($target !== null && in_array($target, self::withDescendants($folders, $id), true)) {
                throw new FolderException(Lang::get('folders.error.cycle'));
            }
            $height = max([0, ...array_column(self::tree($folders, $id), 'depth')]) + 1;
            self::assertDepth(count(self::path($folders, $target)) + $height);
            self::assertFree($folders, $target, $folders[$id]['name'], $id);
            $this->run('UPDATE folders SET parent_id = ? WHERE id = ? AND owner_id = ?', [$target, $id, $ownerId]);
            $this->audit($ownerId, 'folder.moved', $id);
        });
    }

    /** Borra solo la carpeta: su contenido pasa a la carpeta superior. */
    public function delete(int $ownerId, int $id): void
    {
        $this->locked($ownerId, function (array $folders) use ($ownerId, $id): void {
            self::assertExists($folders, $id);
            $parentId = $folders[$id]['parent_id'];
            $children = self::children($folders, $id);
            unset($folders[$id]);

            foreach ($children as $child) {
                $name = self::freeName($folders, $parentId, $child['name']);
                $this->run(
                    'UPDATE folders SET parent_id = ?, name = ? WHERE id = ? AND owner_id = ?',
                    [$parentId, $name, $child['id'], $ownerId],
                );
                $folders[$child['id']] = ['id' => $child['id'], 'parent_id' => $parentId, 'name' => $name];
            }
            $this->run(
                'UPDATE datasets SET folder_id = ? WHERE folder_id = ? AND owner_id = ?',
                [$parentId, $id, $ownerId],
            );
            $this->run(
                'UPDATE documents SET folder_id = ? WHERE folder_id = ? AND owner_id = ?',
                [$parentId, $id, $ownerId],
            );
            $this->run('DELETE FROM folders WHERE id = ? AND owner_id = ?', [$id, $ownerId]);
            $this->audit($ownerId, 'folder.deleted', $id);
        });
    }

    /** Bloquea las carpetas del usuario para que dos peticiones a la vez no se pisen. */
    private function locked(int $ownerId, callable $work): mixed
    {
        $this->database->beginTransaction();
        try {
            $this->run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$ownerId]);
            $result = $work($this->allOf($ownerId));
            $this->database->commit();
            return $result;
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    /** Comprueba el nombre con las reglas de Windows y lo devuelve. */
    private static function validName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > self::NAME_LENGTH) {
            throw new FolderException(Lang::get('folders.error.name', ['max' => self::NAME_LENGTH]));
        }
        if (preg_match('#[\\\\/:*?"<>|\p{C}]#u', $name)) {
            throw new FolderException(Lang::get('folders.error.characters'));
        }
        if (str_ends_with($name, '.')) {
            throw new FolderException(Lang::get('folders.error.dot'));
        }
        if (preg_match('/\A(CON|PRN|AUX|NUL|COM\d|LPT\d)(\.|\z)/i', $name)) {
            throw new FolderException(Lang::get('folders.error.reserved'));
        }

        return $name;
    }

    private static function freeName(array $folders, ?int $parentId, string $name): string
    {
        $candidate = $name;
        for ($number = 2; self::isTaken($folders, $parentId, $candidate); $number++) {
            $suffix = " ($number)";
            $candidate = mb_substr($name, 0, self::NAME_LENGTH - mb_strlen($suffix)) . $suffix;
        }

        return $candidate;
    }

    private static function isTaken(array $folders, ?int $parentId, string $name, ?int $except = null): bool
    {
        foreach (self::children($folders, $parentId) as $folder) {
            if ($folder['id'] !== $except && mb_strtolower($folder['name']) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    private static function assertFree(array $folders, ?int $parentId, string $name, ?int $except = null): void
    {
        if (self::isTaken($folders, $parentId, $name, $except)) {
            throw new FolderException(Lang::get('folders.error.duplicate', ['name' => $name]));
        }
    }

    private static function assertExists(array $folders, int $id): void
    {
        if (!isset($folders[$id])) {
            throw new FolderException(Lang::get('folders.error.not_found'));
        }
    }

    private static function assertTarget(array $folders, ?int $id): void
    {
        if ($id !== null && !isset($folders[$id])) {
            throw new FolderException(Lang::get('folders.error.target'));
        }
    }

    private static function assertDepth(int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new FolderException(Lang::get('folders.error.depth', ['max' => self::MAX_DEPTH]));
        }
    }

    private function run(string $sql, array $parameters): void
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);
        $statement->closeCursor();
    }

    private function audit(int $actorId, string $action, int $folderId): void
    {
        $this->run(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id) VALUES (?, ?, ?, ?)',
            [$actorId, $action, 'folder', $folderId],
        );
    }
}
