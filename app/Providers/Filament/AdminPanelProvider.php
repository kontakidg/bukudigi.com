<?php

namespace App\Providers\Filament;

use App\Http\Controllers\Admin\BookProjectFileController;
use App\Support\BookCatalog;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('bukudigi')
            ->brandLogo(asset('logo-white.png'))
            ->brandLogoHeight('1.75rem')
            ->favicon(asset('favicon.png').'?v=2')
            ->sidebarCollapsibleOnDesktop()
            ->navigationItems([
                // Belum terdaftar penulis → otomatis diarahkan ke form pendaftaran
                NavigationItem::make('Halaman Penulis')
                    ->icon('heroicon-o-pencil-square')
                    ->url(fn (): string => route('author.dashboard'))
                    ->sort(100),
            ])
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->authenticatedRoutes(function () {
                Route::get('book-project-files/{project}/{file}', BookProjectFileController::class)->name('book-project-file');
                // Contoh font di Book Generator
                Route::get('book-fonts/{name}', fn (string $name) => response()->file(
                    BookCatalog::fontFile($name), ['Content-Type' => 'font/ttf', 'Cache-Control' => 'private, max-age=604800']
                ))->whereIn('name', array_unique([...array_column(BookCatalog::FONTS, 'body'), ...array_column(BookCatalog::FONTS, 'heading')]))->name('book-font');
            })
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                \App\Filament\Widgets\PlatformStatsOverview::class,
                \App\Filament\Widgets\TrendsChart::class,
            ])
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn (): HtmlString => new HtmlString(
                    \App\Models\Setting::get('maintenance_enabled')
                        ? '<div style="background:#fef3c7;border-bottom:2px solid #f59e0b;color:#78350f;padding:10px 16px;font-size:13px;font-weight:600;text-align:center;position:sticky;top:0;z-index:50;">
                            🚧 MAINTENANCE MODE AKTIF — User publik melihat halaman maintenance. Site Settings → Maintenance untuk matikan.
                          </div>'
                        : ''
                )
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): HtmlString => new HtmlString(<<<'HTML'
                    <style>
                        /* Topbar background slate-900 (samakan dengan footer homepage) */
                        .fi-topbar > nav {
                            background-color: #0f172a !important;
                            border-bottom-color: #1e293b !important;
                        }
                        .fi-topbar > nav .fi-logo,
                        .fi-topbar > nav button,
                        .fi-topbar > nav a {
                            color: #f1f5f9 !important;
                        }
                        .fi-topbar > nav button:hover,
                        .fi-topbar > nav a:hover {
                            color: #ffffff !important;
                        }
                        .fi-topbar > nav .fi-icon-btn {
                            color: #cbd5e1 !important;
                        }
                        /* Brand image — hilangkan text "bukudigi" karena logo sudah punya teks */
                        .fi-topbar .fi-logo span,
                        .fi-sidebar-header .fi-logo span {
                            display: none !important;
                        }
                        .fi-topbar .fi-logo img,
                        .fi-sidebar-header .fi-logo img {
                            filter: brightness(1) !important;
                        }

                        /* Sidebar header (area logo pojok kiri atas) — samakan dengan topbar */
                        .fi-sidebar-header,
                        aside.fi-sidebar > header,
                        aside.fi-sidebar > div:first-child,
                        .fi-sidebar > .fi-sidebar-header,
                        [class*="fi-sidebar-header"] {
                            background-color: #0f172a !important;
                            background: #0f172a !important;
                            border-bottom: 1px solid #1e293b !important;
                            border-right: 1px solid #1e293b !important;
                            box-shadow: none !important;
                        }
                        .fi-sidebar-header *,
                        aside.fi-sidebar > header * {
                            background-color: transparent !important;
                        }
                        .fi-sidebar-header .fi-icon-btn,
                        .fi-sidebar-header button,
                        .fi-sidebar-header a,
                        aside.fi-sidebar > header button,
                        aside.fi-sidebar > header a {
                            color: #cbd5e1 !important;
                        }
                        .fi-sidebar-header .fi-icon-btn:hover,
                        .fi-sidebar-header button:hover,
                        .fi-sidebar-header a:hover,
                        aside.fi-sidebar > header button:hover {
                            color: #ffffff !important;
                        }
                        /* Container/wrapper di atas yang mungkin punya bg putih */
                        .fi-layout > header,
                        .fi-main-ctn > header,
                        .fi-sidebar {
                            border-right-color: #1e293b !important;
                        }
                    </style>
                HTML)
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
