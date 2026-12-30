<?php

namespace App\Providers;

use App\Support\Marketplace;
use App\Support\ResendMail;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Promo Early Access aktif kalau payment gateway = stub (belum ada gateway live).
        // PAYMENT_GATEWAY selain stub (mis. duitku atau midtrans) → promo OFF, harga normal.
        View::share('isPromoMode', config('services.payment_gateway', 'stub') === 'stub');

        // @marketplace ... @endmarketplace — konten penulis/affiliate, tampil hanya
        // kalau mode marketplace ON di Site Settings (default OFF = toko buku perorangan).
        Blade::if('marketplace', fn () => Marketplace::enabled());

        try {
            ResendMail::apply();
        } catch (\Throwable $e) {
            // Database belum siap (mis. saat instalasi) — pakai .env
        }
    }
}
