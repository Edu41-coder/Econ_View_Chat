<?php

use App\Core\Lang;
use App\Core\Security;

$e = static fn (mixed $value): string => Security::escape($value);
?>
<h1><?= $e($title) ?></h1>
<section class="card">
    <p class="text-break"><?= $e(Lang::get($message ?? 'trash.confirm', ['name' => $dataset['title']])) ?></p>
    <form class="form-actions" method="post" action="<?= $e(Security::url($action ?? '/trash/' . $dataset['id'])) ?>">
        <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
        <input type="hidden" name="_method" value="DELETE">
        <a href="<?= $e(Security::url('/trash')) ?>"><?= $e(Lang::get('trash.cancel')) ?></a>
        <button class="btn btn-danger" type="submit"><?= $e(Lang::get('trash.delete')) ?></button>
    </form>
</section>
