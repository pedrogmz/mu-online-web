<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts requests only from pages of the configured game client.
 *
 * The client runs on another subdomain and cannot send a CSRF token. The browser sets the Origin header and
 * scripts cannot change it, so an exact match gives the same protection.
 */
final class EnsureGameClientOrigin
{
    /**
     * Rejects a missing or different origin, and every request while no client is configured.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientOrigin = (string) config('services.openmu.client_origin');

        abort_if($clientOrigin === '' || $request->headers->get('Origin') !== $clientOrigin, 403);

        return $next($request);
    }
}
