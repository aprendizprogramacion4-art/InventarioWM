<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WorkspaceProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'in:active,inactive'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $search = trim($filters['q'] ?? '');
        $state = $filters['state'] ?? '';
        $query = User::query()->where('role', 'employee');

        if ($state !== '') {
            $query->where('is_active', $state === 'active');
        }

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $match) use ($pattern): void {
                $match->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("username LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $users = $query->orderBy('name')->orderBy('id')
            ->paginate(15, ['id', 'name', 'username', 'is_active', 'auth_version'])
            ->appends($request->only(['q', 'state']));

        if ($users->currentPage() > $users->lastPage()) {
            $request->session()->reflash();

            return redirect()->to($users->url($users->lastPage()));
        }

        return view('users.index', compact('users', 'search', 'state'));
    }

    private function employeeData(Request $request, ?User $user = null): array
    {
        foreach (['name', 'username'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        $unique = Rule::unique('users', 'username');
        if ($user !== null) {
            $unique->ignore($user->getKey());
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required', 'string', 'regex:/^[A-Za-z0-9._-]+$/', 'max:100',
                $unique, Rule::notIn([(string) config('inventory.admin_username')]),
            ],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'username.regex' => 'Usa letras sin tildes, números, puntos, guiones o guiones bajos.',
            'username.unique' => 'Este nombre de usuario ya está en uso.',
            'password.confirmed' => 'Las contraseñas deben coincidir.',
            'password.min' => 'Usa al menos ocho caracteres.',
        ]);
    }

    private function currentEmployee(Request $request, User $user): Builder
    {
        $data = $request->validate([
            'record_version' => ['required', 'integer', 'min:1'],
        ], ['record_version.*' => 'Recarga la lista de empleados antes de continuar.']);

        return User::query()->whereKey($user->getKey())
            ->where('role', 'employee')
            ->where('auth_version', $data['record_version']);
    }

    private function staleAccount(): RedirectResponse
    {
        return redirect()->route('users.index')->withErrors([
            'user' => 'La cuenta cambió desde que abriste la página. Revisa sus datos antes de continuar.',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->employeeData($request);

        User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'role' => 'employee',
            'is_active' => true,
        ]);

        return redirect()->route('users.index')->with('status', 'Usuario creado correctamente.');
    }

    public function edit(User $user): View
    {
        abort_unless($user->role === 'employee', 404);

        return view('users.edit', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        $data = $this->employeeData($request, $user);

        $changes = [
            'name' => $data['name'],
            'username' => $data['username'],
        ];

        if (! empty($data['password'])) {
            $changes['password'] = Hash::make($data['password']);
        }

        if ($this->currentEmployee($request, $user)->increment('auth_version', 1, $changes) !== 1) {
            return $this->staleAccount();
        }

        $message = ! empty($data['password'])
            ? 'Empleado actualizado y contraseña restablecida. Sus sesiones anteriores deberán iniciar sesión nuevamente.'
            : 'Empleado actualizado correctamente. Sus sesiones anteriores deberán iniciar sesión nuevamente.';

        return redirect()->route('users.index')->with('status', $message);
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        if ($user->is_active && (int) session('inventory_user_id') === (int) $user->getKey()) {
            return back()->withErrors([
                'user' => 'No puedes desactivar tu propia cuenta mientras tienes la sesión abierta.',
            ]);
        }

        $active = ! $user->is_active;
        if ($this->currentEmployee($request, $user)
            ->where('is_active', $user->is_active)
            ->increment('auth_version', 1, ['is_active' => $active]) !== 1) {
            return $this->staleAccount();
        }

        $message = $active
            ? 'Cuenta de empleado activada correctamente. El empleado deberá iniciar sesión nuevamente.'
            : 'Cuenta de empleado desactivada. Se bloquearán las sesiones abiertas.';

        return redirect()->route('users.index')->with('status', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        if ((int) session('inventory_user_id') === (int) $user->getKey()) {
            return back()->withErrors(['user' => 'No puedes eliminar tu propia cuenta mientras está activa.']);
        }

        if ($this->currentEmployee($request, $user)->delete() !== 1) {
            return $this->staleAccount();
        }

        WorkspaceProfile::forget($user);

        return redirect()->route('users.index')->with('status', 'Usuario eliminado correctamente.');
    }
}
