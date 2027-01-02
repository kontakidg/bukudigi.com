@extends('layouts.app')

@php
    $pageTitle = \App\Support\Seo::title('Kontak & Lokasi Toko Ebook Bandung');
    $pageDescription = 'Hubungi toko buku digital bukudigi.com: ' . \App\Support\Store::addressLine() . '. WhatsApp ' . config('store.whatsapp_display') . '.';
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'ContactPage',
                'name' => 'Kontak bukudigi.com',
                'url' => route('kontak'),
                'about' => ['@id' => route('home') . '#store'],
            ],
            \App\Support\Store::jsonLd(),
        ],
    ];
@endphp

@section('content')
@include('info._layout', [
    'title' => 'Kontak',
    'lead' => 'Ada pertanyaan soal buku, pembayaran, atau pesanan? Hubungi kami lewat WhatsApp atau email.',
])

<section class="mx-auto max-w-5xl px-4 py-12">
    <x-store-contact />

    <div class="mt-10 grid gap-4 md:grid-cols-2">
        <div class="card p-5">
            <h2 class="font-bold">📧 Email</h2>
            <ul class="mt-3 space-y-2 text-sm text-slate-700">
                <li>Umum: <a href="mailto:hello@bukudigi.com" class="font-semibold text-brand-600">hello@bukudigi.com</a></li>
                <li>Bantuan pesanan: <a href="mailto:support@bukudigi.com" class="font-semibold text-brand-600">support@bukudigi.com</a></li>
                <li>Hak cipta &amp; legal: <a href="mailto:abuse@bukudigi.com" class="font-semibold text-brand-600">abuse@bukudigi.com</a></li>
                <li>Privasi data: <a href="mailto:privacy@bukudigi.com" class="font-semibold text-brand-600">privacy@bukudigi.com</a></li>
            </ul>
        </div>
        <div class="card p-5">
            <h2 class="font-bold">🕘 Jam layanan</h2>
            <p class="mt-3 text-sm text-slate-700">Senin–Jumat, 09.00–17.00 WIB. Pesan di luar jam layanan kami balas di hari kerja berikutnya.</p>
            <p class="mt-3 text-sm text-slate-700">
                Saat menghubungi soal pesanan, sertakan <strong>kode order</strong> supaya kami bisa cek lebih cepat.
                Jawaban untuk pertanyaan umum ada di <a href="{{ route('info.faq') }}" class="font-semibold text-brand-600">FAQ</a>.
            </p>
        </div>
    </div>
</section>
@endsection
