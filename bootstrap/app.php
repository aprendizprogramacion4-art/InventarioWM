<?php

use App\Http\Middleware\EnsureAdminAuthenticated;
use App\Http\Middleware\EnsureInventoryRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up'
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the non-sensitive layout preference is written by the browser.
        $middleware->encryptCookies(except: ['wm_sidebar']);

        $middleware->alias([
            'admin' => EnsureAdminAuthenticated::class,
            'inventory.role' => EnsureInventoryRole::class,
        ]);

        // Only trust forwarded headers from a known reverse proxy. GitHub
        // Codespaces provides its own trusted forwarding layer and exposes
        // CODESPACES=true; other deployments must configure TRUSTED_PROXIES.
        $trustedProxies = env('TRUSTED_PROXIES');
        if (filter_var(env('CODESPACES', false), FILTER_VALIDATE_BOOLEAN)) {
            $trustedProxies = '*';
        }

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR |
                    Request::HEADER_X_FORWARDED_HOST |
                    Request::HEADER_X_FORWARDED_PORT |
                    Request::HEADER_X_FORWARDED_PROTO
            );
        }

        // Apply baseline security headers to every web and health response.
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laravel registra el manejo estándar de excepciones.
    })
    ->create();
