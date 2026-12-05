<?php

use App\Core\Lang;
use App\Core\Security;

$isEditing = $editing !== null;
$action = $isEditing ? '/admin/users/' . $editing['id'] : '/admin/users';
?>
<section class="auth-card admin-form">
    <h1><?= $isEditing ? 'Editar usuario' : 'Crear usuario' ?></h1>
    <form method="post" action="<?= Security::escape(Security::url($action)) ?>">
        <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
        <?php if ($isEditing): ?>
            <input type="hidden" name="_method" value="PUT">
        <?php endif; ?>

        <label for="name">Nombre</label>
        <input id="name" name="name" maxlength="150"
               value="<?= Security::escape($old['name'] ?? '') ?>" required>
        <?php foreach ($errors['name'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>

        <label for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" maxlength="254"
               autocomplete="off" value="<?= Security::escape($old['email'] ?? '') ?>" required>
        <?php foreach ($errors['email'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>

        <label for="password">Contraseña<?= $isEditing ? ' (vacía para conservar)' : '' ?></label>
        <div class="password-field">
            <input id="password" name="password" type="password"
                   autocomplete="new-password" <?= $isEditing ? '' : 'required' ?>>
            <button type="button" class="password-toggle" aria-controls="password" aria-pressed="false"
                    data-password-toggle data-show="<?= Security::escape(Lang::get('auth.password.show')) ?>"
                    data-hide="<?= Security::escape(Lang::get('auth.password.hide')) ?>" hidden><?= Security::escape(Lang::get('auth.password.show')) ?></button>
        </div>
        <small>Mínimo 12 caracteres.</small>
        <?php foreach ($errors['password'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>

        <label for="status">Estado</label>
        <select id="status" name="status">
            <option value="active" <?= ($old['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Activo</option>
            <option value="suspended" <?= ($old['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspendido</option>
        </select>
        <?php foreach ($errors['status'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>

        <fieldset>
            <legend>Roles</legend>
            <?php foreach ($roles as $role): ?>
                <label class="checkbox">
                    <input type="checkbox" name="roles[]" value="<?= Security::escape($role['code']) ?>"
                        <?= in_array($role['code'], $old['roles'] ?? [], true) ? 'checked' : '' ?>>
                    <?= Security::escape($role['name']) ?>
                </label>
            <?php endforeach; ?>
            <?php foreach ($errors['roles'] ?? [] as $error): ?>
                <small class="field-error"><?= Security::escape($error) ?></small>
            <?php endforeach; ?>
        </fieldset>

        <div class="form-actions">
            <a href="<?= Security::escape(Security::url('/admin')) ?>">Cancelar</a>
            <button type="submit"><?= $isEditing ? 'Guardar cambios' : 'Crear usuario' ?></button>
        </div>
    </form>
</section>
