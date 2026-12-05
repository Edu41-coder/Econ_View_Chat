<?php

declare(strict_types=1);

use App\Core\Router;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\ChartController;
use App\Controllers\ChatController;
use App\Controllers\CleaningController;
use App\Controllers\DatasetController;
use App\Controllers\DocumentController;
use App\Controllers\FolderController;
use App\Controllers\HomeController;
use App\Controllers\ProjectController;
use App\Controllers\SearchController;
use App\Controllers\ShareController;
use App\Controllers\TrashController;
use App\Middleware\Authenticate;
use App\Middleware\Guest;
use App\Middleware\RequirePermission;

return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index'], [
        new Authenticate(),
    ]);
    $router->get('/login', [AuthController::class, 'login'], [
        new Guest(),
    ]);
    $router->post('/login', [AuthController::class, 'authenticate'], [
        new Guest(),
    ]);
    $router->post('/logout', [AuthController::class, 'logout'], [
        new Authenticate(),
    ]);
    $router->get('/folders', [FolderController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->post('/folders', [FolderController::class, 'store'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->get('/folders/{id}', [FolderController::class, 'open'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->get('/folders/{id}/edit', [FolderController::class, 'edit'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->put('/folders/{id}', [FolderController::class, 'rename'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->post('/folders/{id}/move', [FolderController::class, 'move'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->delete('/folders/{id}', [FolderController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->post('/datasets/upload', [DatasetController::class, 'upload'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/datasets/{id}', [DatasetController::class, 'show'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/datasets/{id}/download', [DatasetController::class, 'download'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->put('/datasets/{id}', [DatasetController::class, 'rename'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/datasets/{id}/move', [DatasetController::class, 'move'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->delete('/datasets/{id}', [DatasetController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/trash', [TrashController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/trash/{id}/restore', [TrashController::class, 'restore'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/trash/{id}/delete', [TrashController::class, 'confirm'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->delete('/trash/{id}', [TrashController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/datasets/{id}/versions/{version}', [DatasetController::class, 'downloadVersion'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/datasets/{id}/versions/{version}', [DatasetController::class, 'useVersion'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/datasets/{id}/clean', [CleaningController::class, 'analyze'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->get('/cleaning/{id}', [CleaningController::class, 'show'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->post('/cleaning/{id}', [CleaningController::class, 'apply'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->post('/cleaning/{id}/cancel', [CleaningController::class, 'cancel'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->get('/datasets/{id}/charts/new', [ChartController::class, 'create'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->post('/datasets/{id}/charts', [ChartController::class, 'store'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->get('/charts/{id}/image', [ChartController::class, 'image'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->delete('/charts/{id}', [ChartController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('datasets.process'),
    ]);
    $router->get('/projects', [ProjectController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->post('/projects', [ProjectController::class, 'store'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->get('/projects/{id}', [ProjectController::class, 'show'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->put('/projects/{id}', [ProjectController::class, 'update'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->delete('/projects/{id}', [ProjectController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->post('/projects/{id}/members', [ProjectController::class, 'addMember'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->delete('/projects/{id}/members/{user}', [ProjectController::class, 'removeMember'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->delete('/projects/{id}/datasets/{dataset}', [ProjectController::class, 'withdraw'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->get('/shared', [ShareController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('datasets.view_shared'),
    ]);
    $router->post('/datasets/{id}/shares', [ShareController::class, 'store'], [
        new Authenticate(),
        new RequirePermission('datasets.share'),
    ]);
    $router->delete('/datasets/{id}/shares/{user}', [ShareController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('datasets.view_shared'),
    ]);
    $router->post('/datasets/{id}/project', [ShareController::class, 'project'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->get('/folders/zip', [FolderController::class, 'zip'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->get('/folders/{id}/zip', [FolderController::class, 'zip'], [
        new Authenticate(),
        new RequirePermission('folders.manage'),
    ]);
    $router->get('/documents/{id}', [DocumentController::class, 'show'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/documents/{id}/download', [DocumentController::class, 'download'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/documents/{id}/view', [DocumentController::class, 'view'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/documents/{id}/images/{cell}/{output}', [DocumentController::class, 'image'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->put('/documents/{id}', [DocumentController::class, 'rename'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/documents/{id}/move', [DocumentController::class, 'move'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/documents/{id}/dataset', [DocumentController::class, 'link'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/documents/{id}/project', [DocumentController::class, 'project'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->post('/documents/{id}/shares', [DocumentController::class, 'share'], [
        new Authenticate(),
        new RequirePermission('datasets.share'),
    ]);
    $router->delete('/documents/{id}/shares/{user}', [DocumentController::class, 'unshare'], [
        new Authenticate(),
        new RequirePermission('datasets.view_shared'),
    ]);
    $router->delete('/documents/{id}', [DocumentController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->delete('/projects/{id}/documents/{document}', [ProjectController::class, 'withdrawDocument'], [
        new Authenticate(),
        new RequirePermission('projects.manage'),
    ]);
    $router->post('/trash/documents/{id}/restore', [TrashController::class, 'restoreDocument'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/trash/documents/{id}/delete', [TrashController::class, 'confirmDocument'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->delete('/trash/documents/{id}', [TrashController::class, 'destroyDocument'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/search', [SearchController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->post('/datasets/{id}/details', [DatasetController::class, 'describe'], [
        new Authenticate(),
        new RequirePermission('datasets.manage'),
    ]);
    $router->get('/chat', [ChatController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->post('/chat', [ChatController::class, 'ask'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->get('/chat/{id}', [ChatController::class, 'show'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->post('/chat/{id}', [ChatController::class, 'ask'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->delete('/chat/{id}', [ChatController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->post('/datasets/{id}/chat', [ChatController::class, 'askDataset'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->post('/datasets/{id}/chat/{chat}', [ChatController::class, 'askDataset'], [
        new Authenticate(),
        new RequirePermission('chat.use'),
    ]);
    $router->get('/admin', [AdminController::class, 'index'], [
        new Authenticate(),
        new RequirePermission('users.view'),
    ]);
    $router->get('/admin/users/create', [AdminController::class, 'create'], [
        new Authenticate(),
        new RequirePermission('users.create'),
    ]);
    $router->post('/admin/users', [AdminController::class, 'store'], [
        new Authenticate(),
        new RequirePermission('users.create'),
        new RequirePermission('roles.assign'),
    ]);
    $router->get('/admin/users/{id}/edit', [AdminController::class, 'edit'], [
        new Authenticate(),
        new RequirePermission('users.update'),
    ]);
    $router->put('/admin/users/{id}', [AdminController::class, 'update'], [
        new Authenticate(),
        new RequirePermission('users.update'),
        new RequirePermission('roles.assign'),
    ]);
    $router->delete('/admin/users/{id}', [AdminController::class, 'destroy'], [
        new Authenticate(),
        new RequirePermission('users.suspend'),
    ]);
};
