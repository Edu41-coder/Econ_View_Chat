<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Project;

$e = static fn (mixed $value): string => Security::escape($value);
?>
<h1><?= $e($title) ?></h1>
<p><?= $e(Lang::get('projects.help')) ?></p>
<form class="card mb-3" method="post" action="<?= $e(Security::url('/projects')) ?>">
    <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
    <label class="mb-1" for="projectName"><?= $e(Lang::get('projects.name')) ?></label>
    <input class="mb-2" id="projectName" name="name" maxlength="<?= Project::NAME_LENGTH ?>" autocomplete="off" required>
    <label class="mb-1" for="projectDescription"><?= $e(Lang::get('projects.description')) ?></label>
    <textarea class="form-control mb-2" id="projectDescription" name="description" rows="2" maxlength="<?= Project::DESCRIPTION_LENGTH ?>"></textarea>
    <div class="form-actions"><button type="submit"><?= $e(Lang::get('projects.create')) ?></button></div>
</form>
<div class="table-wrap">
    <?php if ($projects === []): ?>
        <p class="p-3 mb-0"><?= $e(Lang::get('projects.empty')) ?></p>
    <?php else: ?>
        <table data-table>
            <thead>
                <tr><th><?= $e(Lang::get('table.name')) ?></th><th><?= $e(Lang::get('table.owner')) ?></th><th><?= $e(Lang::get('table.access')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($projects as $project): ?>
                    <tr>
                        <td class="text-break"><a href="<?= $e(Security::url('/projects/' . $project['id'])) ?>"><?= $e($project['name']) ?></a></td>
                        <td class="text-break"><?= $e(Lang::get('sharing.owner', ['name' => $project['owner_name']])) ?></td>
                        <td><?= $e(Lang::get('sharing.level.' . $project['level'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
