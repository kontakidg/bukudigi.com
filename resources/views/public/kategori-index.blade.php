@extends('layouts.app')

@php
    $pageTitle = \App\Support\Seo::title('Kategori Ebook: Bisnis, Novel, Resep & Lainnya');
    $pageDescription = 'Temukan ebook PDF & EPUB per kategori di bukudigi.com: bisnis, keuangan, novel, self-help, teknologi, kesehatan, resep, sejarah, dan lainnya.';
    $pageKeywords = 'kategori ebook, ebook bisnis, ebook novel, ebook self help, ebook resep, ebook kesehatan, ebook teknologi';
    $jsonLd = ['@context' => 'https://schema.org'] + \App\Support\Seo::breadcrumb(['Beranda' => route('home'), 'Kategori Ebook' => route('kategori.index')]);
@endphp

@section('content')
<section class="mx-auto max-w-7xl px-4 py-8">
    <h1 class="text-2xl font-bold">Kategori Ebook</h1>
    <p class="mt-1 text-sm text-slate-500">Jelajahi {{ $categories->count() }} kategori buku digital di bukudigi.</p>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        @foreach($categories as $cat)
            <a href="{{ route('kategori.show', $cat) }}"
               class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-5 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-3xl">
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
                        @case('hiburan') 🎬 @break
                        @case('sejarah') 🏛️ @break
                        @case('teknologi-it') 💻 @break
                        @case('seni-desain') 🎨 @break
                        @case('olahraga-fitness') 🏋️ @break
                        @case('travel-wisata') ✈️ @break
                        @case('parenting') 👨‍👩‍👧 @break
                        @case('keuangan-pribadi') 💰 @break
                        @case('marketing-media-sosial') 📣 @break
                        @case('penulisan-jurnalistik') ✍️ @break
                        @case('non-fiksi-sains') 🔬 @break
                        @default 📚
                    @endswitch
                </span>
                <h2 class="font-semibold text-slate-900">{{ $cat->name }}</h2>
                <p class="text-xs text-slate-500">{{ $cat->books_count }} buku</p>
            </a>
        @endforeach
    </div>
</section>
@endsection
