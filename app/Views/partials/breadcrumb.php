<?php
/**
 * Hilo de Ariadna. Cada miga es ['label' => texto, 'url' => ruta o null para la página actual, 'icon' => opcional].
 * «Inicio» se añade siempre delante. Las secciones llevan el mismo icono que en la barra de navegación.
 */

use App\Core\Lang;
use App\Core\Security;

$icons = ['/' => 'home', '/folders' => 'folder', '/projects' => 'users', '/shared' => 'file', '/search' => 'search',
    '/chat' => 'chat', '/admin' => 'users', '/trash' => 'trash'];
?>
<?php if (!empty($breadcrumbs)): ?>
    <?php if (($breadcrumbs[0]['url'] ?? null) !== '/') {
        array_unshift($breadcrumbs, ['label' => Lang::get('home.title'), 'url' => '/']);
    } ?>
    <nav class="breadcrumb" aria-label="<?= Security::escape(Lang::get('breadcrumb.label')) ?>">
        <ol>
            <?php foreach ($breadcrumbs as $crumb): ?>
                <?php $icon = $crumb['icon'] ?? $icons[$crumb['url'] ?? ''] ?? null; ?>
                <li>
                    <?php if ($crumb['url'] === null): ?>
                        <span class="breadcrumb-item-current" aria-current="page"><?php if ($icon !== null): ?><span class="nav-icon icon-<?= Security::escape($icon) ?>" aria-hidden="true"></span><?php endif; ?><span class="text-break"><?= Security::escape($crumb['label']) ?></span></span>
                    <?php else: ?>
                        <a href="<?= Security::escape(Security::url($crumb['url'])) ?>"><?php if ($icon !== null): ?><span class="nav-icon icon-<?= Security::escape($icon) ?>" aria-hidden="true"></span><?php endif; ?><span class="text-break"><?= Security::escape($crumb['label']) ?></span></a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </nav>
<?php endif; ?>
