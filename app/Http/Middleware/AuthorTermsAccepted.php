<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Semua halaman penulis terkunci sampai versi terbaru Syarat Penulis ditandatangani. */
class AuthorTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $author = $request->user()?->author;

        if ($author && ! $author->hasAcceptedTerms()) {
            return redirect()->route('author.terms');
        }

        return $next($request);
    }
}
