<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Response;
use App\Core\Security;
use App\Models\Access;
use App\Models\Chart;
use App\Models\Chat;
use App\Models\Dataset;
use App\Models\Document;
use App\Services\ChatException;
use App\Services\Markdown;
use App\Services\ChatUsedException;
use App\Services\ClaudeChat;
use App\Services\DatasetChatContext;
use App\Services\DatasetStorage;
use App\Services\DocumentChatBlock;

/**
 * Chat con Claude. El general busca datos económicos en la web; el de un conjunto, además, interpreta sus datos
 * y gráficos. Cada usuario solo ve sus conversaciones.
 */
final class ChatController extends Controller
{
    private const DRAFT = '_chat_draft';

    public function index(): void
    {
        $this->page(null);
    }

    public function show(): void
    {
        $conversation = (new Chat())->find((int) Auth::id(), (int) $this->request->parameter('id'));
        if ($conversation === null) {
            throw $this->notFound();
        }
        $this->page($conversation);
    }

    public function ask(): void
    {
        $userId = (int) Auth::id();
        $model = new Chat();
        $conversationId = $this->request->parameter('id');
        $conversationId = $conversationId === null ? null : (int) $conversationId;
        if ($conversationId !== null && $model->find($userId, $conversationId) === null) {
            throw $this->notFound();
        }
        $back = $conversationId === null ? '/chat' : '/chat/' . $conversationId;
        $question = $this->question($back);

        $this->start($model, $userId, $back, $question);
        $history = $conversationId === null ? [] : $model->history($conversationId);
        $history[] = ['role' => 'user', 'content' => $question];
        $answer = $this->reply($model, $userId, $back, $question, $history);

        $this->finish($model, $userId, $conversationId, $question, $answer, null, '/chat/{id}#last');
    }

    /** Pregunta sobre un conjunto. Se envían su resumen, una muestra, la tabla completa, el gráfico y los documentos elegidos. */
    public function askDataset(): void
    {
        $userId = (int) Auth::id();
        $model = new Chat();
        $dataset = $this->datasetOrFail($model, $userId);
        $datasetId = (int) $dataset['id'];
        $conversationId = $this->request->parameter('chat');
        $conversation = null;
        if ($conversationId !== null) {
            $conversation = $model->find($userId, (int) $conversationId, $datasetId) ?? throw $this->notFound();
        }
        $back = "/datasets/$datasetId" . ($conversation === null ? '' : '?chat=' . $conversation['id']) . '#chat';
        $question = $this->question($back);

        if ($conversation === null && $this->request->post('consent') !== '1') {
            $this->fail($back, Lang::get('chat.data.error.consent'), $question);
        }
        $chartId = null;
        $image = null;
        $chosen = trim((string) (is_string($this->request->post('chart')) ? $this->request->post('chart') : ''));
        if ($chosen !== '') {
            $chart = ctype_digit($chosen) ? (new Chart())->find((int) $chosen, $userId) : null;
            if ($chart === null || (int) $chart['dataset_id'] !== $datasetId) {
                $this->fail($back, Lang::get('chat.data.error.chart'), $question);
            }
            $chartId = (int) $chart['id'];
            $image = self::image($chart);
        }
        $version = $model->version($datasetId, $conversation['version_id'] ?? (int) $dataset['version_id']);
        if ($version === null) {
            $this->fail($back, Lang::get('chat.data.error.version'), $question);
        }
        [$documentIds, $documents] = $this->chosenDocuments($back, $question, $userId, $datasetId);

        $this->start($model, $userId, $back, $question);
        try {
            $context = DatasetChatContext::build($dataset, $version);
        } catch (ChatException $e) {
            $model->release($userId);
            $model->unlock($userId);
            $this->fail($back, Lang::get($e->getMessage()), $question, true);
        }
        $messages = $conversation === null ? [] : $model->history((int) $conversation['id']);
        $earlier = $this->earlierDocuments($messages, $documentIds, $userId, $datasetId);
        $history = [];
        foreach ($messages as $index => $message) {
            $history[] = [
                'role' => $message['role'],
                'content' => $message['content'],
                'image' => $message['visualization_id'] === null ? null : $this->chartImage($message['visualization_id'], $userId, $datasetId),
                'documents' => $earlier[$index] ?? [],
            ];
        }
        $history[] = ['role' => 'user', 'content' => $question, 'image' => $image, 'documents' => $documents];
        $answer = $this->reply($model, $userId, $back, $question, $history, $context);

        $this->finish($model, $userId, $conversation === null ? null : (int) $conversation['id'], $question, $answer, [
            'dataset_id' => $datasetId,
            'version_id' => (int) $version['id'],
            'visualization_id' => $chartId,
            'file' => $context['csv'] !== null,
            'documents' => $documentIds,
        ], "/datasets/$datasetId?chat={id}#chat-last");
    }

    public function destroy(): void
    {
        $userId = (int) Auth::id();
        $id = (int) $this->request->parameter('id');
        $model = new Chat();
        $datasetId = $model->datasetOf($userId, $id);
        if (!$model->delete($userId, $id)) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('chat.deleted'), true);
        Response::redirect($datasetId === null ? '/chat' : "/datasets/$datasetId#chat");
    }

    /**
     * Datos del panel de chat en la página de un conjunto, o null si el usuario no puede usarlo.
     *
     * @param mixed $selected Identificador de la conversación pedida en la dirección.
     */
    public static function panel(array $dataset, mixed $selected): ?array
    {
        $userId = (int) Auth::id();
        $model = new Chat();
        if (!Auth::hasPermission('chat.use') || !$model->datasetAllowed($userId, (int) $dataset['id'])) {
            return null;
        }
        $conversation = null;
        $messages = [];
        if (is_string($selected) && ctype_digit($selected)) {
            $conversation = $model->find($userId, (int) $selected, (int) $dataset['id']);
        }
        if ($conversation !== null) {
            $markdown = new Markdown();
            foreach ($model->messages((int) $conversation['id']) as $message) {
                $message['html'] = $message['role'] === 'assistant' ? $markdown->toHtml($message['content']) : null;
                $messages[] = $message;
            }
            $conversation['version'] = $model->version((int) $dataset['id'], (int) $conversation['version_id']);
        }
        $draft = $_SESSION[self::DRAFT] ?? '';
        unset($_SESSION[self::DRAFT]);
        $limit = self::dailyLimit();

        return [
            'conversations' => $model->conversations($userId, (int) $dataset['id']),
            'conversation' => $conversation,
            'messages' => $messages,
            'draft' => is_string($draft) ? $draft : '',
            'remaining' => max(0, $limit - $model->usedToday($userId)),
            'limit' => $limit,
            'configured' => (new ClaudeChat())->configured(),
            'maxMb' => (int) (DatasetChatContext::maxBytes() / 1024 / 1024),
        ];
    }

    private function page(?array $conversation): void
    {
        $userId = (int) Auth::id();
        $model = new Chat();
        $markdown = new Markdown();
        $messages = [];
        if ($conversation !== null) {
            foreach ($model->messages((int) $conversation['id']) as $message) {
                $message['html'] = $message['role'] === 'assistant' ? $markdown->toHtml($message['content']) : null;
                $messages[] = $message;
            }
        }
        $draft = $_SESSION[self::DRAFT] ?? '';
        unset($_SESSION[self::DRAFT]);
        $limit = self::dailyLimit();

        $breadcrumbs = [['label' => Lang::get('chat.title'), 'url' => $conversation === null ? null : '/chat', 'icon' => 'chat']];
        if ($conversation !== null) {
            $breadcrumbs[] = ['label' => $conversation['title'], 'url' => null];
        }
        $this->render('chat/index', [
            'title' => $conversation['title'] ?? Lang::get('chat.title'),
            'breadcrumbs' => $breadcrumbs,
            'conversations' => $model->conversations($userId),
            'conversation' => $conversation,
            'messages' => $messages,
            'draft' => is_string($draft) ? $draft : '',
            'remaining' => max(0, $limit - $model->usedToday($userId)),
            'limit' => $limit,
            'configured' => (new ClaudeChat())->configured(),
        ]);
    }

    private function question(string $back): string
    {
        $question = $this->request->post('question');
        $question = is_string($question) ? trim(str_replace("\r\n", "\n", $question)) : '';
        if ($question === '' || !mb_check_encoding($question, 'UTF-8') || mb_strlen($question) > Chat::MAX_QUESTION) {
            $this->fail($back, Lang::get('chat.error.question', ['max' => Chat::MAX_QUESTION]), $question);
        }

        return $question;
    }

    /** Reserva la pregunta del día y deja la petición lista para esperar a Claude. */
    private function start(Chat $model, int $userId, string $back, string $question): void
    {
        if (!(new ClaudeChat())->configured()) {
            $this->fail($back, Lang::get('chat.error.not_configured'), $question);
        }
        if (!$model->lock($userId)) {
            $this->fail($back, Lang::get('chat.error.running'), $question);
        }
        if (!$model->reserve($userId, self::dailyLimit())) {
            $model->unlock($userId);
            $this->fail($back, Lang::get('chat.error.limit', ['limit' => self::dailyLimit()]), $question);
        }

        // Claude puede tardar un par de minutos. Se libera la sesión para que el resto de la app siga respondiendo,
        // y la respuesta se guarda aunque el usuario cierre la página.
        session_write_close();
        ignore_user_abort(true);
        set_time_limit(1800);
    }

    private function reply(Chat $model, int $userId, string $back, string $question, array $history, ?array $context = null): array
    {
        try {
            return (new ClaudeChat())->reply($history, $context);
        } catch (ChatUsedException $e) {
            $model->addUsage($userId, $e->usage);
            $model->unlock($userId);
            $this->fail($back, Lang::get($e->getMessage()), $question, true);
        } catch (ChatException $e) {
            $model->release($userId);
            $model->unlock($userId);
            $this->fail($back, Lang::get($e->getMessage()), $question, true);
        }
    }

    /** Guarda la respuesta y vuelve a la conversación. $target lleva {id} en lugar del número de la conversación. */
    private function finish(Chat $model, int $userId, ?int $conversationId, string $question, array $answer, ?array $data, string $target): never
    {
        try {
            $model->addUsage($userId, $answer);
            $conversationId = $model->save($userId, $conversationId, $question, $answer, $data);
        } finally {
            $model->unlock($userId);
        }

        Security::startSession();
        if ($answer['incomplete']) {
            Flash::add('error', Lang::get('chat.incomplete'));
        }
        Response::redirect(str_replace('{id}', (string) $conversationId, $target));
    }

    private function datasetOrFail(Chat $model, int $userId): array
    {
        $id = filter_var($this->request->parameter('id'), FILTER_VALIDATE_INT);
        $dataset = $id === false ? null : (new Dataset())->findAccessible($id, $userId, Access::VIEW);
        if ($dataset === null || !$model->datasetAllowed($userId, (int) $dataset['id'])) {
            throw new HttpException(Lang::get('datasets.error.not_found'), 404);
        }

        return $dataset;
    }

    /**
     * Documentos marcados para la pregunta: deben estar ligados a este conjunto y el usuario debe poder leerlos.
     *
     * @return array{0: list<int>, 1: list<array>} Sus identificadores y sus bloques para Claude.
     */
    private function chosenDocuments(string $back, string $question, int $userId, int $datasetId): array
    {
        $posted = $this->request->post('documents');
        $chosen = is_array($posted) ? array_values(array_unique(array_filter($posted, static fn (mixed $value): bool => is_string($value) && ctype_digit($value)))) : [];
        if (count($chosen) > DocumentChatBlock::MAX_DOCUMENTS) {
            $this->fail($back, Lang::get('chat.data.error.documents', ['max' => DocumentChatBlock::MAX_DOCUMENTS]), $question);
        }
        $ids = [];
        $blocks = [];
        foreach ($chosen as $value) {
            $document = (new Document())->find((int) $value, $userId);
            if ($document === null || $document['dataset_id'] !== $datasetId) {
                $this->fail($back, Lang::get('chat.data.error.document'), $question);
            }
            try {
                $blocks[] = DocumentChatBlock::of($document);
            } catch (ChatException $e) {
                $this->fail($back, Lang::get($e->getMessage(), ['title' => $document['title']]), $question);
            }
            $ids[] = $document['id'];
        }

        return [$ids, $blocks];
    }

    /**
     * Documentos de preguntas anteriores que se vuelven a enviar, de los más recientes a los más antiguos, hasta
     * completar el máximo. Los que ya no se pueden leer, o ya no son de este conjunto, se omiten.
     *
     * @param list<array{document_ids: list<int>}> $messages
     * @param list<int> $sent
     * @return array<int, list<array>> Bloques por posición del mensaje.
     */
    private function earlierDocuments(array $messages, array $sent, int $userId, int $datasetId): array
    {
        $left = DocumentChatBlock::MAX_DOCUMENTS - count($sent);
        $blocks = [];
        for ($i = count($messages) - 1; $i >= 0 && $left > 0; $i--) {
            foreach ($messages[$i]['document_ids'] as $id) {
                if ($left === 0 || in_array($id, $sent, true)) {
                    continue;
                }
                $document = (new Document())->find($id, $userId);
                if ($document === null || $document['dataset_id'] !== $datasetId) {
                    continue;
                }
                try {
                    $blocks[$i][] = DocumentChatBlock::of($document);
                } catch (ChatException) {
                    continue;
                }
                $sent[] = $id;
                $left--;
            }
        }

        return $blocks;
    }

    /** Imagen de un gráfico que el usuario aún puede ver y que es de este conjunto; si no, ninguna. */
    private function chartImage(int $chartId, int $userId, int $datasetId): ?string
    {
        $chart = (new Chart())->find($chartId, $userId);
        return $chart === null || (int) $chart['dataset_id'] !== $datasetId ? null : self::image($chart);
    }

    private static function image(array $chart): ?string
    {
        $file = DatasetStorage::file((string) $chart['storage_path']);
        return is_file($file) && !is_link($file) && (@getimagesize($file)[2] ?? null) === IMAGETYPE_PNG ? $file : null;
    }

    /** Vuelve al chat con un aviso y con la pregunta escrita, para no perderla. */
    private function fail(string $path, string $message, string $question, bool $reopen = false): never
    {
        if ($reopen) {
            Security::startSession();
        }
        Flash::add('error', $message);
        $_SESSION[self::DRAFT] = mb_substr($question, 0, Chat::MAX_QUESTION);
        Response::redirect($path);
    }

    private static function dailyLimit(): int
    {
        return max(1, (int) Config::get('app.chat_daily_limit', 30));
    }

    private function notFound(): HttpException
    {
        return new HttpException(Lang::get('chat.error.not_found'), 404);
    }
}
