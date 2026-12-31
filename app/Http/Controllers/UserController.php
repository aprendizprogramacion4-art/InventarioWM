<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmployeeActivity;
use App\Services\EmployeeModules;
use App\Services\InventoryCatalog;
use App\Services\WorkspaceProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            $pattern = '%'.InventoryCatalog::literalPattern($search).'%';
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
            'modules' => ['sometimes', 'array:'.implode(',', array_keys(EmployeeModules::LABELS)), 'required_array_keys:can_move,can_count,can_report'],
            'modules.*' => ['required', 'boolean'],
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
            ->where('auth_version', $data['record_version'])
            ->where('auth_version', $user->auth_version);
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

        EmployeeActivity::record('created', fn () => tap((new User)->forceFill([
            'name' => $data['name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'role' => 'employee',
            'is_active' => true,
        ] + ($data['modules'] ?? [])))->save());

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
        ] + ($data['modules'] ?? []);

        if (! empty($data['password'])) {
            $changes['password'] = Hash::make($data['password']);
        }

        $query = $this->currentEmployee($request, $user);
        $saved = EmployeeActivity::record(
            isset($changes['password']) ? 'password' : 'updated',
            fn () => $query->increment('auth_version', 1, $changes) === 1 ? $user : null,
            $data['username'],
        );
        if (! $saved) {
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
        $query = $this->currentEmployee($request, $user)->where('is_active', $user->is_active);
        $saved = EmployeeActivity::record(
            $active ? 'enabled' : 'disabled',
            fn () => $query->increment('auth_version', 1, ['is_active' => $active]) === 1 ? $user : null,
        );
        if (! $saved) {
            return $this->staleAccount();
        }

        $message = $active
            ? 'Cuenta de empleado activada correctamente. El empleado deberá iniciar sesión nuevamente.'
            : 'Cuenta de empleado desactivada. Se bloquearán las sesiones abiertas.';

        return redirect()->route('users.index')->with('status', $message)->with('notice_level', $active ? 'success' : 'warning');
    }

    public function revoke(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        $query = $this->currentEmployee($request, $user)->where('is_active', true);
        if (! EmployeeActivity::record('revoked', fn () => $query->increment('auth_version') === 1 ? $user : null)) {
            return $this->staleAccount();
        }

        return redirect()->route('users.index')->with('status', 'Las sesiones anteriores de '.$user->username.' se cerrarán en su próxima solicitud.');
    }

    public function activity(Request $request): View
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', Rule::in([...array_keys(EmployeeActivity::LABELS), 'login', 'failed'])],
            'employee' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $action = $filters['action'] ?? '';
        $employee = trim($filters['employee'] ?? '');
        $labels = EmployeeActivity::LABELS;
        if ($action === 'failed') {
            $query = DB::table('failed_accesses')->orderByDesc('id');
        } elseif ($action === 'login') {
            $query = DB::table('workspace_accesses')->select(['username', 'role', 'created_at'])
                ->orderByDesc('created_at')->orderBy('username')->orderBy('role');
        } else {
            $query = DB::table('employee_events')->orderByDesc('id');
            if ($action !== '') {
                $query->where('action', $action);
            }
        }
        if ($employee !== '') {
            $query->where(function ($match) use ($employee, $action): void {
                $match->where('username', $employee);
                if (! in_array($action, ['login', 'failed'], true)) {
                    $match->orWhere('previous_username', $employee);
                }
            });
        }
        $events = $query->simplePaginate(25)->appends($request->only(['employee', 'action']));

        return view('users.activity', compact('events', 'labels', 'action', 'employee'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        if ((int) session('inventory_user_id') === (int) $user->getKey()) {
            return back()->withErrors(['user' => 'No puedes eliminar tu propia cuenta mientras está activa.']);
        }

        $query = $this->currentEmployee($request, $user);
        if (! EmployeeActivity::record('deleted', fn () => $query->delete() === 1 ? $user : null)) {
            return $this->staleAccount();
        }

        WorkspaceProfile::forget($user);

        return redirect()->route('users.index')->with('status', 'Usuario eliminado correctamente.');
    }
}
