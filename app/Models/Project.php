<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Lang;
use App\Core\Model;

/** Proyectos: grupos de personas que trabajan con los mismos datos. */
final class Project extends Model
{
    public const NAME_LENGTH = 200;
    public const DESCRIPTION_LENGTH = 2000;
    private const MAX_PER_USER = 100;
    private const MAX_MEMBERS = 100;

    protected string $table = 'projects';

    private const LEVEL = "(CASE WHEN p.owner_id = ? THEN 3
        ELSE COALESCE((SELECT IF(m.permission = 'editor', 2, 1) FROM project_members m
            WHERE m.project_id = p.id AND m.user_id = ? AND m.accepted_at IS NOT NULL), 0) END)";

    /** Proyectos propios o en los que participa, con su nivel de acceso. */
    public function allOf(int $userId, int $minimum = Access::VIEW): array
    {
        return $this->select('', [], $userId, $minimum);
    }

    public function find(int $id, int $userId): ?array
    {
        return $this->select('AND p.id = ?', [$id], $userId, Access::VIEW)[0] ?? null;
    }

    public function members(int $id): array
    {
        $statement = $this->database->prepare(
            'SELECT u.id, u.name, u.email, m.permission FROM project_members m
             INNER JOIN users u ON u.id = m.user_id
             WHERE m.project_id = ? AND m.accepted_at IS NOT NULL ORDER BY u.name, u.id',
        );
        $statement->execute([$id]);
        return $statement->fetchAll();
    }

    public function datasets(int $id): array
    {
        $statement = $this->database->prepare(
            'SELECT d.id, d.title, d.owner_id, u.name AS owner_name FROM datasets d
             INNER JOIN users u ON u.id = d.owner_id
             WHERE d.project_id = ? AND d.deleted_at IS NULL ORDER BY d.title, d.id',
        );
        $statement->execute([$id]);
        return $statement->fetchAll();
    }

    public function create(int $ownerId, string $name, string $description): int
    {
        return $this->transaction(function () use ($ownerId, $name, $description): int {
            $this->run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$ownerId]);
            $statement = $this->database->prepare('SELECT COUNT(*) FROM projects WHERE owner_id = ? AND deleted_at IS NULL');
            $statement->execute([$ownerId]);
            if ((int) $statement->fetchColumn() >= self::MAX_PER_USER) {
                throw new ShareException(Lang::get('projects.error.limit', ['max' => self::MAX_PER_USER]));
            }
            $this->run(
                'INSERT INTO projects (owner_id, name, slug, description) VALUES (?, ?, ?, ?)',
                [$ownerId, $name, bin2hex(random_bytes(16)), $description === '' ? null : $description],
            );
            $id = (int) $this->database->lastInsertId();
            $this->audit($ownerId, 'project.created', 'project', $id);
            return $id;
        });
    }

    public function update(int $ownerId, int $id, string $name, string $description): void
    {
        $this->asOwner($ownerId, $id, function () use ($ownerId, $id, $name, $description): void {
            $this->run(
                'UPDATE projects SET name = ?, description = ? WHERE id = ?',
                [$name, $description === '' ? null : $description, $id],
            );
            $this->audit($ownerId, 'project.updated', 'project', $id);
        });
    }

    /** Borra el proyecto. Cada conjunto sigue siendo de su propietario. */
    public function delete(int $ownerId, int $id): void
    {
        $this->asOwner($ownerId, $id, function () use ($ownerId, $id): void {
            $this->release($id, null);
            $this->run('UPDATE projects SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
            $this->audit($ownerId, 'project.deleted', 'project', $id);
        });
    }

    /** Añade a una persona, o cambia su permiso. */
    public function addMember(int $ownerId, int $id, string $email, string $permission): void
    {
        $this->asOwner($ownerId, $id, function () use ($ownerId, $id, $email, $permission): void {
            $userId = (int) Sharing::recipient($this->database, $email, $ownerId)['id'];
            $statement = $this->database->prepare('SELECT COUNT(*) FROM project_members WHERE project_id = ? AND user_id <> ?');
            $statement->execute([$id, $userId]);
            if ((int) $statement->fetchColumn() >= self::MAX_MEMBERS) {
                throw new ShareException(Lang::get('projects.error.members', ['max' => self::MAX_MEMBERS]));
            }
            $this->run(
                'INSERT INTO project_members (project_id, user_id, permission, invited_by, accepted_at)
                 VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
                 ON DUPLICATE KEY UPDATE permission = VALUES(permission)',
                [$id, $userId, $permission, $ownerId],
            );
            $this->audit($ownerId, 'project.member_set', 'project', $id, ['user_id' => $userId, 'permission' => $permission]);
        });
    }

    /** Quita a una persona: la quita el propietario o se va ella. Sus conjuntos salen con ella. */
    public function removeMember(int $actorId, int $id, int $userId): bool
    {
        return $this->transaction(function () use ($actorId, $id, $userId): bool {
            $project = $this->lock($id);
            if ($project === null || ((int) $project['owner_id'] !== $actorId && $userId !== $actorId)) {
                return false;
            }
            $statement = $this->database->prepare('DELETE FROM project_members WHERE project_id = ? AND user_id = ?');
            $statement->execute([$id, $userId]);
            if ($statement->rowCount() === 0) {
                return false;
            }
            $this->release($id, $userId);
            $this->audit($actorId, 'project.member_removed', 'project', $id, ['user_id' => $userId]);
            return true;
        });
    }

    /** Pone un conjunto propio en un proyecto donde puede editar, o lo saca. */
    public function place(int $ownerId, int $datasetId, ?int $projectId): void
    {
        $this->transaction(function () use ($ownerId, $datasetId, $projectId): void {
            if ($projectId !== null) {
                $this->lock($projectId);
                $project = $this->find($projectId, $ownerId);
                if ($project === null || $project['level'] < Access::EDIT) {
                    throw new ShareException(Lang::get('projects.error.target'));
                }
            }
            $this->run(
                'UPDATE datasets SET project_id = ? WHERE id = ? AND owner_id = ? AND deleted_at IS NULL',
                [$projectId, $datasetId, $ownerId],
            );
            Sharing::refreshVisibility($this->database, $datasetId);
            $this->audit($ownerId, 'dataset.project_changed', 'dataset', $datasetId, ['project_id' => $projectId]);
        });
    }

    /** Saca un conjunto: lo pide su propietario o el del proyecto. */
    public function withdraw(int $actorId, int $id, int $datasetId): bool
    {
        return $this->transaction(function () use ($actorId, $id, $datasetId): bool {
            $statement = $this->database->prepare(
                'UPDATE datasets d INNER JOIN projects p ON p.id = d.project_id SET d.project_id = NULL
                 WHERE d.id = ? AND p.id = ? AND d.deleted_at IS NULL AND (d.owner_id = ? OR p.owner_id = ?)',
            );
            $statement->execute([$datasetId, $id, $actorId, $actorId]);
            if ($statement->rowCount() === 0) {
                return false;
            }
            Sharing::refreshVisibility($this->database, $datasetId);
            $this->audit($actorId, 'dataset.project_changed', 'dataset', $datasetId, ['project_id' => null]);
            return true;
        });
    }

    private function select(string $where, array $parameters, int $userId, int $minimum): array
    {
        $statement = $this->database->prepare(
            'SELECT p.id, p.name, p.description, p.owner_id, u.name AS owner_name, ' . self::LEVEL . " AS level
             FROM projects p INNER JOIN users u ON u.id = p.owner_id
             WHERE p.deleted_at IS NULL $where HAVING level >= ? ORDER BY p.name, p.id",
        );
        $statement->execute([$userId, $userId, ...$parameters, $minimum]);
        return array_map(static function (array $project): array {
            $project['id'] = (int) $project['id'];
            $project['owner_id'] = (int) $project['owner_id'];
            $project['level'] = (int) $project['level'];
            return $project;
        }, $statement->fetchAll());
    }

    /** Saca del proyecto los conjuntos y documentos de una persona, o todos. Incluye los de la papelera. */
    private function release(int $id, ?int $ownerId): void
    {
        $this->run(
            'UPDATE documents SET project_id = NULL, updated_at = updated_at WHERE project_id = ? AND (? IS NULL OR owner_id = ?)',
            [$id, $ownerId, $ownerId],
        );
        $statement = $this->database->prepare('SELECT id FROM datasets WHERE project_id = ? AND (? IS NULL OR owner_id = ?)');
        $statement->execute([$id, $ownerId, $ownerId]);
        foreach ($statement->fetchAll(\PDO::FETCH_COLUMN) as $datasetId) {
            $this->run('UPDATE datasets SET project_id = NULL, updated_at = updated_at WHERE id = ?', [$datasetId]);
            Sharing::refreshVisibility($this->database, (int) $datasetId);
        }
    }

    private function lock(int $id): ?array
    {
        $statement = $this->database->prepare('SELECT id, owner_id FROM projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    private function asOwner(int $ownerId, int $id, callable $work): void
    {
        $this->transaction(function () use ($ownerId, $id, $work): void {
            $project = $this->lock($id);
            if ($project === null || (int) $project['owner_id'] !== $ownerId) {
                throw new ShareException(Lang::get('projects.error.not_found'));
            }
            $work();
        });
    }

    private function transaction(callable $work): mixed
    {
        $this->database->beginTransaction();
        try {
            $result = $work();
            $this->database->commit();
            return $result;
        } catch (\Throwable $exception) {
            $this->database->rollBack();
            throw $exception;
        }
    }

    private function run(string $sql, array $parameters): void
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);
        $statement->closeCursor();
    }

    private function audit(int $actorId, string $action, string $entity, int $id, array $metadata = []): void
    {
        $this->run(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id, metadata_json) VALUES (?, ?, ?, ?, ?)',
            [$actorId, $action, $entity, $id, $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR)],
        );
    }
}
