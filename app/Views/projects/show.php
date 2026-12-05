<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Access;
use App\Models\Project;
use App\Models\Sharing;

$e = static fn (mixed $value): string => Security::escape($value);
$url = $e(Security::url('/projects/' . $project['id']));
$token = '<input type="hidden" name="_token" value="' . $e(Security::csrfToken()) . '">';
$owner = $project['level'] === Access::OWNER;
$confirm = static fn (string $title, string $text): string => ' data-confirm="' . $e($text) . '" data-confirm-title="' . $e($title)
    . '" data-confirm-accept="' . $e($title) . '"';
?>
<h1 class="text-break"><?= $e($project['name']) ?></h1>
<?php if ($project['description'] !== null): ?>
    <p class="text-break"><?= nl2br($e($project['description'])) ?></p>
<?php endif; ?>
<p><?= $e(Lang::get('sharing.owner', ['name' => $project['owner_name']])) ?> · <?= $e(Lang::get('sharing.level.' . $project['level'])) ?></p>

<section class="card mb-3">
    <h2 class="mb-2"><?= $e(Lang::get('projects.datasets')) ?></h2>
    <?php if ($project['level'] >= Access::EDIT): ?>
        <p><?= $e(Lang::get('projects.add_data_help')) ?></p>
    <?php endif; ?>
    <?php if ($datasets === []): ?>
        <p class="mb-0"><?= $e(Lang::get('projects.no_data')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table data-table>
                <thead>
                    <tr><th><?= $e(Lang::get('table.dataset')) ?></th><th><?= $e(Lang::get('table.owner')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($datasets as $dataset): ?>
                        <tr>
                            <td class="text-break"><a href="<?= $e(Security::url('/datasets/' . $dataset['id'])) ?>"><?= $e($dataset['title']) ?></a></td>
                            <td class="text-break"><?= $e(Lang::get('sharing.owner', ['name' => $dataset['owner_name']])) ?></td>
                            <td>
                                <?php if ($owner || (int) $dataset['owner_id'] === $userId): ?>
                                    <form class="inline-form" method="post" action="<?= $url ?>/datasets/<?= (int) $dataset['id'] ?>"<?= $confirm(Lang::get('projects.withdraw'), Lang::get('projects.withdraw_confirm', ['name' => $dataset['title']])) ?>>
                                        <?= $token ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit"><?= $e(Lang::get('projects.withdraw')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($documents !== []): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('documents.title')) ?></h2>
        <div class="table-wrap">
            <table data-table>
                <thead>
                    <tr><th><?= $e(Lang::get('table.document')) ?></th><th><?= $e(Lang::get('table.type')) ?></th><th><?= $e(Lang::get('table.owner')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($documents as $document): ?>
                        <tr>
                            <td class="text-break"><a href="<?= $e(Security::url('/documents/' . $document['id'])) ?>"><?= $e($document['title']) ?></a></td>
                            <td><?= $e(Lang::get('documents.kind.' . $document['format_code'])) ?></td>
                            <td class="text-break"><?= $e(Lang::get('sharing.owner', ['name' => $document['owner_name']])) ?></td>
                            <td>
                                <?php if ($owner || (int) $document['owner_id'] === $userId): ?>
                                    <form class="inline-form" method="post" action="<?= $url ?>/documents/<?= (int) $document['id'] ?>"<?= $confirm(Lang::get('projects.withdraw'), Lang::get('projects.withdraw_confirm', ['name' => $document['title']])) ?>>
                                        <?= $token ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit"><?= $e(Lang::get('projects.withdraw')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card mb-3">
    <h2 class="mb-2"><?= $e(Lang::get('projects.members')) ?></h2>
    <?php if ($owner): ?>
        <form class="mb-3" method="post" action="<?= $url ?>/members">
            <?= $token ?>
            <?php $fieldId = 'member'; require dirname(__DIR__) . '/partials/person-fields.php'; ?>
        </form>
    <?php endif; ?>
    <?php if ($members === []): ?>
        <p class="mb-0"><?= $e(Lang::get('projects.no_members')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table data-table>
                <thead>
                    <tr><th><?= $e(Lang::get('table.member')) ?></th><th><?= $e(Lang::get('table.permission')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $member): $self = (int) $member['id'] === $userId; ?>
                        <tr>
                            <td class="text-break"><?= $e($member['name']) ?><?= $owner ? ' (' . $e($member['email']) . ')' : '' ?></td>
                            <td><?= $e(Lang::get('sharing.permission.' . $member['permission'])) ?></td>
                            <td>
                                <?php if ($owner || $self): $label = Lang::get($self ? 'projects.leave' : 'projects.remove'); ?>
                                    <form class="inline-form" method="post" action="<?= $url ?>/members/<?= (int) $member['id'] ?>"<?= $confirm($label, Lang::get($self ? 'projects.leave_confirm' : 'projects.remove_confirm', ['name' => $member['name']])) ?>>
                                        <?= $token ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit"><?= $e($label) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($owner): ?>
    <section class="card mb-3">
        <form method="post" action="<?= $url ?>">
            <?= $token ?>
            <input type="hidden" name="_method" value="PUT">
            <label class="mb-1" for="projectName"><?= $e(Lang::get('projects.name')) ?></label>
            <input class="w-100 mb-2" id="projectName" name="name" maxlength="<?= Project::NAME_LENGTH ?>" value="<?= $e($project['name']) ?>" autocomplete="off" required>
            <label class="mb-1" for="projectDescription"><?= $e(Lang::get('projects.description')) ?></label>
            <textarea class="form-control mb-2" id="projectDescription" name="description" rows="2" maxlength="<?= Project::DESCRIPTION_LENGTH ?>"><?= $e($project['description'] ?? '') ?></textarea>
            <div class="form-actions"><button type="submit"><?= $e(Lang::get('projects.save')) ?></button></div>
        </form>
    </section>
    <section class="card mb-3">
        <form method="post" action="<?= $url ?>"<?= $confirm(Lang::get('projects.delete'), Lang::get('projects.delete_confirm', ['name' => $project['name']])) ?>>
            <?= $token ?>
            <input type="hidden" name="_method" value="DELETE">
            <p><?= $e(Lang::get('projects.delete_help')) ?></p>
            <button class="btn btn-danger" type="submit"><?= $e(Lang::get('projects.delete')) ?></button>
        </form>
    </section>
<?php endif; ?>
