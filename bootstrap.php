<?php

declare(strict_types=1);

ini_set('display_errors', '0');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Core'
    . DIRECTORY_SEPARATOR . 'Autoloader.php';

App\Core\Autoloader::register(__DIR__ . DIRECTORY_SEPARATOR . 'app');
// Librerías externas (SDK de Claude y Markdown), instaladas con Composer.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
App\Core\Config::initialize(__DIR__);
App\Core\Security::startSession();

ini_set('display_errors', App\Core\Config::get('app.debug', false) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs'
    . DIRECTORY_SEPARATOR . 'php-error.log');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; frame-ancestors 'none'");

