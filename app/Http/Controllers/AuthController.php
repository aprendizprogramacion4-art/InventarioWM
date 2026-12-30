<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccessHistory;
use App\Services\AdminOtp;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    public function create(): View|RedirectResponse
    {
        if (session('inventory_authenticated') || session('admin_authenticated')) {
            return redirect()->route(session('inventory_role') === 'supplier' ? 'supplier.dashboard' : 'dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request, RateLimiter $limiter): RedirectResponse
    {
        $otp = $request->request->all()['otp'] ?? null;
        $request->request->remove('otp');
        // Ignore accidental leading/trailing spaces in usernames while keeping
        // the configured username's case and the password exactly as entered.
        if (is_string($request->input('username'))) {
            $request->merge(['username' => trim($request->input('username'))]);
        }

        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'username.required' => 'Escribe tu usuario.',
            'password.required' => 'Escribe tu contraseña.',
        ]);

        $throttleKey = $this->throttleKey($credentials['username'], $request);

        if ($limiter->tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $this->failedAccess(null, 'limited');
            $seconds = $limiter->availableIn($throttleKey);

            return back()
                ->withErrors(['username' => "Demasiados intentos. Vuelve a intentarlo en {$seconds} segundos."])
                ->onlyInput('username');
        }

        $configuredAdmin = $credentials['username'] === (string) config('inventory.admin_username')
            && (string) config('inventory.admin_password_hash') !== ''
            && Hash::check($credentials['password'], (string) config('inventory.admin_password_hash'));
        $user = $configuredAdmin ? null : User::query()
            ->where('username', $credentials['username'])
            ->first(['id', 'username', 'password', 'role', 'supplier_id', 'is_active', 'auth_version']);
        $validAccount = $user !== null
            && in_array($user->role, ['employee', 'supplier'], true)
            && ($user->role !== 'supplier' || $user->supplier_id !== null)
            && Hash::check($credentials['password'], $user->password);

        if (! $configuredAdmin && ! $validAccount) {
            $this->failedAccess($user?->username ?? ($credentials['username'] === config('inventory.admin_username') ? $credentials['username'] : null), 'invalid');
            $limiter->hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return back()
                ->withErrors(['username' => 'Usuario o contraseña incorrectos.'])
                ->onlyInput('username');
        }

        if (! $configuredAdmin && ! $user->is_active) {
            $this->failedAccess($user->username, 'disabled');
            $limiter->hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return back()
                ->withErrors(['username' => 'Usuario deshabilitado.'])
                ->onlyInput('username');
        }

        if ($configuredAdmin && AdminOtp::enabled()) {
            if (! AdminOtp::consume($otp)) {
                $limiter->hit($throttleKey, self::LOGIN_DECAY_SECONDS);
                $this->failedAccess($credentials['username'], 'invalid');

                return back()->withErrors(['username' => 'Revisa las credenciales y usa un código nuevo de tu autenticador.'])
                    ->onlyInput('username');
            }
            $request->session()->put('admin_otp_version', AdminOtp::version());
        }

        $username = $configuredAdmin ? (string) config('inventory.admin_username') : $user->username;
        $role = $configuredAdmin ? 'admin' : $user->role;
        $accessId = AccessHistory::start($request, $username, $role);
        $limiter->clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put([
            'inventory_authenticated' => true,
            'inventory_last_activity' => now()->timestamp,
            'workspace_access_id' => $accessId,
            'inventory_role' => $role,
            'inventory_username' => $username,
            'inventory_user_id' => $configuredAdmin ? null : $user->id,
            'inventory_auth_version' => $configuredAdmin ? null : $user->auth_version,
            'inventory_supplier_id' => ! $configuredAdmin && $user->role === 'supplier' ? $user->supplier_id : null,
        ]);

        if ($configuredAdmin) {
            $request->session()->put('admin_authenticated', true);
        } else {
            $request->session()->forget('admin_authenticated');
        }

        return redirect()->intended(route($configuredAdmin || $user->role !== 'supplier' ? 'dashboard' : 'supplier.dashboard'));
    }

    private function failedAccess(?string $username, string $reason): void
    {
        // Unknown input can contain secrets pasted into the wrong field.
        DB::table('failed_accesses')->insert([
            'username' => $username,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    public function remaining(Request $request): JsonResponse
    {
        return response()->json(['seconds' => $request->attributes->get('idle_remaining')])
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request): RedirectResponse
    {
        AccessHistory::finish($request, 'manual');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function throttleKey(string $username, Request $request): string
    {
        return Str::transliterate(Str::lower($username).'|'.$request->ip());
    }
}
