<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Buscador de los conjuntos que el usuario puede ver. */
final class Search extends Model
{
    /** Resultados como máximo; la tabla los pagina y ordena en el navegador. */
    public const MAX_RESULTS = 1000;
    public const DEFAULT_COUNTRY = 'BO';

    protected string $table = 'datasets';

    /** Países por código, en orden alfabético. */
    public function countries(): array
    {
        $rows = $this->database->query('SELECT iso2, id, name_es FROM countries WHERE is_active = 1 ORDER BY name_es')->fetchAll();
        return array_column($rows, null, 'iso2');
    }

    /** Fuentes por código. La carga manual equivale a no indicar ninguna. */
    public function sources(): array
    {
        $rows = $this->database->query(
            "SELECT code, id, name FROM data_sources WHERE is_active = 1 ORDER BY code = 'manual-upload', name",
        )->fetchAll();
        return array_column($rows, null, 'code');
    }

    /**
     * @param array{q: string, format: string, country: string, year: ?int, source: string} $filters
     * @return array{total: int, rows: list<array>}
     */
    public function find(int $userId, array $filters): array
    {
        $where = ['d.deleted_at IS NULL', Access::SQL . ' >= ?'];
        $values = [...Access::values($userId), Access::VIEW];
        foreach (preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%' . addcslashes($word, '\\%_') . '%';
            $where[] = '(d.title LIKE ? OR v.original_filename LIKE ?)';
            array_push($values, $like, $like);
        }
        if ($filters['format'] !== '') {
            $where[] = 'v.format_code = ?';
            $values[] = $filters['format'];
        }
        if ($filters['country'] !== '') {
            // Un conjunto sin país puede ser del país predeterminado.
            $where[] = $filters['country'] === self::DEFAULT_COUNTRY ? '(c.iso2 = ? OR c.id IS NULL)' : 'c.iso2 = ?';
            $values[] = $filters['country'];
        }
        if ($filters['year'] !== null) {
            $where[] = 'd.year_from <= ? AND COALESCE(d.year_to, d.year_from) >= ?';
            array_push($values, $filters['year'], $filters['year']);
        }
        if ($filters['source'] !== '') {
            $where[] = 's.code = ?';
            $values[] = $filters['source'];
        }
        $from = 'FROM datasets d
             INNER JOIN users u ON u.id = d.owner_id
             INNER JOIN data_sources s ON s.id = d.source_id
             INNER JOIN dataset_versions v ON v.id = d.current_version_id AND v.dataset_id = d.id
             LEFT JOIN countries c ON c.id = d.country_id
             WHERE ' . implode(' AND ', $where);

        $statement = $this->database->prepare("SELECT COUNT(*) $from");
        $statement->execute($values);
        $total = (int) $statement->fetchColumn();
        $statement = $this->database->prepare(
            "SELECT d.id, d.title, d.owner_id, u.name AS owner_name, v.format_code, c.name_es AS country,
                    d.year_from, d.year_to, s.code AS source_code, s.name AS source
             $from ORDER BY d.title, d.id LIMIT " . self::MAX_RESULTS,
        );
        $statement->execute($values);
        return ['total' => $total, 'rows' => $statement->fetchAll()];
    }
}
