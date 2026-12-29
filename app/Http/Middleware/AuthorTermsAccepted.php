<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Penulis harus menyetujui Syarat Penulis sebelum mengirim atau mengubah karya. */
class AuthorTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $author = $request->user()?->author;

        // Aksi massal selain "submit" (mis. arsip) tetap boleh.
        $harmlessBulk = $request->routeIs('author.books.bulk') && $request->input('action') !== 'submit';

        if ($author && ! $harmlessBulk && ! $author->hasAcceptedTerms()) {
            return redirect()->route('author.terms')
                ->with('status', 'Baca dan setujui Syarat Penulis dulu sebelum mengirim atau mengubah buku.');
        }

        return $next($request);
    }
}
