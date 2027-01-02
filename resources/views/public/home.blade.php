@extends('layouts.app')

@php
    $pageTitle = 'Toko Ebook Indonesia: Beli Buku Digital PDF & EPUB | bukudigi.com';
    $pageDescription = 'Beli ebook Indonesia di bukudigi.com: ' . number_format($stats['total_books']) . ' buku digital PDF & EPUB, dari bisnis, novel, sampai resep.'
        . ($minPrice ? ' Mulai Rp ' . number_format($minPrice, 0, ',', '.') . ', langsung bisa dibaca.' : ' Langsung bisa dibaca.');
    $pageKeywords = 'toko ebook, beli ebook, toko buku digital, ebook indonesia, ebook pdf, ebook epub, buku digital murah, baca buku online, download ebook, bukudigi';
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebSite',
                'name' => 'bukudigi.com',
                'alternateName' => ['BukuDigi', 'Buku Digi'],
                'url' => route('home'),
                'description' => 'Toko ebook PDF & EPUB online',
                'inLanguage' => 'id',
                'publisher' => ['@id' => route('home') . '#store'],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => route('cari') . '?q={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
            \App\Support\Store::jsonLd(),
        ],
    ];
@endphp

@section('content')
<section class="relative overflow-hidden py-16 text-white md:py-24">
    {{-- Background image --}}
    <img src="{{ asset('bg.jpg') }}" alt=""
         loading="eager" fetchpriority="high"
         class="absolute inset-0 h-full w-full object-cover"
         aria-hidden="true">
    {{-- Dark overlay supaya teks tetap terbaca (gradient indigo dim) --}}
    <div class="absolute inset-0 bg-gradient-to-br from-slate-900/75 via-brand-900/65 to-brand-700/55" aria-hidden="true"></div>

    <div class="relative mx-auto max-w-7xl px-4 text-center">
        <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-3 py-1 text-xs font-medium text-white backdrop-blur">
            📚 {{ number_format($stats['total_books']) }} ebook @marketplace· {{ number_format($stats['total_authors']) }} penulis @endmarketplace· {{ number_format($stats['total_orders']) }} pembaca
        </span>
        <h1 class="mt-4 mb-3 text-3xl font-bold leading-tight drop-shadow-md md:text-5xl">
            {{ \App\Models\Setting::get('hero_tagline_1', 'Ebook PDF dari Penulis Indonesia') }}<br class="hidden md:inline">
            <span class="text-brand-200">{{ \App\Models\Setting::get('hero_tagline_2', 'Bayar QRIS, Baca Sekarang') }}</span>
        </h1>
        <p class="mx-auto mb-8 max-w-2xl text-base text-brand-100 drop-shadow md:text-lg">
            {{ \App\Models\Setting::get('hero_subtagline', 'Toko buku digital dengan koleksi ebook pilihan. Watermark personal di setiap halaman, langsung bisa dibaca setelah bayar.') }}
        </p>

        <form action="{{ route('cari') }}" method="get" class="mx-auto max-w-2xl">
            <div class="flex flex-col gap-2 rounded-xl bg-white p-2 shadow-2xl sm:flex-row">
                <input name="q" type="search" placeholder="Cari judul atau topik…"
                       class="flex-1 rounded-lg px-3 py-3 text-slate-900 focus:outline-none">
                <button type="submit" class="btn-primary !py-3">Cari Ebook</button>
            </div>
        </form>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs text-brand-100/90 drop-shadow md:text-sm">
            <span class="inline-flex items-center gap-1.5">📄 <strong class="text-white">PDF</strong> watermarked</span>
            <span class="text-brand-300">·</span>
            <span class="inline-flex items-center gap-1.5">📖 <strong class="text-white">EPUB</strong> baca online & download</span>
            <span class="text-brand-300">·</span>
            <span class="inline-flex items-center gap-1.5">⚡ Instan setelah bayar</span>
        </div>
    </div>
</section>

{{-- 1. Kategori --}}
<section class="mx-auto max-w-7xl px-4 py-10">
    <div class="mb-4 flex items-center justify-between">
        <h2 class="text-xl font-bold">Kategori Ebook</h2>
        <a href="{{ route('kategori.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">Lihat semua →</a>
    </div>
    <div class="grid grid-cols-3 gap-3 sm:grid-cols-5 lg:grid-cols-9">
        @foreach($categories as $cat)
            <a href="{{ route('kategori.show', $cat) }}"
               class="flex flex-col items-center gap-2 rounded-lg border border-slate-200 bg-white p-4 text-center transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-2xl">
                    @switch($cat->slug)
                        @case('bisnis-investasi') 💼 @break
                        @case('edukasi-akademik') 🎓 @break
                        @case('tutorial-skill') ✨ @break
                        @case('fiksi-sastra') 📖 @break
                        @case('resep-kuliner') 🍳 @break
                        @case('kesehatan') 💚 @break
                        @case('religi') 🕌 @break
                        @case('self-help') 💡 @break
                        @case('anak') 🧸 @break
                        @default 📚
                    @endswitch
                </span>
                <span class="text-xs font-medium leading-tight">{{ $cat->name }}</span>
            </a>
        @endforeach
    </div>
</section>

{{-- 2. Buku Terbaru --}}
<section class="mx-auto max-w-7xl px-4 py-6">
    <div class="mb-4 flex items-center justify-between">
        <h2 class="text-xl font-bold">📖 Ebook Terbaru</h2>
        <a href="{{ route('books.index', ['sort' => 'newest']) }}" class="text-sm font-semibold text-brand-600 hover:underline">Lihat semua →</a>
    </div>
    @if($newestBooks->isEmpty())
        <div class="rounded-xl border-2 border-dashed border-slate-300 bg-white p-12 text-center">
            <p class="text-2xl">📚</p>
            <p class="mt-2 font-semibold">Belum ada buku live.</p>
            <p class="mt-1 text-sm text-slate-500">Koleksi buku sedang kami siapkan. Cek lagi sebentar lagi ya!</p>
        </div>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($newestBooks as $book)
                <x-book-card :book="$book" />
            @endforeach
        </div>
    @endif
</section>

{{-- Aplikasi baca --}}
<section class="mx-auto max-w-7xl px-4 py-6">
    <div class="card flex flex-wrap items-center justify-between gap-4 p-6">
        <div class="flex items-center gap-4">
            <img src="/reader-app/icon-192.png" alt="" width="56" height="56" loading="lazy" style="width: 56px; height: 56px">
            <div>
                <h2 class="text-xl font-bold">Baca lebih nyaman di aplikasi</h2>
                <p class="mt-1 text-sm text-slate-500">Gratis untuk Android dan iPhone, bisa dibaca tanpa internet.</p>
            </div>
        </div>
        <a href="{{ route('aplikasi') }}" class="btn-primary">Pasang aplikasi</a>
    </div>
</section>

{{-- 3. Buku Populer --}}
@if($popularBooks->isNotEmpty())
<section class="mx-auto max-w-7xl px-4 py-6">
    <div class="mb-4 flex items-center justify-between">
        <h2 class="text-xl font-bold">🔥 Ebook Paling Laris</h2>
        <a href="{{ route('books.index', ['sort' => 'popular']) }}" class="text-sm font-semibold text-brand-600 hover:underline">Lihat semua →</a>
    </div>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        @foreach($popularBooks as $book)
            <x-book-card :book="$book" />
        @endforeach
    </div>
</section>
@endif

{{-- Penjelasan singkat toko + tautan kategori (untuk pembaca baru dan mesin pencari) --}}
<section class="mx-auto max-w-7xl px-4 py-10">
    <div class="rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="text-xl font-bold">Beli Ebook PDF &amp; EPUB di bukudigi.com</h2>
        <p class="mt-2 text-sm text-slate-700">
            bukudigi.com adalah toko buku digital dari Bandung. Pilih ebook, bayar, lalu langsung baca di HP, tablet, atau laptop.
            Semua buku tersedia dalam format PDF, dan banyak yang punya versi EPUB untuk dibaca online.
            Ada pertanyaan? Lihat <a href="{{ route('info.faq') }}" class="font-semibold text-brand-600 hover:underline">FAQ</a>
            atau <a href="{{ route('kontak') }}" class="font-semibold text-brand-600 hover:underline">hubungi kami</a>.
        </p>
        @if($seoCategories->isNotEmpty())
            <p class="mt-3 text-sm text-slate-700">
                Topik yang tersedia:
                @foreach($seoCategories as $cat)
                    <a href="{{ route('kategori.show', $cat) }}" class="text-brand-600 hover:underline">{{ \App\Support\Seo::categoryHeading($cat) }}</a>{{ $loop->last ? '.' : ',' }}
                @endforeach
            </p>
        @endif
    </div>
</section>

{{-- 4. CTA Penulis (hanya saat mode marketplace ON) --}}
@marketplace
<section class="mx-auto max-w-7xl px-4 py-12">
    <div class="rounded-2xl bg-gradient-to-br from-brand-600 to-brand-800 p-8 text-white shadow-xl md:p-12">
        <div class="grid items-center gap-6 md:grid-cols-3">
            <div class="md:col-span-2">
                <h2 class="text-2xl font-bold md:text-3xl">Punya ebook? Jual di bukudigi.</h2>
                <p class="mt-2 text-brand-100">Royalti penulis <strong class="text-white">70%</strong> (affiliate 10%, platform 20%). Masuk rekening tanggal 5 tiap bulan. Tanpa kontrak penerbit.</p>
            </div>
            <div class="md:text-right">
                <a href="{{ route('jual') }}" class="inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3 text-sm font-semibold text-brand-700 shadow hover:bg-brand-50">
                    ✍️ Mulai Jualan
                </a>
            </div>
        </div>
    </div>
</section>
@endmarketplace
@endsection
