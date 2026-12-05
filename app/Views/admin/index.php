<?php

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Security;

?>
<section class="page-heading flex-column flex-sm-row align-items-start align-items-sm-center">
    <div>
        <p class="eyebrow">Administración</p>
        <h1>Usuarios</h1>
    </div>
    <?php if (Auth::hasPermission('users.create')): ?>
        <a class="button" href="<?= Security::escape(Security::url('/admin/users/create')) ?>">
            Crear usuario
        </a>
    <?php endif; ?>
</section>

<div class="table-wrap table-responsive" role="region" aria-label="Tabla de usuarios" tabindex="0">
    <table data-table>
        <thead>
        <tr>
            <th><?= Security::escape(Lang::get('table.name')) ?></th>
            <th><?= Security::escape(Lang::get('table.email')) ?></th>
            <th><?= Security::escape(Lang::get('table.roles')) ?></th>
            <th><?= Security::escape(Lang::get('table.status')) ?></th>
            <th><?= Security::escape(Lang::get('table.last_login')) ?></th>
            <th data-sort="false"><?= Security::escape(Lang::get('table.actions')) ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $account): ?>
            <tr>
                <td><?= Security::escape($account['name']) ?></td>
                <td><?= Security::escape($account['email']) ?></td>
                <td><?= Security::escape(str_replace(',', ', ', $account['roles'] ?? 'Sin rol')) ?></td>
                <td>
                    <span class="status status-<?= Security::escape($account['status']) ?>">
                        <?= $account['status'] === 'active' ? 'Activo' : 'Suspendido' ?>
                    </span>
                </td>
                <td><?= Security::escape($account['last_login_at'] ?? 'Nunca') ?></td>
                <td class="actions">
                    <?php if (Auth::hasPermission('users.update')): ?>
                        <a href="<?= Security::escape(Security::url('/admin/users/' . $account['id'] . '/edit')) ?>">
                            Editar
                        </a>
                    <?php endif; ?>
                    <?php if (Auth::hasPermission('users.suspend') && (int) $account['id'] !== (int) Auth::id()): ?>
                        <form method="post"
                              action="<?= Security::escape(Security::url('/admin/users/' . $account['id'])) ?>"
                              data-confirm="¿Eliminar lógicamente este usuario?">
                            <input type="hidden" name="_method" value="DELETE">
                            <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                            <button type="submit" class="link-button danger">Eliminar</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

