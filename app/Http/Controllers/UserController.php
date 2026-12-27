<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Mostra a lista de usuários
     */
    public function index(): View
    {
        // Mostrar usuários inativos apenas para sysadmin
        if (Auth::check() && Auth::user()->hasRole('sysadmin')) {
            $users = User::getAllIncludingInactive()->load('roles');
        } else {
            $users = User::with('roles')->get();
        }

        return view('admin.users.index', compact('users'));
    }

    /**
     * Mostra o formulário para criar um novo usuário
     */
    public function create(): View
    {
        $roles = $this->availableRolesForCurrentUser();

        return view('admin.users.create', compact('roles'));
    }

    /**
     * Armazena um novo usuário no banco de dados
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'roles' => 'required|array|min:1',
            'roles.*' => 'required|string|exists:roles,name',
        ]);

        $this->ensureCanAssignRoles($request->input('roles', []));

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $user->assignRole($request->roles);

        return redirect()->route('admin.users.index')
            ->with('success', 'Usuário criado com sucesso.');
    }

    /**
     * Mostra o formulário para editar um usuário
     */
    public function edit(User $user): View
    {
        $this->ensureCanManageUser($user);

        $roles = $this->availableRolesForCurrentUser();

        return view('admin.users.edit', compact('user', 'roles'));
    }

    /**
     * Atualiza um usuário no banco de dados
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManageUser($user);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'roles' => 'required|array|min:1',
            'roles.*' => 'required|string|exists:roles,name',
        ]);

        $this->ensureCanAssignRoles($request->input('roles', []));

        $userData = [
            'name' => $request->name,
            'email' => $request->email,
        ];

        if ($request->filled('password')) {
            $request->validate([
                'password' => ['confirmed', Rules\Password::defaults()],
            ]);
            $userData['password'] = Hash::make($request->password);
        }

        $user->update($userData);
        $user->syncRoles($request->roles);

        return redirect()->route('admin.users.index')
            ->with('success', 'Usuário atualizado com sucesso.');
    }

    /**
     * Remove um usuário do banco de dados
     */
    public function destroy(User $user): RedirectResponse
    {
        $this->ensureCanManageUser($user);

        // Verificar se o usuário é o sysadmin inicial (não pode ser excluído)
        if ($user->email === 'admin@cacaloo.com.br') {
            return redirect()->route('admin.users.index')
                ->with('error', 'O usuário administrador do sistema não pode ser excluído.');
        }

        // Verificar se o usuário atual é sysadmin
        if (Auth::check() && Auth::user()->hasRole('sysadmin')) {
            // Exclusão permanente (apenas sysadmin)
            $user->delete();

            return redirect()->route('admin.users.index')
                ->with('success', 'Usuário excluído permanentemente do banco de dados.');
        } else {
            // Desativação (outros admins)
            $user->deactivate();

            return redirect()->route('admin.users.index')
                ->with('success', 'Usuário desativado com sucesso.');
        }
    }

    private function availableRolesForCurrentUser(): Collection
    {
        if (Auth::check() && Auth::user()->hasRole('sysadmin')) {
            return Role::all();
        }

        return Role::where('name', '!=', 'sysadmin')->get();
    }

    private function ensureCanManageUser(User $targetUser): void
    {
        if ($targetUser->hasRole('sysadmin') && ! (Auth::check() && Auth::user()->hasRole('sysadmin'))) {
            abort(403, 'Apenas administradores do sistema podem gerenciar usuários sysadmin.');
        }
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function ensureCanAssignRoles(array $roles): void
    {
        if (in_array('sysadmin', $roles, true) && ! (Auth::check() && Auth::user()->hasRole('sysadmin'))) {
            abort(403, 'Apenas administradores do sistema podem atribuir o papel sysadmin.');
        }
    }
}
