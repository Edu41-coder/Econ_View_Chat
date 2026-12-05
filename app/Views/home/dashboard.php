<?php

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Security;

?>
<section class="hero">
    <p class="eyebrow"><?= Security::escape(Lang::get('home.eyebrow')) ?></p>
    <h1><?= Security::escape(Lang::get('home.heading')) ?></h1>
</section>

<section class="row g-3" aria-label="<?= Security::escape(Lang::get('home.summary')) ?>">
    <?php foreach ($cards as $card): ?>
        <div class="col-12 col-sm-6 col-lg-4">
            <article class="card">
                <span class="metric"><?= (int) $card['count'] ?></span>
                <h2><a href="<?= Security::escape(Security::url($card['url'])) ?>"><?= Security::escape($card['label']) ?></a></h2>
            </article>
        </div>
    <?php endforeach; ?>
</section>

<?php if ($canManage): ?>
    <section class="card mt-3" aria-labelledby="recentTitle">
        <h2 class="mb-2" id="recentTitle"><?= Security::escape(Lang::get('home.recent')) ?></h2>
        <?php if ($recent === []): ?>
            <p class="mb-0"><?= Security::escape(Lang::get('home.empty')) ?>
                <a href="<?= Security::escape(Security::url('/folders')) ?>"><?= Security::escape(Lang::get('home.upload')) ?></a></p>
        <?php else: ?>
            <div class="table-wrap">
                <table data-table>
                    <thead>
                        <tr><th><?= Security::escape(Lang::get('table.dataset')) ?></th><th><?= Security::escape(Lang::get('table.updated')) ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $dataset): ?>
                            <tr>
                                <td class="text-break"><a href="<?= Security::escape(Security::url('/datasets/' . $dataset['id'])) ?>"><?= Security::escape($dataset['title']) ?></a></td>
                                <td><?= Security::escape(date('d/m/Y', (int) strtotime($dataset['updated_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (Auth::hasPermission('chat.use')): ?>
    <section class="card mt-3" aria-labelledby="assistantTitle">
        <h2 id="assistantTitle"><?= Security::escape(Lang::get('assistant.title')) ?></h2>
        <p class="mt-2"><?= Security::escape(Lang::get('assistant.help_chat')) ?></p>
        <div>
            <a class="button" href="<?= Security::escape(Security::url('/chat')) ?>"><?= Security::escape(Lang::get('assistant.open_chat')) ?></a>
        </div>
    </section>
<?php endif; ?>
