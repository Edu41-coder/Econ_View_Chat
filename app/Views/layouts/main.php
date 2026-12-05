<?php

use App\Core\Lang;
use App\Core\Security;

?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title><?= Security::escape($title) ?> | Econ View</title>
    <link rel="stylesheet" href="<?= Security::escape($appUrl) ?>/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="<?= Security::escape($appUrl) ?>/assets/css/app.css?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/css/app.css') ?>">
</head>
<body>
    <?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'navbar.php'; ?>
    <main class="container">
        <?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'breadcrumb.php'; ?>
        <?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'flash.php'; ?>
        <?= $content ?>
    </main>
    <?php require dirname(__DIR__) . '/partials/confirm-modal.php'; ?>
    <script src="<?= Security::escape($appUrl) ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/flash.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/flash.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/confirm.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/confirm.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/cleaning.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/cleaning.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/charts.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/charts.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/folders.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/folders.js') ?>" defer></script>
    <?php /* Textos de las tablas para datatable.js. No es código: el navegador no lo ejecuta. */ ?>
    <script type="application/json" id="tableTexts"><?= json_encode(array_combine(
        ['show', 'rows', 'range', 'pages', 'previous', 'next', 'page'],
        array_map(static fn (string $key): string => Lang::get("table.$key"), ['show', 'rows', 'range', 'pages', 'previous', 'next', 'page']),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/datatable.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/datatable.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/chart-counters.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/chart-counters.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/password-toggle.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/password-toggle.js') ?>" defer></script>
    <script src="<?= Security::escape($appUrl) ?>/assets/js/chat.js?v=<?= (int) @filemtime(dirname(__DIR__, 3) . '/public/assets/js/chat.js') ?>" defer></script>
</body>
</html>

