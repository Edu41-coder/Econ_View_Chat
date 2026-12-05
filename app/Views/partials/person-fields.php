<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Sharing;

?>
<label class="mb-1" for="<?= $fieldId ?>Email"><?= Security::escape(Lang::get('sharing.email')) ?></label>
<div class="d-flex flex-wrap gap-2">
    <input class="flex-grow-1" id="<?= $fieldId ?>Email" type="email" name="email" maxlength="254" autocomplete="off" required>
    <?php if ($withPermission ?? true): ?>
        <select class="form-select w-auto" name="permission" aria-label="<?= Security::escape(Lang::get('sharing.permission')) ?>">
            <?php foreach (Sharing::PERMISSIONS as $permission): ?>
                <option value="<?= $permission ?>"><?= Security::escape(Lang::get("sharing.permission.$permission")) ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    <button type="submit"><?= Security::escape(Lang::get('sharing.save')) ?></button>
</div>
<?php if ($withPermission ?? true): ?>
    <small class="d-block mt-1"><?= Security::escape(Lang::get('sharing.permission_help')) ?></small>
<?php endif; ?>
