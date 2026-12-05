<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Auth;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Lang;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Role;
use App\Models\User;

final class AdminController extends Controller
{
    public function index(): void
    {
        $this->render('admin/index', [
            'title' => 'Usuarios',
            'users' => (new User())->all(),
            'breadcrumbs' => [['label' => Lang::get('admin.title'), 'url' => null, 'icon' => 'users']],
        ]);
    }

    public function create(): void
    {
        $this->render('admin/form', [
            'title' => 'Crear usuario',
            'roles' => (new Role())->all(),
            'editing' => null,
            'old' => [],
            'errors' => [],
            'breadcrumbs' => [
                ['label' => Lang::get('admin.title'), 'url' => '/admin'],
                ['label' => Lang::get('admin.create'), 'url' => null],
            ],
        ]);
    }

    public function store(): void
    {
        $data = $this->userInput();
        $validator = $this->validateUser($data, true);

        if (!$validator->passes()) {
            $this->render('admin/form', [
                'title' => 'Crear usuario',
                'roles' => (new Role())->all(),
                'editing' => null,
                'old' => $data,
                'errors' => $validator->errors(),
                'breadcrumbs' => [
                    ['label' => Lang::get('admin.title'), 'url' => '/admin'],
                    ['label' => Lang::get('admin.create'), 'url' => null],
                ],
            ]);
            return;
        }

        $id = (new User())->create($data, (int) Auth::id());
        Flash::add('success', sprintf('Usuario #%d creado correctamente.', $id));
        Response::redirect('/admin');
    }

    public function edit(): void
    {
        $user = $this->loadUser();
        $user['roles'] = (new User())->rolesFor((int) $user['id']);

        $this->render('admin/form', [
            'title' => 'Editar usuario',
            'roles' => (new Role())->all(),
            'editing' => $user,
            'old' => $user,
            'errors' => [],
            'breadcrumbs' => [
                ['label' => Lang::get('admin.title'), 'url' => '/admin'],
                ['label' => Lang::get('admin.edit'), 'url' => null],
            ],
        ]);
    }

    public function update(): void
    {
        $user = $this->loadUser();
        $data = $this->userInput();
        $validator = $this->validateUser($data, false, (int) $user['id']);

        if (!$validator->passes()) {
            $this->render('admin/form', [
                'title' => 'Editar usuario',
                'roles' => (new Role())->all(),
                'editing' => $user,
                'old' => $data,
                'errors' => $validator->errors(),
                'breadcrumbs' => [
                    ['label' => Lang::get('admin.title'), 'url' => '/admin'],
                    ['label' => Lang::get('admin.edit'), 'url' => null],
                ],
            ]);
            return;
        }

        if ((int) $user['id'] === (int) Auth::id() && $data['status'] !== 'active') {
            Flash::add('error', 'No puedes suspender tu propia cuenta.');
            Response::redirect('/admin/users/' . $user['id'] . '/edit');
        }

        if ((int) $user['id'] === (int) Auth::id() && !in_array('admin', $data['roles'], true)) {
            Flash::add('error', 'No puedes retirar tu propio rol de administrador.');
            Response::redirect('/admin/users/' . $user['id'] . '/edit');
        }

        (new User())->update((int) $user['id'], $data, (int) Auth::id());
        Flash::add('success', 'Usuario actualizado correctamente.');
        Response::redirect('/admin');
    }

    public function destroy(): void
    {
        $user = $this->loadUser();
        if ((int) $user['id'] === (int) Auth::id()) {
            Flash::add('error', 'No puedes eliminar tu propia cuenta.');
            Response::redirect('/admin');
        }

        (new User())->softDelete((int) $user['id'], (int) Auth::id());
        Flash::add('success', 'Usuario eliminado lógicamente y datos históricos conservados.');
        Response::redirect('/admin');
    }

    private function loadUser(): array
    {
        $id = filter_var($this->request->parameter('id'), FILTER_VALIDATE_INT);
        $user = $id === false ? null : (new User())->find($id);
        if ($user === null) {
            throw new HttpException('Usuario no encontrado.', 404);
        }
        return $user;
    }

    private function userInput(): array
    {
        $roles = $this->request->post('roles', []);
        return [
            'name' => trim((string) $this->request->post('name', '')),
            'email' => trim((string) $this->request->post('email', '')),
            'password' => (string) $this->request->post('password', ''),
            'status' => (string) $this->request->post('status', 'active'),
            'roles' => is_array($roles) ? array_values(array_unique($roles)) : [],
        ];
    }

    private function validateUser(array $data, bool $creating, ?int $userId = null): Validator
    {
        $users = new User();
        $validator = (new Validator())
            ->required('name', $data['name'], 'El nombre')
            ->stringMax('name', $data['name'], 150, 'El nombre')
            ->required('email', $data['email'], 'El correo electrónico')
            ->stringMax('email', $data['email'], 254, 'El correo electrónico')
            ->email('email', $data['email'], 'El correo electrónico')
            ->in('status', $data['status'], ['active', 'suspended'], 'El estado');

        if ($creating) {
            $validator->required('password', $data['password'], 'La contraseña')
                ->minimum('password', $data['password'], 12, 'La contraseña');
        } elseif ($data['password'] !== '') {
            $validator->minimum('password', $data['password'], 12, 'La contraseña');
        }

        if ($data['roles'] === []) {
            $validator->addError('roles', 'Selecciona al menos un rol.');
        }
        foreach ($data['roles'] as $role) {
            $validator->in('roles', $role, (new Role())->codes(), 'El rol');
        }

        if ($users->emailExists($data['email'], $userId)) {
            $validator->addError('email', 'Ya existe un usuario con ese correo electrónico.');
        }

        return $validator;
    }
}

