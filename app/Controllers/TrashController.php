<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Response;
use App\Models\Dataset;
use App\Models\Document;
use App\Services\DatasetStorage;

/** Papelera de conjuntos y documentos propios. */
final class TrashController extends Controller
{
    public function index(): void
    {
        $this->render('trash/index', [
            'title' => Lang::get('trash.title'),
            'datasets' => (new Dataset())->trashOf((int) Auth::id()),
            'documents' => (new Document())->trashOf((int) Auth::id()),
            'breadcrumbs' => [
                ['label' => Lang::get('folders.title'), 'url' => '/folders'],
                ['label' => Lang::get('trash.title'), 'url' => null, 'icon' => 'trash'],
            ],
        ]);
    }

    public function restore(): void
    {
        if (!(new Dataset())->restore((int) Auth::id(), $this->routeId())) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('trash.restored'));
        Response::redirect('/trash');
    }

    public function confirm(): void
    {
        $id = $this->routeId();
        $found = array_values(array_filter(
            (new Dataset())->trashOf((int) Auth::id()),
            static fn (array $dataset): bool => (int) $dataset['id'] === $id,
        ));
        $this->render('trash/confirm', [
            'title' => Lang::get('trash.delete'),
            'dataset' => $found[0] ?? throw $this->notFound(),
            'breadcrumbs' => [
                ['label' => Lang::get('folders.title'), 'url' => '/folders'],
                ['label' => Lang::get('trash.title'), 'url' => '/trash'],
                ['label' => Lang::get('trash.delete'), 'url' => null],
            ],
        ]);
    }

    public function destroy(): void
    {
        $paths = (new Dataset())->purge((int) Auth::id(), $this->routeId());
        if ($paths === null) {
            throw $this->notFound();
        }
        array_map(DatasetStorage::discard(...), $paths);
        Flash::add('success', Lang::get('trash.purged'));
        Response::redirect('/trash');
    }

    public function restoreDocument(): void
    {
        if (!(new Document())->restore((int) Auth::id(), $this->routeId())) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('trash.restored'));
        Response::redirect('/trash');
    }

    public function confirmDocument(): void
    {
        $id = $this->routeId();
        $found = array_values(array_filter(
            (new Document())->trashOf((int) Auth::id()),
            static fn (array $document): bool => (int) $document['id'] === $id,
        ));
        $this->render('trash/confirm', [
            'title' => Lang::get('trash.delete'),
            'dataset' => $found[0] ?? throw $this->notFound(),
            'action' => '/trash/documents/' . $id,
            'message' => 'trash.confirm_document',
            'breadcrumbs' => [
                ['label' => Lang::get('folders.title'), 'url' => '/folders'],
                ['label' => Lang::get('trash.title'), 'url' => '/trash'],
                ['label' => Lang::get('trash.delete'), 'url' => null],
            ],
        ]);
    }

    public function destroyDocument(): void
    {
        $path = (new Document())->purge((int) Auth::id(), $this->routeId());
        if ($path === null) {
            throw $this->notFound();
        }
        DatasetStorage::discard($path);
        Flash::add('success', Lang::get('trash.purged'));
        Response::redirect('/trash');
    }

    private function routeId(): int
    {
        $id = filter_var($this->request->parameter('id'), FILTER_VALIDATE_INT);
        return $id === false ? throw $this->notFound() : $id;
    }

    private function notFound(): HttpException
    {
        return new HttpException(Lang::get('datasets.error.not_found'), 404);
    }
}
