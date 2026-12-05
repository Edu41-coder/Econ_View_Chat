<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Folder;

$url = Security::escape(Security::url('/folders/' . $folder['id']));
$token = '<input type="hidden" name="_token" value="' . Security::escape(Security::csrfToken()) . '">';
?>
<h1 class="text-break"><?= Security::escape($title) ?></h1>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>">
        <?= $token ?>
        <input type="hidden" name="_method" value="PUT">
        <label class="mb-1" for="folderName"><?= Security::escape(Lang::get('folders.name')) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <input class="flex-grow-1" id="folderName" name="name" maxlength="<?= Folder::NAME_LENGTH ?>"
                   value="<?= Security::escape($folder['name']) ?>" autocomplete="off" required>
            <button type="submit"><?= Security::escape(Lang::get('folders.rename')) ?></button>
        </div>
    </form>
</section>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>/move">
        <?= $token ?>
        <label class="mb-1" for="folderTarget"><?= Security::escape(Lang::get('folders.target')) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <select class="form-select flex-grow-1 w-auto" id="folderTarget" name="target">
                <option value=""><?= Security::escape(Lang::get('folders.title')) ?></option>
                <?php foreach ($targets as $target): ?>
                    <option value="<?= $target['id'] ?>"<?= $target['id'] === $folder['parent_id'] ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $target['depth']) . Security::escape($target['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit"><?= Security::escape(Lang::get('folders.move')) ?></button>
        </div>
    </form>
</section>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>">
        <?= $token ?>
        <input type="hidden" name="_method" value="DELETE">
        <p><?= Security::escape(Lang::get('folders.delete_help', ['parent' => $parentName])) ?></p>
        <button class="btn btn-danger" type="submit"><?= Security::escape(Lang::get('folders.delete')) ?></button>
    </form>
</section>
<a class="back-link" href="<?= $url ?>" title="<?= Security::escape(Lang::get('folders.back')) ?>" aria-label="<?= Security::escape(Lang::get('folders.back')) ?>">
    <span class="nav-icon icon-back" aria-hidden="true"></span>
</a>
