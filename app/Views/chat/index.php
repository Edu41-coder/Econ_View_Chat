<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Chat;

$e = static fn (mixed $value): string => Security::escape($value);
$current = $conversation === null ? null : (int) $conversation['id'];
$action = Security::url($current === null ? '/chat' : '/chat/' . $current);
?>
<div class="page-heading">
    <h1><?= $e(Lang::get('chat.title')) ?></h1>
    <?php if ($current !== null): ?>
        <a class="button" href="<?= $e(Security::url('/chat')) ?>"><?= $e(Lang::get('chat.new')) ?></a>
    <?php endif; ?>
</div>

<div class="row g-3">
    <aside class="col-12 col-lg-3 order-2 order-lg-1" aria-labelledby="chatListTitle">
        <div class="card">
            <h2 class="h6" id="chatListTitle"><?= $e(Lang::get('chat.conversations')) ?></h2>
            <?php if ($conversations === []): ?>
                <p class="chat-muted mb-0"><?= $e(Lang::get('chat.no_conversations')) ?></p>
            <?php else: ?>
                <ul class="chat-list">
                    <?php foreach ($conversations as $item): ?>
                        <li>
                            <a class="text-break" href="<?= $e(Security::url('/chat/' . $item['id'])) ?>"<?= (int) $item['id'] === $current ? ' aria-current="page"' : '' ?>><?= $e($item['title']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>

    <section class="col-12 col-lg-9 order-1 order-lg-2" aria-label="<?= $e(Lang::get('chat.title')) ?>">
        <p class="chat-notice"><?= $e(Lang::get('chat.notice')) ?></p>

        <?php if ($messages === []): ?>
            <div class="card mb-3">
                <p><?= $e(Lang::get('chat.intro')) ?></p>
                <p class="mb-1"><strong><?= $e(Lang::get('chat.examples')) ?></strong></p>
                <ul class="mb-0">
                    <?php foreach (['chat.example1', 'chat.example2', 'chat.example3'] as $key): ?>
                        <li><button type="button" class="link-button text-start" data-chat-example><?= $e(Lang::get($key)) ?></button></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <?php $lastId = 'last'; require __DIR__ . '/messages.php'; ?>
        <?php endif; ?>

        <?php if (!$configured): ?>
            <p class="flash flash-error"><?= $e(Lang::get('chat.error.not_configured')) ?></p>
        <?php else: ?>
            <form class="card chat-form" method="post" action="<?= $e($action) ?>" data-chat-form>
                <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
                <label class="mb-1" for="chatQuestion"><?= $e(Lang::get($current === null ? 'chat.question' : 'chat.follow_up')) ?></label>
                <textarea class="w-100" id="chatQuestion" name="question" rows="3" maxlength="<?= Chat::MAX_QUESTION ?>" required<?= $remaining === 0 ? ' disabled' : '' ?>><?= $e($draft) ?></textarea>
                <div class="chat-form-footer">
                    <span class="chat-muted"><?= $e(Lang::get('chat.remaining', ['count' => $remaining, 'limit' => $limit])) ?></span>
                    <button type="submit"<?= $remaining === 0 ? ' disabled' : '' ?>><?= $e(Lang::get('chat.send')) ?></button>
                </div>
                <p class="chat-waiting" role="status" data-chat-waiting hidden><?= $e(Lang::get('chat.waiting')) ?></p>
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
</div>
