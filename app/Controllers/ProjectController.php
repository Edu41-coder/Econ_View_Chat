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
use App\Models\Document;
use App\Models\Project;
use App\Models\ShareException;
use App\Models\Sharing;

/** Proyectos propios o en los que participa el usuario. */
final class ProjectController extends Controller
{
    public function index(): void
    {
        $this->render('projects/index', [
            'title' => Lang::get('projects.title'),
            'breadcrumbs' => [['label' => Lang::get('projects.title'), 'url' => null, 'icon' => 'users']],
            'projects' => (new Project())->allOf($this->userId()),
        ]);
    }

    public function store(): void
    {
        $url = '/projects';
        $this->attempt('projects.created', function () use (&$url): void {
            [$name, $description] = $this->details();
            $url = '/projects/' . (new Project())->create($this->userId(), $name, $description);
        });
        Response::redirect($url);
    }

    public function show(): void
    {
        $project = $this->projectOrFail();
        $model = new Project();
        $this->render('projects/show', [
            'title' => $project['name'],
            'project' => $project,
            'members' => $model->members($project['id']),
            'datasets' => $model->datasets($project['id']),
            'documents' => (new Document())->ofProject($project['id']),
            'userId' => $this->userId(),
            'breadcrumbs' => [
                ['label' => Lang::get('projects.title'), 'url' => '/projects'],
                ['label' => $project['name'], 'url' => null],
            ],
        ]);
    }

    public function update(): void
    {
        $id = $this->ownedOrFail();
        $this->attempt('projects.updated', function () use ($id): void {
            [$name, $description] = $this->details();
            (new Project())->update($this->userId(), $id, $name, $description);
        });
        Response::redirect("/projects/$id");
    }

    public function destroy(): void
    {
        $id = $this->ownedOrFail();
        $this->attempt('projects.deleted', fn () => (new Project())->delete($this->userId(), $id));
        Response::redirect('/projects');
    }

    public function addMember(): void
    {
        $id = $this->ownedOrFail();
        $this->attempt('projects.member_saved', function () use ($id): void {
            (new Project())->addMember($this->userId(), $id, $this->text('email'), $this->permission());
        });
        Response::redirect("/projects/$id");
    }

    public function removeMember(): void
    {
        $id = $this->projectOrFail()['id'];
        $memberId = $this->parameter('user');
        if (!(new Project())->removeMember($this->userId(), $id, $memberId)) {
            throw $this->notFound();
        }
        $left = $memberId === $this->userId();
        Flash::add('success', Lang::get($left ? 'projects.left' : 'projects.member_removed'));
        Response::redirect($left ? '/projects' : "/projects/$id");
    }

    public function withdraw(): void
    {
        $id = $this->projectOrFail()['id'];
        if (!(new Project())->withdraw($this->userId(), $id, $this->parameter('dataset'))) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('projects.withdrawn'));
        Response::redirect("/projects/$id");
    }

    public function withdrawDocument(): void
    {
        $id = $this->projectOrFail()['id'];
        if (!(new Document())->withdraw($this->userId(), $id, $this->parameter('document'))) {
            throw $this->notFound();
        }
        Flash::add('success', Lang::get('projects.withdrawn'));
        Response::redirect("/projects/$id");
    }

    /** @return array{string, string} */
    private function details(): array
    {
        $name = trim($this->text('name'));
        $description = trim($this->text('description'));
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > Project::NAME_LENGTH
            || preg_match('/\p{Cc}/u', $name)) {
            throw new ShareException(Lang::get('projects.error.name', ['max' => Project::NAME_LENGTH]));
        }
        if (!mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > Project::DESCRIPTION_LENGTH) {
            throw new ShareException(Lang::get('projects.error.description', ['max' => Project::DESCRIPTION_LENGTH]));
        }
        return [$name, $description];
    }

    private function permission(): string
    {
        $permission = $this->text('permission');
        return in_array($permission, Sharing::PERMISSIONS, true)
            ? $permission : throw new ShareException(Lang::get('sharing.error.permission'));
    }

    private function attempt(string $success, callable $work): void
    {
        try {
            $work();
            Flash::add('success', Lang::get($success));
        } catch (ShareException $exception) {
            Flash::add('error', $exception->getMessage());
        }
    }

    private function projectOrFail(): array
    {
        return (new Project())->find($this->parameter('id'), $this->userId()) ?? throw $this->notFound();
    }

    private function ownedOrFail(): int
    {
        $project = $this->projectOrFail();
        return $project['level'] === Access::OWNER ? $project['id'] : throw $this->notFound();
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
        return new HttpException(Lang::get('projects.error.not_found'), 404);
    }

    private function userId(): int
    {
        return (int) Auth::id();
    }
}
