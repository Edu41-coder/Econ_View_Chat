<?php

use App\Core\Lang;
use App\Core\Security;

?>
<section class="auth-card">
    <h1>Iniciar sesión</h1>
    <form method="post" action="<?= Security::escape(Security::url('/login')) ?>">
        <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
        <label for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" autocomplete="username"
               value="<?= Security::escape($old['email'] ?? '') ?>"
               aria-invalid="<?= !empty($errors['email']) ? 'true' : 'false' ?>" required autofocus>
        <?php foreach ($errors['email'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>
        <label for="password">Contraseña</label>
        <div class="password-field">
            <input id="password" name="password" type="password" autocomplete="current-password"
                   aria-invalid="<?= !empty($errors['password']) ? 'true' : 'false' ?>" required>
            <button type="button" class="password-toggle" aria-controls="password" aria-pressed="false"
                    data-password-toggle data-show="<?= Security::escape(Lang::get('auth.password.show')) ?>"
                    data-hide="<?= Security::escape(Lang::get('auth.password.hide')) ?>" hidden><?= Security::escape(Lang::get('auth.password.show')) ?></button>
        </div>
        <?php foreach ($errors['password'] ?? [] as $error): ?>
            <small class="field-error"><?= Security::escape($error) ?></small>
        <?php endforeach; ?>
        <button type="submit">Continuar</button>
    </form>
</section>

