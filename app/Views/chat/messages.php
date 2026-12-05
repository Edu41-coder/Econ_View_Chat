<?php
/**
 * Lista de mensajes de una conversación. Espera $messages, $e y $lastId (identificador del último mensaje).
 * Las respuestas ya vienen como HTML seguro de App\Services\Markdown.
 */

use App\Core\Lang;

$lastIndex = count($messages) - 1;
?>
<ol class="chat-messages">
    <?php foreach ($messages as $index => $message): ?>
        <li class="chat-message chat-<?= $message['role'] === 'user' ? 'user' : 'assistant' ?>"<?= $index === $lastIndex ? ' id="' . $e($lastId) . '"' : '' ?>>
            <p class="chat-author"><?= $e(Lang::get($message['role'] === 'user' ? 'chat.you' : 'chat.claude')) ?></p>
            <?php if ($message['role'] === 'user'): ?>
                <?php if (($message['chart_title'] ?? null) !== null): ?>
                    <p class="chat-attachment"><?= $e(Lang::get('chat.data.attached', ['title' => $message['chart_title']])) ?></p>
                <?php endif; ?>
                <?php if (($message['documents'] ?? []) !== []): ?>
                    <p class="chat-attachment"><?= $e(Lang::get('chat.data.attached_documents', ['titles' => implode(', ', $message['documents'])])) ?></p>
                <?php endif; ?>
                <p class="chat-question"><?= $e($message['content']) ?></p>
            <?php else: ?>
                <div class="chat-answer"><?= $message['html'] ?></div>
                <?php if ($message['sources'] !== []): ?>
                    <p class="chat-sources-title"><?= $e(Lang::get('chat.sources')) ?></p>
                    <ul class="chat-sources">
                        <?php foreach ($message['sources'] as $source): ?>
                            <?php if (is_array($source) && preg_match('#^https?://#i', (string) ($source['url'] ?? ''))): ?>
                                <li><a class="text-break" href="<?= $e($source['url']) ?>" target="_blank" rel="nofollow noopener noreferrer"><?= $e($source['title'] ?? $source['url']) ?></a></li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
