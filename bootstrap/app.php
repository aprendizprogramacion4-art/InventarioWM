<?php

use App\Http\Middleware\EnsureAdminAuthenticated;
use App\Http\Middleware\EnsureInventoryRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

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
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            $messages = [
                403 => ['Acceso restringido', 'Tu cuenta no tiene permiso para abrir esta sección. Solicita acceso al administrador si lo necesitas.'],
                404 => ['Página no encontrada', 'Comprueba el enlace o busca el registro desde el menú principal.'],
                419 => ['Sesión vencida', 'Abre el formulario de nuevo y comprueba los datos antes de enviarlo.'],
                500 => ['No pudimos completar la operación', 'Comprueba si el cambio se guardó antes de repetirlo. Si el problema continúa, avisa al administrador.'],
            ];
            if (! isset($messages[$status]) && $status < 500) {
                return $response;
            }

            [$title, $detail] = $messages[$status] ?? $messages[500];
            $headers = ['Cache-Control' => 'private, no-store'];
            if ($response->headers->has('Retry-After')) {
                $headers['Retry-After'] = $response->headers->get('Retry-After');
            }

            return $request->expectsJson()
                ? response()->json(['message' => $title], $status, $headers)
                : response()->view('errors.inventory', compact('status', 'title', 'detail'), $status, $headers);
        });
    })
    ->create();
