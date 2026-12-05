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
use App\Models\Project;
use App\Models\ShareException;
use App\Models\Sharing;

/** Compartir conjuntos propios y ver los compartidos. */
final class ShareController extends Controller
{
    public function index(): void
    {
        $this->render('sharing/index', [
            'title' => Lang::get('sharing.with_me'),
            'breadcrumbs' => [['label' => Lang::get('sharing.with_me'), 'url' => null, 'icon' => 'file']],
            'datasets' => (new Sharing())->with($this->userId()),
            'documents' => (new Document())->sharedWith($this->userId()),
            'userId' => $this->userId(),
        ]);
    }

    public function store(): void
    {
        $id = $this->ownedOrFail();
        $permission = $this->text('permission');
        try {
            if (!in_array($permission, Sharing::PERMISSIONS, true)) {
                throw new ShareException(Lang::get('sharing.error.permission'));
            }
            (new Sharing())->grant($this->userId(), $id, $this->text('email'), $permission);
            Flash::add('success', Lang::get('sharing.saved'));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect("/datasets/$id");
    }

    public function destroy(): void
    {
        $id = $this->parameter('id');
        $memberId = $this->parameter('user');
        if (!(new Sharing())->revoke($this->userId(), $id, $memberId)) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('sharing.removed'));
        Response::redirect($memberId === $this->userId() ? '/shared' : "/datasets/$id");
    }

    public function project(): void
    {
        $id = $this->ownedOrFail();
        $value = $this->text('project');
        $projectId = $value === '' ? null : filter_var($value, FILTER_VALIDATE_INT);
        if ($projectId === false) {
            throw $this->notFound();
        }
        try {
            (new Project())->place($this->userId(), $id, $projectId);
            Flash::add('success', Lang::get('projects.placed'));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect("/datasets/$id");
    }

    private function ownedOrFail(): int
    {
        $dataset = (new Dataset())->findOwned($this->parameter('id'), $this->userId());
        return $dataset === null ? throw $this->notFound() : (int) $dataset['id'];
    }

    private function parameter(string $name): int
    {
        $id = filter_var($this->request->parameter($name), FILTER_VALIDATE_INT);
        return $id === false ? throw $this->notFound() : $id;
    }

    private function text(string $key): string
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
