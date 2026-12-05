<?php

use App\Core\Security;
use App\Core\Auth;
use App\Core\Lang;

?>
<header class="topbar">
    <nav class="container navbar navbar-expand-lg site-navbar py-2 position-relative" aria-label="Navegación principal">
        <a class="brand" href="<?= Security::escape(Security::url('/')) ?>">
            <img class="brand-logo" src="<?= Security::escape(Security::url('/assets/img/logo-econ-view.png')) ?>"
                 alt="Econ View" width="66" height="56">
        </a>
        <?php if ($user === null): ?>
            <?php /* En el inicio de sesión, el logotipo financiero va en el centro de la barra. */ ?>
            <img class="navbar-banner d-none d-md-block" src="<?= Security::escape(Security::url('/assets/img/logo-econ-view-banner.png')) ?>"
                 alt="" width="307" height="48">
        <?php endif; ?>
        <?php if ($showNavLinks): ?>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                    data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false"
                    aria-label="Mostrar u ocultar navegación">
                <span class="navbar-toggler-icon" aria-hidden="true"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavigation">
                <div class="nav-links flex-column flex-lg-row flex-lg-wrap align-items-start align-items-lg-center ms-lg-auto">
                    <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/')) ?>">
                        <span class="nav-icon icon-home" aria-hidden="true"></span>Inicio
                    </a>
                    <?php if ($user !== null): ?>
                        <?php if (Auth::hasPermission('folders.manage')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/folders')) ?>">
                                <span class="nav-icon icon-folder" aria-hidden="true"></span><?= Security::escape(Lang::get('folders.title')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (Auth::hasPermission('projects.manage')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/projects')) ?>">
                                <span class="nav-icon icon-users" aria-hidden="true"></span><?= Security::escape(Lang::get('projects.title')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (Auth::hasPermission('datasets.view_shared')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/shared')) ?>">
                                <span class="nav-icon icon-file" aria-hidden="true"></span><?= Security::escape(Lang::get('sharing.with_me')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (Auth::hasPermission('datasets.manage')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/search')) ?>">
                                <span class="nav-icon icon-search" aria-hidden="true"></span><?= Security::escape(Lang::get('search.title')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (Auth::hasPermission('chat.use')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/chat')) ?>">
                                <span class="nav-icon icon-chat" aria-hidden="true"></span><?= Security::escape(Lang::get('chat.menu')) ?>
                            </a>
                        <?php endif; ?>
                        <?php if (Auth::hasPermission('users.view')): ?>
                            <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/admin')) ?>">
                                <span class="nav-icon icon-users" aria-hidden="true"></span>Administración
                            </a>
                        <?php endif; ?>
                        <form class="inline-form" method="post" action="<?= Security::escape(Security::url('/logout')) ?>">
                            <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                            <button type="submit" class="link-button d-inline-flex align-items-center gap-1 py-2">
                                <span class="nav-icon icon-logout" aria-hidden="true"></span>Cerrar sesión
                            </button>
                        </form>
                    <?php else: ?>
                        <a class="d-inline-flex align-items-center gap-1 py-2" href="<?= Security::escape(Security::url('/login')) ?>">
                            <span class="nav-icon icon-login" aria-hidden="true"></span>Iniciar sesión
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </nav>
</header>

