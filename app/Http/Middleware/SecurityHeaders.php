<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $camera = $request->routeIs('warehouse.camera') && $response->isSuccessful() ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', "camera={$camera}, geolocation=(), microphone=()");

        // HSTS must never be sent over plain HTTP. Laravel also recognizes the
        // forwarded HTTPS protocol configured for the Codespaces proxy.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
