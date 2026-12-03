<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->get('inventory_authenticated') && !$request->session()->get('admin_authenticated')) {
            return redirect()->route('login');
        }

        // Employee sessions are bound to an active account and its current version.
        // Editing, resetting a password, disabling, or re-enabling the account
        // invalidates sessions created with an older version.
        if ($request->session()->get('inventory_role') === 'employee') {
            $userId = $request->session()->get('inventory_user_id');
            $employee = $userId === null ? null : User::query()
                ->select(['id', 'is_active', 'auth_version'])
                ->whereKey($userId)
                ->where('role', 'employee')
                ->first();

            $sessionVersion = $request->session()->get('inventory_auth_version');
            $sessionIsCurrent = $employee !== null
                && $employee->is_active
                && $sessionVersion !== null
                && (int) $sessionVersion === (int) $employee->auth_version;

            if (!$sessionIsCurrent) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'username' => 'Tu sesión ya no está vigente. Inicia sesión nuevamente con los datos actuales de tu cuenta.',
                ]);
            }
        }

        // Reject incomplete or unknown inventory sessions while preserving
        // compatibility with the administrator session created by older versions.
        $role = $request->session()->get('inventory_role');
        $hasLegacyAdminSession = (bool) $request->session()->get('admin_authenticated');

        if (!$hasLegacyAdminSession && !in_array($role, ['admin', 'employee'], true)) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
