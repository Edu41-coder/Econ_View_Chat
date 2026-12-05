<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Response;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderException;
use App\Services\ImportException;
use App\Services\ZipExporter;

/** Carpetas propias de «Mis datos». */
final class FolderController extends Controller
{
    public function index(): void
    {
        $this->show(null);
    }

    public function open(): void
    {
        $this->show($this->routeId());
    }

    public function store(): void
    {
        $parentId = $this->postedId('parent');
        $this->attempt('folders.created', function () use ($parentId): void {
            (new Folder())->create($this->ownerId(), $parentId, $this->postedText('name'));
        });
        Response::redirect($this->urlOf($parentId));
    }

    public function edit(): void
    {
        $id = $this->routeId();
        $folders = $this->foldersWith($id);
        $excluded = Folder::withDescendants($folders, $id);
        $parentId = $folders[$id]['parent_id'];

        $this->render('folders/edit', [
            'title' => Lang::get('folders.options_of', ['name' => $folders[$id]['name']]),
            'folder' => $folders[$id],
            'targets' => array_values(array_filter(
                Folder::tree($folders),
                static fn (array $folder): bool => !in_array($folder['id'], $excluded, true),
            )),
            'parentName' => $parentId === null ? Lang::get('folders.title') : $folders[$parentId]['name'],
            'breadcrumbs' => $this->breadcrumbs($folders, $id, Lang::get('folders.options')),
        ]);
    }

    public function rename(): void
    {
        $id = $this->routeId();
        $this->foldersWith($id);
        $done = $this->attempt('folders.renamed', function () use ($id): void {
            (new Folder())->rename($this->ownerId(), $id, $this->postedText('name'));
        });
        Response::redirect("/folders/$id" . ($done ? '' : '/edit'));
    }

    public function move(): void
    {
        $id = $this->routeId();
        $this->foldersWith($id);
        $target = $this->postedId('target');
        $done = $this->attempt('folders.moved', function () use ($id, $target): void {
            (new Folder())->move($this->ownerId(), $id, $target);
        });
        // Al arrastrar, se vuelve a la carpeta que se estaba viendo.
        if ($this->request->post('from') !== null) {
            Response::redirect($this->urlOf($this->postedId('from')));
        }
        Response::redirect("/folders/$id" . ($done ? '' : '/edit'));
    }

    public function destroy(): void
    {
        $id = $this->routeId();
        $parentId = $this->foldersWith($id)[$id]['parent_id'];
        $this->attempt('folders.deleted', function () use ($id): void {
            (new Folder())->delete($this->ownerId(), $id);
        });
        Response::redirect($this->urlOf($parentId));
    }

    /** Descarga la carpeta, o todas, en un ZIP. */
    public function zip(): void
    {
        $id = $this->request->parameter('id') === null ? null : $this->routeId();
        if ($id !== null) {
            $this->foldersWith($id);
        }
        try {
            $zip = ZipExporter::export($this->ownerId(), $id, $this->request->input('versions') === '1', $this->selection());
        } catch (ImportException $exception) {
            Flash::add('error', $exception->getMessage());
            Response::redirect($this->urlOf($id));
        }
        session_write_close();
        ignore_user_abort(true);
        set_time_limit(300);
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zip['file']));
        header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="datos.zip"; filename*=UTF-8\'\'' . rawurlencode($zip['name']));
        readfile($zip['file']);
        @unlink($zip['file']);
    }

    /** Elementos marcados en la tabla para el ZIP, o null si no se marcó ninguno (se descarga la carpeta entera). */
    private function selection(): ?array
    {
        $selection = [];
        foreach (['folders', 'datasets', 'documents'] as $key) {
            $values = $this->request->input($key, []);
            $selection[$key] = is_array($values) ? array_values(array_unique(array_filter(array_map(
                static fn (mixed $value): int|false => is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false,
                array_slice($values, 0, 5000),
            ), static fn (int|false $value): bool => $value !== false))) : [];
        }
        return array_merge(...array_values($selection)) === [] ? null : $selection;
    }

    private function show(?int $id): void
    {
        $model = new Folder();
        $folders = $id === null ? $model->allOf($this->ownerId()) : $this->foldersWith($id);

        $this->render('folders/index', [
            'title' => $id === null ? Lang::get('folders.title') : $folders[$id]['name'],
            'folderId' => $id,
            'folders' => $folders,
            'children' => Folder::children($folders, $id),
            'datasets' => $model->datasetsIn($this->ownerId(), $id),
            'documents' => (new Document())->inFolder($this->ownerId(), $id),
            'breadcrumbs' => $this->breadcrumbs($folders, $id),
        ]);
    }

    private function breadcrumbs(array $folders, ?int $id, ?string $last = null): array
    {
        $crumbs = [['label' => Lang::get('folders.title'), 'url' => '/folders', 'icon' => 'folder']];
        foreach (Folder::path($folders, $id) as $folder) {
            $crumbs[] = ['label' => $folder['name'], 'url' => '/folders/' . $folder['id']];
        }
        if ($last !== null) {
            $crumbs[] = ['label' => $last, 'url' => null];
        } else {
            $crumbs[array_key_last($crumbs)]['url'] = null;
        }

        return $crumbs;
    }

    private function attempt(string $success, callable $work): bool
    {
        try {
            $work();
        } catch (FolderException $exception) {
            Flash::add('error', $exception->getMessage());
            return false;
        }
        Flash::add('success', Lang::get($success));
        return true;
    }

    /** Carpetas del usuario; 404 si la indicada no es suya. */
    private function foldersWith(int $id): array
    {
        $folders = (new Folder())->allOf($this->ownerId());
        return isset($folders[$id]) ? $folders : throw $this->notFound();
    }

    private function urlOf(?int $id): string
    {
        $exists = $id !== null && isset((new Folder())->allOf($this->ownerId())[$id]);
        return $exists ? "/folders/$id" : '/folders';
    }

    private function routeId(): int
    {
        $id = filter_var($this->request->parameter('id'), FILTER_VALIDATE_INT);
        return $id === false ? throw $this->notFound() : $id;
    }

    private function postedId(string $key): ?int
    {
        $value = $this->postedText($key);
        if ($value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        return $id === false ? throw $this->notFound() : $id;
    }

    private function postedText(string $key): string
    {
        $value = $this->request->post($key, '');
        return is_string($value) ? $value : '';
    }

    private function notFound(): HttpException
    {
        return new HttpException(Lang::get('folders.error.not_found'), 404);
    }

    private function ownerId(): int
    {
        return (int) Auth::id();
    }
}
