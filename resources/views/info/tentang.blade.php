@extends('layouts.app')

@php
    $pageTitle = \App\Support\Seo::title('Tentang Kami: Toko Buku Digital dari Bandung');
    $pageDescription = 'Kenali bukudigi.com, toko buku digital dari Bandung yang menjual ebook PDF & EPUB pilihan. Beli sekali, baca online atau download, tanpa langganan.';
    $pageKeywords = 'tentang bukudigi, toko buku digital bandung, toko ebook bandung';
@endphp

@section('content')
@include('info._layout', [
    'title' => 'Tentang Kami',
    'lead' => 'bukudigi.com — toko buku digital yang menjual ebook PDF & EPUB pilihan, dikelola dari Bandung.',
])

<section class="mx-auto max-w-3xl px-4 py-12">
    <div class="prose prose-slate max-w-none">
        <h2>Apa itu bukudigi.com?</h2>
        <p>
            bukudigi.com adalah toko buku digital yang menjual ebook PDF &amp; EPUB. Beli sekali, lalu baca online
            di reader bukudigi.com atau download ke perangkat kamu sendiri — tanpa langganan, tanpa aplikasi khusus.
        </p>

        <h2>Kenapa belanja di bukudigi.com</h2>
        <ul>
            <li><strong>Koleksi pilihan</strong> — setiap buku dicek dulu sebelum dijual, supaya isi dan file-nya layak dibaca.</li>
            <li><strong>Watermark personal</strong> — setiap PDF yang dibeli ada watermark nama &amp; email pembeli di setiap halaman. Kamu tetap bisa baca offline, print untuk pribadi, dan simpan permanen.</li>
            <li><strong>Baca di mana saja</strong> — buku ber-EPUB bisa dibaca langsung di browser HP/laptop, atau di-download untuk aplikasi lain.</li>
            <li><strong>Instan</strong> — setelah pembayaran berhasil, buku langsung muncul di Perpustakaan Saya.</li>
        </ul>

        <h2>Nilai yang kami pegang</h2>
        <ol>
            <li><strong>Hormat hak cipta.</strong> Kami tidak menjual buku bajakan. Pemilik hak yang merasa karyanya dilanggar bisa lapor lewat <a href="{{ route('info.bantuan') }}" class="text-brand-600">pusat bantuan</a>.</li>
            <li><strong>Privasi pembeli.</strong> Data pembelian &amp; identitas pembeli tidak dibagikan. Watermark personal hanya tampil di file milik pembeli.</li>
            <li><strong>Bahasa &amp; nilai Indonesia.</strong> Kami tidak menjual konten porno, SARA, atau diskriminatif.</li>
        </ol>

        <h2>Lokasi &amp; kontak</h2>
    </div>

    <x-store-contact class="mt-4" />

    <p class="mt-8 border-t border-slate-200 pt-6 text-sm text-slate-500">
        Punya pertanyaan atau masukan?
        <a href="{{ route('kontak') }}" class="text-brand-600 hover:underline">Buka halaman kontak →</a>
    </p>
</section>
@endsection
