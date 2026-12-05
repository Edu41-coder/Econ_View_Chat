<?php

use App\Core\Lang;
use App\Core\Security;

$e = static fn (mixed $value): string => Security::escape($value);
?>
<h1><?= $e($title) ?></h1>
<p><?= $e(Lang::get('sharing.with_me_help')) ?></p>
<div class="table-wrap">
    <?php if ($datasets === []): ?>
        <p class="p-3 mb-0"><?= $e(Lang::get('sharing.empty')) ?></p>
    <?php else: ?>
        <table data-table>
            <thead>
                <tr><th><?= $e(Lang::get('table.dataset')) ?></th><th><?= $e(Lang::get('table.owner')) ?></th><th><?= $e(Lang::get('table.permission')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($datasets as $dataset): $url = $e(Security::url('/datasets/' . $dataset['id'])); ?>
                    <tr>
                        <td class="text-break"><a href="<?= $url ?>"><?= $e($dataset['title']) ?></a></td>
                        <td class="text-break"><?= $e(Lang::get('sharing.owner', ['name' => $dataset['owner_name']])) ?></td>
                        <td><?= $e(Lang::get('sharing.permission.' . $dataset['permission'])) ?></td>
                        <td>
                            <form class="inline-form" method="post" action="<?= $url ?>/shares/<?= $userId ?>" data-confirm="<?= $e(Lang::get('sharing.leave_confirm', ['name' => $dataset['title']])) ?>"
                                  data-confirm-title="<?= $e(Lang::get('sharing.leave')) ?>" data-confirm-accept="<?= $e(Lang::get('sharing.leave')) ?>">
                                <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
                                <input type="hidden" name="_method" value="DELETE">
                                <button class="link-button danger" type="submit"><?= $e(Lang::get('sharing.leave')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php if ($documents !== []): ?>
    <h2 class="mt-4 mb-2"><?= $e(Lang::get('documents.title')) ?></h2>
    <div class="table-wrap">
        <table data-table>
            <thead>
                <tr><th><?= $e(Lang::get('table.document')) ?></th><th><?= $e(Lang::get('table.type')) ?></th><th><?= $e(Lang::get('table.owner')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($documents as $document): $url = $e(Security::url('/documents/' . $document['id'])); ?>
                    <tr>
                        <td class="text-break"><a href="<?= $url ?>"><?= $e($document['title']) ?></a></td>
                        <td><?= $e(Lang::get('documents.kind.' . $document['format_code'])) ?></td>
                        <td class="text-break"><?= $e(Lang::get('sharing.owner', ['name' => $document['owner_name']])) ?></td>
                        <td>
                            <form class="inline-form" method="post" action="<?= $url ?>/shares/<?= $userId ?>" data-confirm="<?= $e(Lang::get('sharing.leave_confirm', ['name' => $document['title']])) ?>"
                                  data-confirm-title="<?= $e(Lang::get('sharing.leave')) ?>" data-confirm-accept="<?= $e(Lang::get('sharing.leave')) ?>">
                                <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
                                <input type="hidden" name="_method" value="DELETE">
                                <button class="link-button danger" type="submit"><?= $e(Lang::get('sharing.leave')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
