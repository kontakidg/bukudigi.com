<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu alamat untuk mesin pencari: http:// dan www. dialihkan (301) ke APP_URL.
 * Hanya GET/HEAD, supaya callback pembayaran (POST) tidak pernah ikut dialihkan.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $host = parse_url($base, PHP_URL_HOST);

        if (app()->environment('production')
            && $request->isMethodSafe()
            && str_starts_with($base, 'https://')
            && in_array($request->getHost(), [$host, 'www.'.$host], true)
            && ($request->getHost() !== $host || ! $request->isSecure())) {
            return redirect()->away($base.$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
