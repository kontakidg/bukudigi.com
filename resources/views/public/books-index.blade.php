@extends('layouts.app')

@php
    $pageTitle = 'Semua Buku — bukudigi.com';
    $pageDescription = 'Jelajahi ' . $books->total() . ' ebook PDF & EPUB dari penulis Indonesia di bukudigi.com. Baca online atau download — watermark personal di setiap pembelian.';
@endphp

@section('content')
<section class="mx-auto max-w-7xl px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold">Semua Buku</h1>
        <p class="text-sm text-slate-500">{{ $books->total() }} buku{{ $isFiltered ? ' ditemukan' : '' }}</p>
    </div>

    <form method="get" action="{{ route('books.index') }}" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex gap-2">
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari judul, penulis, atau isi deskripsi…" aria-label="Kata kunci" class="input">
            <button type="submit" class="btn-primary">Cari</button>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <select name="kategori" aria-label="Kategori" onchange="this.form.submit()" class="input">
                <option value="">Semua kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters['kategori'] === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
            <select name="harga" aria-label="Harga" onchange="this.form.submit()" class="input">
                <option value="">Semua harga</option>
                @foreach($priceRanges as $key => $label)
                    <option value="{{ $key }}" @selected($filters['harga'] === (string) $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="format" aria-label="Format" onchange="this.form.submit()" class="input">
                <option value="">Semua format</option>
                <option value="epub" @selected($filters['format'] === 'epub')>Tersedia EPUB</option>
            </select>
            <select name="sort" aria-label="Urutkan" onchange="this.form.submit()" class="input">
                <option value="newest" @selected($sort === 'newest')>Terbaru</option>
                <option value="popular" @selected($sort === 'popular')>Paling Laris</option>
                <option value="price_low" @selected($sort === 'price_low')>Harga Terendah</option>
                <option value="price_high" @selected($sort === 'price_high')>Harga Tertinggi</option>
            </select>
        </div>
        @if($isFiltered)
            <a href="{{ route('books.index') }}" class="mt-3 inline-block text-sm font-semibold text-brand-600 hover:underline">Reset filter</a>
        @endif
    </form>

    @if($books->isEmpty())
        <div class="mt-8 rounded-xl border-2 border-dashed border-slate-300 bg-white p-12 text-center">
            <p class="text-2xl">📚</p>
            <p class="mt-2 font-semibold">{{ $isFiltered ? 'Tidak ada buku yang cocok.' : 'Belum ada buku live.' }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ $isFiltered ? 'Coba kata kunci lain atau reset filter.' : 'Buku akan muncul di sini setelah penulis upload & admin approve.' }}</p>
        </div>
    @else
        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($books as $book)
                <x-book-card :book="$book" />
            @endforeach
        </div>
        <div class="mt-8">{{ $books->links() }}</div>
    @endif
</section>
@endsection
