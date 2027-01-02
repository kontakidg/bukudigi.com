<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Midtrans webhook tidak punya CSRF token — exempt path-nya.
        $middleware->validateCsrfTokens(except: [
            'api/midtrans/notify',
            'api/duitku/callback',
            'pembayaran/mayar/callback',
        ]);

        $middleware->alias([
            'reader.token' => \App\Http\Middleware\ReaderToken::class,
            'marketplace' => \App\Http\Middleware\MarketplaceOnly::class,
            'author.terms' => \App\Http\Middleware\AuthorTermsAccepted::class,
        ]);

        // http:// dan www. → https://bukudigi.com (SEO: satu alamat)
        $middleware->web(prepend: [\App\Http\Middleware\CanonicalHost::class]);

        // Soft maintenance mode (toggleable via admin Site Settings)
        $middleware->web(append: [
            \App\Http\Middleware\MaintenanceMode::class,
            \App\Http\Middleware\AffiliateTracker::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
