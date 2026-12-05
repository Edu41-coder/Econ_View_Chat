<?php
/**
 * Chat con Claude sobre el conjunto. Espera $chat (ChatController::panel), $dataset, $charts, $documents, $e y $url.
 */

use App\Core\Lang;
use App\Core\Security;
use App\Models\Chat;
use App\Services\DocumentChatBlock;

$current = $chat['conversation'] === null ? null : (int) $chat['conversation']['id'];
$version = $chat['conversation']['version'] ?? null;
$messages = $chat['messages'];
$remaining = $chat['remaining'];
?>
<section class="card mb-3" id="chat" aria-labelledby="datasetChatTitle">
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
        <h2 class="mb-0" id="datasetChatTitle"><?= $e(Lang::get('chat.data.title')) ?></h2>
        <?php if ($current !== null): ?>
            <a class="button" href="<?= $url ?>#chat"><?= $e(Lang::get('chat.new')) ?></a>
        <?php endif; ?>
    </div>
    <p class="chat-notice"><?= $e(Lang::get('chat.data.notice', ['max' => $chat['maxMb']])) ?></p>

    <?php if ($chat['conversations'] !== []): ?>
        <details class="mb-3"<?= $current === null ? ' open' : '' ?>>
            <summary><?= $e(Lang::get('chat.conversations')) ?> (<?= count($chat['conversations']) ?>)</summary>
            <ul class="chat-list mt-2">
                <?php foreach ($chat['conversations'] as $item): ?>
                    <li>
                        <a class="text-break" href="<?= $url ?>?chat=<?= (int) $item['id'] ?>#chat"<?= (int) $item['id'] === $current ? ' aria-current="page"' : '' ?>><?= $e($item['title']) ?></a>
                        <span class="chat-muted"> · <?= $e(Lang::get('versions.name', ['number' => $item['version_number']])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

    <?php if ($current !== null): ?>
        <?php if ($version !== null): ?>
            <p class="chat-muted"><?= $e(Lang::get('chat.data.version', ['number' => $version['version_number']])) ?>
                <?php if ((int) $version['id'] !== (int) $dataset['version_id']): ?>
                    <?= $e(Lang::get('chat.data.other_version')) ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php $lastId = 'chat-last'; require dirname(__DIR__) . '/chat/messages.php'; ?>
    <?php else: ?>
        <p class="mb-1"><strong><?= $e(Lang::get('chat.examples')) ?></strong></p>
        <ul>
            <?php foreach (['chat.data.example1', 'chat.data.example2', 'chat.data.example3'] as $key): ?>
                <li><button type="button" class="link-button text-start" data-chat-example><?= $e(Lang::get($key)) ?></button></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (!$chat['configured']): ?>
        <p class="flash flash-error"><?= $e(Lang::get('chat.error.not_configured')) ?></p>
    <?php else: ?>
        <form class="chat-form" method="post" action="<?= $url ?>/chat<?= $current === null ? '' : '/' . $current ?>" data-chat-form>
            <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
            <label class="mb-1" for="datasetChatQuestion"><?= $e(Lang::get($current === null ? 'chat.question' : 'chat.follow_up')) ?></label>
            <textarea class="w-100" id="datasetChatQuestion" name="question" rows="3" maxlength="<?= Chat::MAX_QUESTION ?>" required<?= $remaining === 0 ? ' disabled' : '' ?>><?= $e($chat['draft']) ?></textarea>
            <?php if ($charts !== []): ?>
                <label class="mt-2 mb-1" for="datasetChatChart"><?= $e(Lang::get('chat.data.chart')) ?></label>
                <select class="form-select" id="datasetChatChart" name="chart">
                    <option value=""><?= $e(Lang::get('chat.data.no_chart')) ?></option>
                    <?php foreach ($charts as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"><?= $e($item['title']) ?> · <?= $e(Lang::get('versions.name', ['number' => $item['version_number']])) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?php if ($documents !== []): ?>
                <fieldset class="mt-2">
                    <legend class="chat-documents-title"><?= $e(Lang::get('chat.data.documents', ['max' => DocumentChatBlock::MAX_DOCUMENTS])) ?></legend>
                    <?php foreach ($documents as $item): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="chatDocument<?= (int) $item['id'] ?>" name="documents[]" value="<?= (int) $item['id'] ?>">
                            <label class="form-check-label text-break" for="chatDocument<?= (int) $item['id'] ?>"><?= $e($item['title']) ?> <span class="chat-muted">· <?= $e(Lang::get('documents.kind.' . $item['format_code'])) ?></span></label>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
            <?php endif; ?>
            <?php if ($current === null): ?>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="datasetChatConsent" name="consent" value="1" required>
                    <label class="form-check-label" for="datasetChatConsent"><?= $e(Lang::get('chat.data.consent')) ?></label>
                </div>
            <?php endif; ?>
            <div class="chat-form-footer">
                <span class="chat-muted"><?= $e(Lang::get('chat.remaining', ['count' => $remaining, 'limit' => $chat['limit']])) ?></span>
                <button type="submit"<?= $remaining === 0 ? ' disabled' : '' ?>><?= $e(Lang::get('chat.send')) ?></button>
            </div>
            <p class="chat-waiting" role="status" data-chat-waiting hidden><?= $e(Lang::get('chat.data.waiting')) ?></p>
        </form>
    <?php endif; ?>

    <?php if ($current !== null): ?>
        <form class="mt-3" method="post" action="<?= $e(Security::url('/chat/' . $current)) ?>"
              data-confirm="<?= $e(Lang::get('chat.confirm_delete')) ?>"
              data-confirm-title="<?= $e(Lang::get('chat.delete')) ?>" data-confirm-accept="<?= $e(Lang::get('chat.delete')) ?>">
            <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
            <input type="hidden" name="_method" value="DELETE">
            <button type="submit" class="link-button danger"><?= $e(Lang::get('chat.delete')) ?></button>
        </form>
    <?php endif; ?>
</section>
