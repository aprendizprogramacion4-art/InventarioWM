<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WorkspaceProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::query()
                ->select(['id', 'name', 'username', 'is_active'])
                ->where('role', 'employee')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'username' => trim((string) $request->input('username')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9._-]+$/', 'max:100', 'unique:users,username', Rule::notIn([(string) config('inventory.admin_username')])],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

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

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'username' => trim((string) $request->input('username')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required',
                'string',
                'regex:/^[A-Za-z0-9._-]+$/',
                'max:100',
                Rule::unique('users', 'username')->ignore($user->getKey()),
                Rule::notIn([(string) config('inventory.admin_username')]),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $changes = [
            'name' => $data['name'],
            'username' => $data['username'],
            // Never accept role, active state, or authentication version from the form.
            'auth_version' => (int) $user->auth_version + 1,
        ];

        if (! empty($data['password'])) {
            $changes['password'] = Hash::make($data['password']);
        }

        $user->forceFill($changes)->save();

        $message = ! empty($data['password'])
            ? 'Empleado actualizado y contraseña restablecida. Sus sesiones anteriores deberán iniciar sesión nuevamente.'
            : 'Empleado actualizado correctamente. Sus sesiones anteriores deberán iniciar sesión nuevamente.';

        return redirect()->route('users.index')->with('status', $message);
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        if ($user->is_active && (int) session('inventory_user_id') === (int) $user->getKey()) {
            return back()->withErrors([
                'user' => 'No puedes desactivar tu propia cuenta mientras tienes la sesión abierta.',
            ]);
        }

        $user->forceFill([
            'is_active' => ! $user->is_active,
            'auth_version' => (int) $user->auth_version + 1,
        ])->save();

        $message = $user->is_active
            ? 'Cuenta de empleado activada correctamente. El empleado deberá iniciar sesión nuevamente.'
            : 'Cuenta de empleado desactivada. Se bloquearán las sesiones abiertas.';

        return redirect()->route('users.index')->with('status', $message);
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->role === 'employee', 404);

        if ((int) session('inventory_user_id') === (int) $user->getKey()) {
            return back()->withErrors(['user' => 'No puedes eliminar tu propia cuenta mientras está activa.']);
        }

        $user->delete();
        WorkspaceProfile::forget($user);

        return redirect()->route('users.index')->with('status', 'Usuario eliminado correctamente.');
    }
}
