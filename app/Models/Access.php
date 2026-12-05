<?php

declare(strict_types=1);

namespace App\Models;

/** Qué puede hacer un usuario con un conjunto de datos. */
final class Access
{
    public const VIEW = 1;
    public const EDIT = 2;
    public const OWNER = 3;

    /** Expresión SQL con el nivel de acceso al conjunto «d» (0 es ninguno). Usa los valores de values(). */
    public const SQL = "(CASE
        WHEN d.owner_id = ? THEN 3
        WHEN NOT EXISTS (
            SELECT 1 FROM user_roles ur
            INNER JOIN role_permissions rp ON rp.role_id = ur.role_id
            INNER JOIN permissions p ON p.id = rp.permission_id
            WHERE ur.user_id = ? AND p.code = 'datasets.view_shared') THEN 0
        ELSE GREATEST(
            COALESCE((SELECT MAX(IF(s.permission = 'editor', 2, 1)) FROM dataset_shares s
                WHERE s.dataset_id = d.id AND s.shared_with_id = ? AND s.revoked_at IS NULL
                  AND (s.expires_at IS NULL OR s.expires_at > CURRENT_TIMESTAMP)), 0),
            COALESCE((SELECT MAX(IF(pr.owner_id = ? OR pm.permission = 'editor', 2, 1)) FROM projects pr
                LEFT JOIN project_members pm
                    ON pm.project_id = pr.id AND pm.user_id = ? AND pm.accepted_at IS NOT NULL
                WHERE pr.id = d.project_id AND pr.deleted_at IS NULL
                  AND (pr.owner_id = ? OR pm.user_id IS NOT NULL)), 0))
        END)";

    /**
     * Nivel de acceso al documento «doc»: 3 si es suyo, 1 si puede leerlo y 0 si no. Se lee si está compartido con
     * el usuario, si es de un proyecto suyo o si está ligado a un conjunto que puede ver. Usa documentValues().
     */
    public const DOCUMENT_SQL = "(CASE
        WHEN doc.owner_id = ? THEN 3
        WHEN NOT EXISTS (
            SELECT 1 FROM user_roles ur
            INNER JOIN role_permissions rp ON rp.role_id = ur.role_id
            INNER JOIN permissions p ON p.id = rp.permission_id
            WHERE ur.user_id = ? AND p.code = 'datasets.view_shared') THEN 0
        WHEN EXISTS (SELECT 1 FROM document_shares ds
            WHERE ds.document_id = doc.id AND ds.shared_with_id = ? AND ds.revoked_at IS NULL) THEN 1
        WHEN EXISTS (SELECT 1 FROM projects pr
            LEFT JOIN project_members pm ON pm.project_id = pr.id AND pm.user_id = ? AND pm.accepted_at IS NOT NULL
            WHERE pr.id = doc.project_id AND pr.deleted_at IS NULL AND (pr.owner_id = ? OR pm.user_id IS NOT NULL)) THEN 1
        WHEN EXISTS (SELECT 1 FROM datasets d
            WHERE d.id = doc.dataset_id AND d.deleted_at IS NULL AND " . self::SQL . " >= 1) THEN 1
        ELSE 0 END)";

    /** @return list<int> */
    public static function values(int $userId): array
    {
        return array_fill(0, 6, $userId);
    }

    /** @return list<int> */
    public static function documentValues(int $userId): array
    {
        return array_fill(0, 11, $userId);
    }
}
