<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/**
 * Conversaciones con Claude. Cada una solo es visible para su usuario.
 * Las de un conjunto (dataset_id) solo las usan su propietario y los miembros de su proyecto.
 */
final class Chat extends Model
{
    public const MAX_QUESTION = 2000;
    public const HISTORY_MESSAGES = 20;
    public const LIST_LIMIT = 50;

    /**
     * Conversaciones del chat general o, con $datasetId, las de ese conjunto.
     *
     * @return list<array{id: int, title: string, updated_at: string, version_number: ?int}>
     */
    public function conversations(int $userId, ?int $datasetId = null): array
    {
        $statement = $this->database->prepare(
            'SELECT c.id, c.title, c.updated_at, v.version_number FROM chat_conversations c
             LEFT JOIN dataset_versions v ON v.id = c.version_id
             WHERE c.user_id = ? AND c.deleted_at IS NULL AND c.dataset_id <=> ?
             ORDER BY c.updated_at DESC, c.id DESC LIMIT ' . self::LIST_LIMIT,
        );
        $statement->execute([$userId, $datasetId]);
        return $statement->fetchAll();
    }

    /**
     * Solo devuelve la conversación si es del usuario, no está borrada y es del chat general
     * o, con $datasetId, de ese conjunto.
     */
    public function find(int $userId, int $id, ?int $datasetId = null): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id, title, dataset_id, version_id, created_at, updated_at FROM chat_conversations
             WHERE id = ? AND user_id = ? AND deleted_at IS NULL AND dataset_id <=> ?',
        );
        $statement->execute([$id, $userId, $datasetId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $row['dataset_id'] = $row['dataset_id'] === null ? null : (int) $row['dataset_id'];
        $row['version_id'] = $row['version_id'] === null ? null : (int) $row['version_id'];
        return $row;
    }

    /** Conjunto de una conversación propia, sea cual sea, para saber adónde volver al borrarla. */
    public function datasetOf(int $userId, int $id): ?int
    {
        $statement = $this->database->prepare(
            'SELECT dataset_id FROM chat_conversations WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
        );
        $statement->execute([$id, $userId]);
        $value = $statement->fetchColumn();
        return $value === false || $value === null ? null : (int) $value;
    }

    /**
     * Si el usuario puede hablar con Claude sobre el conjunto: es su propietario, o es el propietario o un miembro
     * aceptado de su proyecto. Una compartición directa no basta: los datos son de otro y no se envían por él.
     */
    public function datasetAllowed(int $userId, int $datasetId): bool
    {
        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM datasets d
             WHERE d.id = ? AND d.deleted_at IS NULL AND (d.owner_id = ? OR EXISTS (
                SELECT 1 FROM projects pr
                LEFT JOIN project_members pm ON pm.project_id = pr.id AND pm.user_id = ? AND pm.accepted_at IS NOT NULL
                WHERE pr.id = d.project_id AND pr.deleted_at IS NULL AND (pr.owner_id = ? OR pm.user_id IS NOT NULL)))',
        );
        $statement->execute([$datasetId, $userId, $userId, $userId]);
        return (int) $statement->fetchColumn() === 1;
    }

    /** Versión de un conjunto, con lo necesario para leer su archivo. */
    public function version(int $datasetId, int $versionId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id, version_number, stage, storage_path, checksum_sha256, format_code, profile_json
             FROM dataset_versions WHERE id = ? AND dataset_id = ?',
        );
        $statement->execute([$versionId, $datasetId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $row['profile'] = json_decode((string) $row['profile_json'], true) ?: [];
        unset($row['profile_json']);
        return $row;
    }

    /** @return list<array{id: int, role: string, content: string, sources: list<array{url: string, title: string}>, created_at: string}> */
    public function messages(int $conversationId): array
    {
        $statement = $this->database->prepare(
            'SELECT m.id, m.role, m.content, m.sources_json, m.created_at, m.visualization_id, z.title AS chart_title
             FROM chat_messages m LEFT JOIN visualizations z ON z.id = m.visualization_id
             WHERE m.conversation_id = ? ORDER BY m.id',
        );
        $statement->execute([$conversationId]);
        $documents = $this->documentsOf($conversationId);
        $messages = [];
        foreach ($statement->fetchAll() as $row) {
            $sources = $row['sources_json'] === null ? [] : json_decode((string) $row['sources_json'], true);
            $row['sources'] = is_array($sources) ? $sources : [];
            $row['documents'] = array_column($documents[(int) $row['id']] ?? [], 'title');
            unset($row['sources_json']);
            $messages[] = $row;
        }

        return $messages;
    }

    /**
     * Documentos adjuntos a las preguntas de una conversación, por mensaje.
     *
     * @return array<int, list<array{id: int, title: string}>>
     */
    private function documentsOf(int $conversationId): array
    {
        $statement = $this->database->prepare(
            'SELECT md.message_id, d.id, d.title FROM chat_message_documents md
             INNER JOIN chat_messages m ON m.id = md.message_id
             INNER JOIN documents d ON d.id = md.document_id
             WHERE m.conversation_id = ? ORDER BY d.title, d.id',
        );
        $statement->execute([$conversationId]);
        $documents = [];
        foreach ($statement->fetchAll() as $row) {
            $documents[(int) $row['message_id']][] = ['id' => (int) $row['id'], 'title' => $row['title']];
        }

        return $documents;
    }

    /**
     * Últimos mensajes, en orden, para dar contexto a Claude: el texto escrito en el chat y, en el chat de un conjunto,
     * el gráfico y los documentos que acompañaban a cada pregunta.
     *
     * @return list<array{role: string, content: string, visualization_id: ?int, document_ids: list<int>}>
     */
    public function history(int $conversationId): array
    {
        $documents = $this->documentsOf($conversationId);
        $statement = $this->database->prepare(
            'SELECT id, role, content, visualization_id FROM chat_messages WHERE conversation_id = ?
             ORDER BY id DESC LIMIT ' . self::HISTORY_MESSAGES,
        );
        $statement->execute([$conversationId]);
        $rows = array_reverse($statement->fetchAll());
        // La API necesita que la conversación empiece con el usuario.
        while ($rows !== [] && $rows[0]['role'] !== 'user') {
            array_shift($rows);
        }

        return array_map(static fn (array $row): array => [
            'role' => $row['role'],
            'content' => $row['content'],
            'visualization_id' => $row['visualization_id'] === null ? null : (int) $row['visualization_id'],
            'document_ids' => array_column($documents[(int) $row['id']] ?? [], 'id'),
        ], $rows);
    }

    public function usedToday(int $userId): int
    {
        $statement = $this->database->prepare(
            'SELECT questions FROM chat_usage WHERE user_id = ? AND usage_date = CURRENT_DATE',
        );
        $statement->execute([$userId]);
        return (int) $statement->fetchColumn();
    }

    /** Reserva una pregunta del día. Devuelve false si ya se llegó al límite. */
    public function reserve(int $userId, int $limit): bool
    {
        $this->database->prepare(
            'INSERT IGNORE INTO chat_usage (user_id, usage_date) VALUES (?, CURRENT_DATE)',
        )->execute([$userId]);
        $statement = $this->database->prepare(
            'UPDATE chat_usage SET questions = questions + 1
             WHERE user_id = ? AND usage_date = CURRENT_DATE AND questions < ?',
        );
        $statement->execute([$userId, $limit]);
        return $statement->rowCount() === 1;
    }

    /** Devuelve la pregunta reservada cuando Claude no llegó a gastar nada. */
    public function release(int $userId): void
    {
        $this->database->prepare(
            'UPDATE chat_usage SET questions = questions - 1
             WHERE user_id = ? AND usage_date = CURRENT_DATE AND questions > 0',
        )->execute([$userId]);
    }

    /** @param array{searches: int, input_tokens: int, output_tokens: int} $usage */
    public function addUsage(int $userId, array $usage): void
    {
        $this->database->prepare(
            'UPDATE chat_usage SET web_searches = web_searches + ?, input_tokens = input_tokens + ?,
             output_tokens = output_tokens + ? WHERE user_id = ? AND usage_date = CURRENT_DATE',
        )->execute([$usage['searches'], $usage['input_tokens'], $usage['output_tokens'], $userId]);
    }

    /** Evita que un usuario lance dos preguntas a la vez. */
    public function lock(int $userId): bool
    {
        $statement = $this->database->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute(['econ_view_chat_user_' . $userId]);
        return (int) $statement->fetchColumn() === 1;
    }

    public function unlock(int $userId): void
    {
        $this->database->prepare('SELECT RELEASE_LOCK(?)')->execute(['econ_view_chat_user_' . $userId]);
    }

    /**
     * Guarda la pregunta y la respuesta juntas. Si no hay conversación, la crea; con $data, ligada a ese conjunto
     * y versión.
     *
     * @param array{text: string, sources: list<array{url: string, title: string}>, searches: int, code_runs?: int, input_tokens: int, output_tokens: int} $answer
     * @param array{dataset_id: int, version_id: int, visualization_id: ?int, file: bool, documents: list<int>}|null $data Qué se envió a Claude.
     */
    public function save(int $userId, ?int $conversationId, string $question, array $answer, ?array $data = null): int
    {
        $this->database->beginTransaction();
        try {
            if ($conversationId === null) {
                $this->database->prepare('INSERT INTO chat_conversations (user_id, dataset_id, version_id, title) VALUES (?, ?, ?, ?)')
                    ->execute([$userId, $data['dataset_id'] ?? null, $data['version_id'] ?? null, self::title($question)]);
                $conversationId = (int) $this->database->lastInsertId();
                $this->audit($userId, 'chat.conversation_created', $conversationId);
            } else {
                $this->database->prepare('UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$conversationId]);
            }
            $insert = $this->database->prepare(
                'INSERT INTO chat_messages (conversation_id, role, visualization_id, content, sources_json, web_searches, input_tokens, output_tokens)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            );
            $insert->execute([$conversationId, 'user', $data['visualization_id'] ?? null, $question, null, 0, 0, 0]);
            $questionId = (int) $this->database->lastInsertId();
            $attach = $this->database->prepare('INSERT INTO chat_message_documents (message_id, document_id) VALUES (?, ?)');
            foreach ($data['documents'] ?? [] as $documentId) {
                $attach->execute([$questionId, $documentId]);
            }
            $insert->execute([
                $conversationId,
                'assistant',
                null,
                $answer['text'],
                $answer['sources'] === [] ? null : json_encode($answer['sources'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $answer['searches'],
                $answer['input_tokens'],
                $answer['output_tokens'],
            ]);
            // Solo cifras de uso y qué datos se enviaron: nunca el texto de la pregunta, de la respuesta ni de los datos.
            $metadata = ['web_searches' => $answer['searches']];
            if ($data !== null) {
                $metadata += [
                    'dataset_id' => $data['dataset_id'],
                    'version_id' => $data['version_id'],
                    'visualization_id' => $data['visualization_id'],
                    'full_file_sent' => $data['file'],
                    'documents' => count($data['documents'] ?? []),
                    'code_runs' => $answer['code_runs'] ?? 0,
                ];
            }
            $this->audit($userId, $data === null ? 'chat.question' : 'chat.dataset_question', $conversationId, $metadata);
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }

        return $conversationId;
    }

    public function delete(int $userId, int $id): bool
    {
        $statement = $this->database->prepare(
            'UPDATE chat_conversations SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
        );
        $statement->execute([$id, $userId]);
        if ($statement->rowCount() !== 1) {
            return false;
        }
        $this->audit($userId, 'chat.conversation_deleted', $id);
        return true;
    }

    public static function title(string $question): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $question) ?? '');
        return mb_strlen($title) > 80 ? rtrim(mb_substr($title, 0, 79)) . '…' : $title;
    }

    private function audit(int $userId, string $action, int $id, array $metadata = []): void
    {
        $this->database->prepare(
            'INSERT INTO audit_events (actor_id, action, entity_type, entity_id, metadata_json) VALUES (?, ?, ?, ?, ?)',
        )->execute([$userId, $action, 'chat_conversation', $id, $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR)]);
    }
}
