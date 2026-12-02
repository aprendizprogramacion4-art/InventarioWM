<?php

namespace App\\Http\\Middleware;

use App\\Models\\User;
use Closure;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\Response;

class EnsureAdminAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->get('inventory_authenticated') && !$request->session()->get('admin_authenticated')) {
            return redirect()->route('login');
        }

        // Employee sessions must remain linked to an active database account.
        // This prevents deleted or deactivated employees from using an old session.
        if ($request->session()->get('inventory_role') === 'employee') {
            $userId = $request->session()->get('inventory_user_id');

            $isActiveEmployee = $userId !== null && User::query()
                ->whereKey($userId)
                ->where('role', 'employee')
                ->where('is_active', true)
                ->exists();

            if (!$isActiveEmployee) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'username' => 'Tu cuenta ya no está activa. Inicia sesión con una cuenta habilitada.',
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
