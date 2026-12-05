<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Response;
use App\Models\Access;
use App\Models\Dataset;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\ShareException;
use App\Services\DatasetStorage;
use App\Services\DocumentFile;
use App\Services\ImportException;
use App\Services\Markdown;

/** Documentos: se leen en la página o se descargan; nunca se ejecutan. */
final class DocumentController extends Controller
{
    public function show(): void
    {
        $document = $this->documentOrFail();
        $owner = $document['access'] === Access::OWNER;
        $userId = $this->userId();
        $folders = $owner ? (new Folder())->allOf($userId) : [];
        $dataset = $document['dataset_id'] === null ? null : (new Dataset())->findAccessible($document['dataset_id'], $userId);
        $project = $document['project_id'] === null ? null : (new Project())->find($document['project_id'], $userId);
        if ($owner) {
            $crumbs = [['label' => Lang::get('folders.title'), 'url' => '/folders']];
            foreach (Folder::path($folders, $document['folder_id']) as $folder) {
                $crumbs[] = ['label' => $folder['name'], 'url' => '/folders/' . $folder['id']];
            }
        } elseif ($dataset !== null) {
            $crumbs = [['label' => $dataset['title'], 'url' => '/datasets/' . $dataset['id'], 'icon' => 'file']];
        } elseif ($project !== null) {
            $crumbs = [
                ['label' => Lang::get('projects.title'), 'url' => '/projects'],
                ['label' => $project['name'], 'url' => '/projects/' . $project['id']],
            ];
        } else {
            $crumbs = [['label' => Lang::get('sharing.with_me'), 'url' => '/shared']];
        }
        $crumbs[] = ['label' => $document['title'], 'url' => null];

        $file = DatasetStorage::file($document['storage_path']);
        $text = in_array($document['format_code'], ['txt', 'md', 'py'], true) ? DocumentFile::text($file) : null;
        $notebook = $document['format_code'] === 'ipynb' ? DocumentFile::notebook($file) : null;
        // El Markdown se muestra con formato, convertido en HTML seguro.
        $markdown = new Markdown();
        if ($text !== null && $document['format_code'] === 'md') {
            $text['html'] = $markdown->toHtml($text['text']);
        }
        foreach ($notebook['cells'] ?? [] as $index => $cell) {
            if ($cell['type'] === 'markdown') {
                $notebook['cells'][$index]['html'] = $markdown->toHtml($cell['source']);
            }
        }
        $this->render('documents/show', [
            'title' => $document['title'],
            'document' => $document,
            'owner' => $owner,
            'dataset' => $dataset,
            'project' => $project,
            'text' => $text,
            'notebook' => $notebook,
            'targets' => Folder::tree($folders),
            'datasets' => $owner ? (new Document())->datasetChoices($userId) : [],
            'projects' => $owner && Auth::hasPermission('projects.manage') ? (new Project())->allOf($userId, Access::EDIT) : [],
            'shares' => $owner ? (new Document())->sharesOf($document['id'], $userId) : [],
            'breadcrumbs' => $crumbs,
        ]);
    }

    /** Descarga el archivo original. */
    public function download(): void
    {
        $document = $this->documentOrFail();
        $this->send($document, 'attachment');
    }

    /** Abre un PDF en el visor del navegador. */
    public function view(): void
    {
        $document = $this->documentOrFail();
        if ($document['format_code'] !== 'pdf') {
            throw $this->notFound();
        }
        $this->send($document, 'inline');
    }

    /** Imagen de una salida de un cuaderno de Jupyter. */
    public function image(): void
    {
        $document = $this->documentOrFail();
        $cell = filter_var($this->request->parameter('cell'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $output = filter_var($this->request->parameter('output'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $image = $document['format_code'] === 'ipynb' && $cell !== false && $output !== false
            ? DocumentFile::notebookImage(DatasetStorage::file($document['storage_path']), $cell, $output) : null;
        if ($image === null) {
            throw $this->notFound();
        }
        session_write_close();
        header('Content-Type: ' . $image['mime']);
        header('Content-Length: ' . strlen($image['bytes']));
        header('Cache-Control: private, max-age=3600');
        echo $image['bytes'];
    }

    public function rename(): void
    {
        $id = $this->ownedOrFail()['id'];
        $title = trim($this->postedText('title'));
        if ($title === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > Document::TITLE_LENGTH) {
            Flash::add('error', Lang::get('datasets.error.title', ['max' => Document::TITLE_LENGTH]));
        } else {
            (new Document())->rename($this->userId(), $id, $title);
            Flash::add('success', Lang::get('datasets.renamed'));
        }
        Response::redirect("/documents/$id");
    }

    public function move(): void
    {
        $id = $this->ownedOrFail()['id'];
        try {
            (new Document())->move($this->userId(), $id, $this->postedId('target'));
            Flash::add('success', Lang::get('documents.moved'));
        } catch (ImportException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        // Al arrastrar, se vuelve a la carpeta que se estaba viendo.
        Response::redirect($this->request->post('from') === null ? "/documents/$id" : $this->folderUrl($this->postedId('from')));
    }

    public function link(): void
    {
        $id = $this->ownedOrFail()['id'];
        try {
            (new Document())->link($this->userId(), $id, $this->postedId('dataset'));
            Flash::add('success', Lang::get('documents.linked'));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect("/documents/$id");
    }

    public function project(): void
    {
        $id = $this->ownedOrFail()['id'];
        try {
            (new Document())->place($this->userId(), $id, $this->postedId('project'));
            Flash::add('success', Lang::get('projects.placed'));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect("/documents/$id");
    }

    public function share(): void
    {
        $id = $this->ownedOrFail()['id'];
        try {
            (new Document())->grant($this->userId(), $id, $this->postedText('email'));
            Flash::add('success', Lang::get('sharing.saved'));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect("/documents/$id");
    }

    /** Quita un acceso: lo pide el propietario o la propia persona. */
    public function unshare(): void
    {
        $id = $this->routeId('id');
        $userId = $this->routeId('user');
        if (!(new Document())->revoke($this->userId(), $id, $userId)) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('sharing.removed'));
        Response::redirect($userId === $this->userId() ? '/shared' : "/documents/$id");
    }

    public function destroy(): void
    {
        $document = $this->ownedOrFail();
        (new Document())->softDelete($this->userId(), $document['id']);
        Flash::add('success', Lang::get('documents.deleted'));
        Response::redirect($this->folderUrl($document['folder_id']));
    }

    /**
     * Envía el archivo tal cual. Se declara su tipo y se prohíbe adivinarlo, para que el navegador no lo trate
     * como una página; un PDF abierto en el navegador no puede ejecutar código de la aplicación.
     */
    private function send(array $document, string $disposition): void
    {
        $file = DatasetStorage::file($document['storage_path']);
        if (!is_file($file)) {
            throw new \RuntimeException('Falta el archivo del documento ' . $document['id']);
        }
        session_write_close();
        header('Content-Type: ' . ($disposition === 'inline' ? 'application/pdf' : 'application/octet-stream'));
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: $disposition; filename=\"documento." . $document['format_code']
            . '"; filename*=UTF-8\'\'' . rawurlencode((string) $document['original_filename']));
        readfile($file);
    }

    private function documentOrFail(): array
    {
        return (new Document())->find($this->routeId('id'), $this->userId()) ?? throw $this->notFound();
    }

    private function ownedOrFail(): array
    {
        return (new Document())->find($this->routeId('id'), $this->userId(), Access::OWNER) ?? throw $this->notFound();
    }

    private function folderUrl(?int $id): string
    {
        $exists = $id !== null && isset((new Folder())->allOf($this->userId())[$id]);
        return $exists ? "/folders/$id" : '/folders';
    }

    private function routeId(string $name): int
    {
        $id = filter_var($this->request->parameter($name), FILTER_VALIDATE_INT);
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
        return new HttpException(Lang::get('documents.error.not_found'), 404);
    }

    private function userId(): int
    {
        return (int) Auth::id();
    }
}
