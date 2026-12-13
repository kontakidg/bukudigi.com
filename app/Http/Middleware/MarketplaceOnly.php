<?php

namespace App\Http\Middleware;

use App\Support\Marketplace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tutup halaman marketplace (landing penulis/affiliate, pendaftaran baru, info komisi)
 * saat mode marketplace OFF. User lama yang sudah terdaftar penulis/affiliate tetap lolos.
 */
class MarketplaceOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Marketplace::allows($request->user())) {
            return $next($request);
        }

        return redirect()->route('home');
    }
}
