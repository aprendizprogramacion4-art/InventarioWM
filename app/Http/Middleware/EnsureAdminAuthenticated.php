<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccessHistory;
use App\Services\AdminOtp;
use App\Services\EmployeeModules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->get('inventory_authenticated') && ! $request->session()->get('admin_authenticated')) {
            return redirect()->route('login');
        }

        if (($request->session()->get('admin_authenticated') || $request->session()->get('inventory_role') === 'admin')
            && AdminOtp::enabled() && ! hash_equals(AdminOtp::version(), (string) $request->session()->get('admin_otp_version'))) {
            AccessHistory::finish($request, 'revoked');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $role = $request->session()->get('inventory_role');
        if ($request->session()->get('admin_authenticated') && $role !== null && $role !== 'admin') {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => 'Los permisos de la sesión cambiaron. Vuelve a ingresar.']);
        }

        $access = $request->session()->get('workspace_access_id');
        if ($access) {
            $record = DB::table('workspace_accesses')->find($access);
            if (! $record || ($record->ended_at ?? null)
                || $record->username !== $request->session()->get('inventory_username')
                || $record->role !== $request->session()->get('inventory_role')) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['username' => 'Esta sesión finalizó. Vuelve a ingresar.']);
            }
        }

        // Employee and supplier sessions are bound to an active account and its current version.
        // Updating credentials or disabling an account invalidates earlier sessions.
        if (in_array($role, ['employee', 'supplier'], true)) {
            $userId = $request->session()->get('inventory_user_id');
            $account = $userId === null ? null : User::query()
                ->select(['id', 'name', 'created_at', 'role', 'supplier_id', 'is_active', 'auth_version', ...array_keys(EmployeeModules::LABELS)])
                ->whereKey($userId)
                ->where('role', $role)
                ->first();

            $sessionVersion = $request->session()->get('inventory_auth_version');
            $sessionIsCurrent = $account !== null
                && $account->is_active
                && $sessionVersion !== null
                && (int) $sessionVersion === (int) $account->auth_version;

            if ($role === 'supplier') {
                $sessionIsCurrent = $sessionIsCurrent
                    && $account->supplier_id !== null
                    && (int) $account->supplier_id === (int) $request->session()->get('inventory_supplier_id');
            }

            if (! $sessionIsCurrent) {
                AccessHistory::finish($request, 'revoked');
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'username' => $account !== null && ! $account->is_active
                        ? 'Usuario deshabilitado.'
                        : 'Tu sesión ya no está vigente. Inicia sesión nuevamente con los datos actuales de tu cuenta.',
                ]);
            }

            $request->attributes->set('inventory_account', $account);
        }

        // Supplier accounts are confined to their own portal routes.
        if ($role === 'supplier' && ! $request->routeIs('supplier.*', 'session.remaining')) {
            return redirect()->route('supplier.dashboard');
        }

        // Reject incomplete or unknown inventory sessions while preserving
        // compatibility with the administrator session created by older versions.
        $hasLegacyAdminSession = (bool) $request->session()->get('admin_authenticated');

        if (! $hasLegacyAdminSession && ! in_array($role, ['admin', 'employee', 'supplier'], true)) {
            AccessHistory::finish($request, 'revoked');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $now = now()->timestamp;
        $last = (int) $request->session()->get('inventory_last_activity', $now);
        $timeout = max(1, (int) config('inventory.idle_minutes', 30)) * 60;
        if ($now - $last >= $timeout) {
            AccessHistory::finish($request, 'idle');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => 'Tu sesión se cerró por inactividad. Vuelve a ingresar.']);
        }

        abort_unless(EmployeeModules::allows((string) $request->route()->getName()), 403);
        $request->attributes->set('idle_remaining', $timeout - ($now - $last));
        if (! $request->routeIs('workspace.alerts', 'session.remaining') || ! $request->session()->has('inventory_last_activity')) {
            $request->session()->put('inventory_last_activity', $now);
        }

        return $next($request);
    }
}
