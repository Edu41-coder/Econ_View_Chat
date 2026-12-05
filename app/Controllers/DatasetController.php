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
use App\Models\Chart;
use App\Models\Cleaning;
use App\Models\Dataset;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Project;
use App\Models\Search;
use App\Models\Sharing;
use App\Services\DatasetImporter;
use App\Services\DatasetStorage;
use App\Services\DocumentImporter;
use App\Services\ZipImporter;
use App\Services\ImportException;

/** Conjuntos de datos propios y compartidos. */
final class DatasetController extends Controller
{
    public function upload(): void
    {
        $folderId = $this->postedId('folder');
        $url = trim($this->postedText('source_url'));
        if ($url !== '' && (strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('#\Ahttps?://#i', $url))) {
            Flash::add('error', Lang::get('import.error.url'));
            Response::redirect($this->folderUrl($folderId));
        }

        $saved = 0;
        $files = $this->request->files('files');
        if ($files === []) {
            Flash::add('error', Lang::get('import.error.none'));
        }
        foreach ($files as $file) {
            $name = DatasetImporter::cleanName($file['name']);
            try {
                switch (ZipImporter::kind($name)) {
                    case 'dataset':
                        DatasetImporter::import($this->userId(), $folderId, $file, $url === '' ? null : $url);
                        $saved++;
                        break;
                    case 'document':
                        DocumentImporter::import($this->userId(), $folderId, $file);
                        $saved++;
                        break;
                    case 'zip':
                        $this->unzipped($name, ZipImporter::import($this->userId(), $folderId, $file, $url === '' ? null : $url));
                        break;
                    default:
                        throw DatasetImporter::error('type');
                }
            } catch (ImportException $exception) {
                Flash::add('error', '«' . $name . '»: ' . $exception->getMessage());
            }
        }
        if ($saved > 0) {
            Flash::add('success', Lang::get('import.saved', ['count' => $saved]));
        }
        Response::redirect($this->folderUrl($folderId));
    }

    /** Resumen de lo que se ha sacado de un ZIP. */
    private function unzipped(string $name, array $result): void
    {
        if ($result['datasets'] + $result['documents'] > 0) {
            Flash::add('success', Lang::get('import.zip_saved', [
                'name' => $name, 'datasets' => $result['datasets'], 'documents' => $result['documents'],
            ]));
        }
        if ($result['ignored'] !== []) {
            $list = array_slice($result['ignored'], 0, 5);
            Flash::add('error', Lang::get('import.zip_ignored', [
                'name' => $name,
                'count' => count($result['ignored']),
                'list' => implode(', ', $list) . (count($result['ignored']) > 5 ? '…' : ''),
            ]));
        }
        foreach (array_slice($result['errors'], 0, 10) as $error) {
            Flash::add('error', $error);
        }
        if (count($result['errors']) > 10) {
            Flash::add('error', Lang::get('import.zip_more', ['count' => count($result['errors']) - 10]));
        }
        if ($result['datasets'] + $result['documents'] === 0 && $result['ignored'] === [] && $result['errors'] === []) {
            Flash::add('error', Lang::get('import.zip_empty', ['name' => $name]));
        }
    }

    public function show(): void
    {
        $dataset = $this->accessibleOrFail();
        $owner = $dataset['access'] === Access::OWNER;
        $folders = $owner ? (new Folder())->allOf($this->userId()) : [];
        $project = $dataset['project_id'] === null ? null : (new Project())->find($dataset['project_id'], $this->userId());
        if ($owner) {
            $crumbs = [['label' => Lang::get('folders.title'), 'url' => '/folders']];
            foreach (Folder::path($folders, $dataset['folder_id']) as $folder) {
                $crumbs[] = ['label' => $folder['name'], 'url' => '/folders/' . $folder['id']];
            }
        } elseif ($project !== null) {
            $crumbs = [
                ['label' => Lang::get('projects.title'), 'url' => '/projects'],
                ['label' => $project['name'], 'url' => '/projects/' . $project['id']],
            ];
        } else {
            $crumbs = [['label' => Lang::get('sharing.with_me'), 'url' => '/shared']];
        }
        $crumbs[] = ['label' => $dataset['title'], 'url' => null];

        $this->render('datasets/show', [
            'title' => $dataset['title'],
            'dataset' => $dataset,
            'versions' => (new Dataset())->versionsOf((int) $dataset['id'], $this->userId()),
            'charts' => (new Chart())->allOf((int) $dataset['id'], $this->userId()),
            'pendingCleaning' => (new Cleaning())->pendingOf((int) $dataset['id']),
            'targets' => Folder::tree($folders),
            'owner' => $owner,
            'countries' => $owner ? (new Search())->countries() : [],
            'sources' => $owner ? (new Search())->sources() : [],
            'canEdit' => $dataset['access'] >= Access::EDIT,
            'shares' => $owner ? (new Sharing())->of((int) $dataset['id'], $this->userId()) : [],
            'project' => $project,
            'projects' => $owner ? (new Project())->allOf($this->userId(), Access::EDIT) : [],
            'breadcrumbs' => $crumbs,
            'documents' => (new Document())->ofDataset((int) $dataset['id'], $this->userId()),
            'chat' => ChatController::panel($dataset, $this->request->input('chat')),
        ]);
    }

    public function download(): void
    {
        $this->send($this->accessibleOrFail());
    }

    public function downloadVersion(): void
    {
        $this->send($this->versionOrFail());
    }

    public function useVersion(): void
    {
        $dataset = $this->accessibleOrFail(Access::EDIT);
        $id = (int) $dataset['id'];
        (new Dataset())->useVersion($this->userId(), $dataset['owner_id'], $id, (int) $this->versionOrFail()['id']);
        Flash::add('success', Lang::get('versions.changed'));
        Response::redirect("/datasets/$id");
    }

    private function versionOrFail(): array
    {
        $versionId = filter_var($this->request->parameter('version'), FILTER_VALIDATE_INT);
        foreach ((new Dataset())->versionsOf((int) $this->accessibleOrFail()['id'], $this->userId()) as $version) {
            if ((int) $version['id'] === $versionId) {
                return $version;
            }
        }
        throw $this->notFound();
    }

    private function send(array $dataset): void
    {
        $file = DatasetStorage::file($dataset['storage_path']);
        if (!is_file($file)) {
            throw new \RuntimeException('Falta el archivo del conjunto ' . $dataset['id']);
        }
        session_write_close();
        header('Content-Type: ' . $dataset['mime_type']);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="datos.' . $dataset['format_code']
            . '"; filename*=UTF-8\'\'' . rawurlencode((string) $dataset['original_filename']));
        readfile($file);
    }

    public function rename(): void
    {
        $id = (int) $this->findOrFail()['id'];
        $title = trim($this->postedText('title'));
        if ($title === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > Dataset::TITLE_LENGTH) {
            Flash::add('error', Lang::get('datasets.error.title', ['max' => Dataset::TITLE_LENGTH]));
        } else {
            (new Dataset())->rename($this->userId(), $id, $title);
            Flash::add('success', Lang::get('datasets.renamed'));
        }
        Response::redirect("/datasets/$id");
    }

    public function describe(): void
    {
        $id = (int) $this->findOrFail()['id'];
        $countries = (new Search())->countries();
        $sources = (new Search())->sources();
        $country = $this->postedText('country');
        $source = $this->postedText('source');
        $from = trim($this->postedText('year_from'));
        $to = trim($this->postedText('year_to'));
        $first = Dataset::year($from === '' ? $to : $from);
        $last = Dataset::year($to === '' ? $from : $to);
        $years = $from !== '' || $to !== '';
        if (($country !== '' && !isset($countries[$country])) || !isset($sources[$source])) {
            Flash::add('error', Lang::get('details.error.options'));
        } elseif ($years && ($first === null || $last === null || $first > $last)) {
            Flash::add('error', Lang::get('details.error.years', ['min' => Dataset::MIN_YEAR, 'max' => Dataset::MAX_YEAR]));
        } else {
            (new Dataset())->describe(
                $this->userId(),
                $id,
                $country === '' ? null : (int) $countries[$country]['id'],
                $first,
                $last,
                (int) $sources[$source]['id'],
            );
            Flash::add('success', Lang::get('details.saved'));
        }
        Response::redirect("/datasets/$id");
    }

    public function move(): void
    {
        $id = (int) $this->findOrFail()['id'];
        $target = $this->postedId('target');
        try {
            (new Dataset())->move($this->userId(), $id, $target);
            Flash::add('success', Lang::get('datasets.moved'));
        } catch (ImportException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        // Al arrastrar, se vuelve a la carpeta que se estaba viendo.
        Response::redirect($this->request->post('from') === null
            ? "/datasets/$id" : $this->folderUrl($this->postedId('from')));
    }

    public function destroy(): void
    {
        $dataset = $this->findOrFail();
        (new Dataset())->softDelete($this->userId(), (int) $dataset['id']);
        Flash::add('success', Lang::get('datasets.deleted'));
        Response::redirect($this->folderUrl($dataset['folder_id']));
    }

    private function findOrFail(): array
    {
        return $this->accessibleOrFail(Access::OWNER);
    }

    private function accessibleOrFail(int $minimum = Access::VIEW): array
    {
        $id = filter_var($this->request->parameter('id'), FILTER_VALIDATE_INT);
        $dataset = $id === false ? null : (new Dataset())->findAccessible($id, $this->userId(), $minimum);
        return $dataset ?? throw $this->notFound();
    }

    private function folderUrl(?int $id): string
    {
        $exists = $id !== null && isset((new Folder())->allOf($this->userId())[$id]);
        return $exists ? "/folders/$id" : '/folders';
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
        return new HttpException(Lang::get('datasets.error.not_found'), 404);
    }

    private function userId(): int
    {
        return (int) Auth::id();
    }
}
