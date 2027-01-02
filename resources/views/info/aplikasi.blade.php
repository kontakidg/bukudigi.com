@extends('layouts.app')

@php
    $pageTitle = \App\Support\Seo::title('Aplikasi Baca Ebook untuk Android & iPhone');
    $pageDescription = 'Pasang aplikasi bukudigi di Android atau iPhone, gratis. Baca ebook PDF dan EPUB dengan nyaman, juga tanpa internet.';
    $pageKeywords = 'aplikasi baca ebook, aplikasi ebook indonesia, pembaca epub, pembaca pdf, baca buku offline';
    $pageManifest = '/app.webmanifest'; // supaya tombol "Pasang" memasang aplikasi baca, bukan situs toko
    $apk = config('reader.apk');
    $apkMb = is_file($apk) ? number_format(filesize($apk) / 1048576, 1, ',', '.') : null;
    $guides = [
        'android' => ['Android (Chrome)', [
            'Buka halaman ini di <strong>Chrome</strong>, lalu ketuk tombol <strong>Pasang aplikasi</strong> di atas.',
            'Tombolnya tidak muncul? Ketuk menu <strong>⋮</strong> di kanan atas, lalu pilih <strong>Instal aplikasi</strong> atau <strong>Tambahkan ke layar utama</strong>.',
            'Buka ikon <strong>bukudigi</strong> di layar utama, lalu masuk dengan akunmu.',
        ]],
        'ios' => ['iPhone & iPad (Safari)', [
            'Buka halaman ini di <strong>Safari</strong>.',
            'Ketuk tombol <strong>Bagikan</strong> (kotak dengan panah ke atas).',
            'Gulir ke bawah, pilih <strong>Tambah ke Layar Utama</strong>, lalu ketuk <strong>Tambah</strong>.',
            'Buka ikon <strong>bukudigi</strong> di layar utama, lalu masuk dengan akunmu.',
        ]],
        'desktop' => ['Komputer (Chrome atau Edge)', [
            'Klik tombol <strong>Pasang aplikasi</strong> di atas, atau ikon pasang di ujung kanan kolom alamat.',
            'Aplikasi terbuka di jendelanya sendiri. Masuk dengan akunmu.',
        ]],
    ];
@endphp

@section('content')
@include('info._layout', [
    'title' => 'Aplikasi bukudigi',
    'lead' => 'Semua ebook yang kamu beli, dalam satu aplikasi yang nyaman dibaca. Gratis untuk Android, iPhone, dan komputer.',
])

<section class="mx-auto max-w-4xl px-4 py-10">
    <div class="card p-6">
        <div class="flex items-center gap-4">
            <img src="/reader-app/icon-192.png" alt="" width="72" height="72" style="width: 72px; height: 72px">
            <div>
                <h2 class="text-xl font-bold">Pasang di perangkatmu</h2>
                <p class="mt-1 text-sm text-slate-500" id="pasang-info">Ukurannya kecil dan tidak perlu lewat toko aplikasi.</p>
            </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-2">
            <button type="button" id="pasang" class="btn-primary" style="display: none">Pasang aplikasi</button>
            <a href="{{ route('app') }}" id="buka" class="btn-outline">Buka tanpa memasang</a>
        </div>
    </div>

    <h2 class="mt-10 text-xl font-bold">Cara memasang</h2>
    <div class="mt-4 grid gap-4" id="panduan">
        @foreach($guides as $key => [$name, $steps])
            <details class="card p-6" data-os="{{ $key }}">
                <summary class="font-semibold" style="cursor: pointer">{{ $name }}</summary>
                <ol class="mt-3 space-y-2 text-sm text-slate-700" style="list-style: decimal; padding-left: 1.25rem">
                    @foreach($steps as $step)<li>{!! $step !!}</li>@endforeach
                </ol>
            </details>
        @endforeach
    </div>

    @if($apkMb)
    <div id="apk">
        <h2 class="mt-10 text-xl font-bold">Unduh APK Android</h2>
        <div class="card mt-4 p-6">
            <p class="text-sm text-slate-700">Versi APK punya dua tambahan: membalik halaman dengan tombol volume dan pengingat membaca harian.</p>
            <a href="{{ route('aplikasi.apk') }}" class="btn-outline mt-4" rel="nofollow">⬇ Unduh APK ({{ $apkMb }} MB)</a>
            <ol class="mt-4 space-y-2 text-sm text-slate-700" style="list-style: decimal; padding-left: 1.25rem">
                <li>Ketuk <strong>Unduh APK</strong>, lalu buka berkas <strong>bukudigi.apk</strong> dari notifikasi atau folder Download.</li>
                <li>Kalau Android meminta izin, aktifkan <strong>Izinkan dari sumber ini</strong> untuk browsermu, lalu kembali.</li>
                <li>Ketuk <strong>Instal</strong>, lalu <strong>Buka</strong>. Kamu boleh mematikan lagi izin tadi setelah selesai.</li>
            </ol>
            <p class="mt-4 text-sm text-slate-500">Unduh hanya dari bukudigi.com. Versi baru dipasang dengan mengunduh ulang dari halaman ini; buku dan catatanmu tetap ada.</p>
        </div>
    </div>
    @endif

    <h2 class="mt-10 text-xl font-bold">Yang bisa kamu lakukan</h2>
    <ul class="mt-4 space-y-2 text-sm text-slate-700" style="list-style: disc; padding-left: 1.25rem">
        <li><strong>Baca tanpa internet.</strong> Buku yang sudah dibuka tersimpan di perangkatmu.</li>
        <li><strong>Baca bukumu yang lain.</strong> Tambahkan file EPUB dan PDF dari HP, tanpa perlu akun. Filenya tidak diunggah ke mana pun.</li>
        <li><strong>Atur sesukamu.</strong> Ukuran huruf, jarak, tema terang, sepia, dan gelap.</li>
        <li><strong>Mode teks untuk PDF.</strong> Isi PDF disusun ulang supaya pas di layar kecil.</li>
        <li><strong>Sorot dan catat.</strong> Tandai kalimat penting, lalu buka lagi dari perangkat lain.</li>
        <li><strong>Dengarkan bukunya.</strong> Teks dibacakan dengan suara dari perangkatmu.</li>
    </ul>

    <p class="mt-10 text-sm text-slate-500">
        Belum punya buku? <a href="{{ route('books.index') }}" class="font-semibold text-brand-600 hover:underline">Lihat katalog</a>.
        Ada kendala saat memasang? <a href="{{ route('kontak') }}" class="font-semibold text-brand-600 hover:underline">Hubungi kami</a>.
    </p>
</section>
@endsection

@push('scripts')
<script>
(() => {
    const ua = navigator.userAgent, $ = (id) => document.getElementById(id);
    const ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const os = ios ? 'ios' : /Android/.test(ua) ? 'android' : 'desktop';
    const mine = document.querySelector(`[data-os="${os}"]`);
    mine.open = true;
    if (ios && $('apk')) $('apk').style.display = 'none';
    $('panduan').prepend(mine);
    // Browser bawaan Instagram, Facebook, TikTok, dsb. tidak bisa memasang aplikasi.
    if (/FBAN|FBAV|Instagram|Barcelona|musical_ly|TikTok|Line\/|; wv\)/.test(ua)) {
        $('pasang-info').textContent = `Halaman ini terbuka di dalam aplikasi lain. Ketuk menunya, lalu pilih buka di ${ios ? 'Safari' : 'Chrome'} supaya bisa dipasang.`;
    }
    const done = () => { $('pasang').style.display = 'none'; $('buka').textContent = 'Buka aplikasi'; $('pasang-info').textContent = 'Aplikasi terpasang. Cari ikon bukudigi di layar utama.'; };
    let ask = null;
    addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); ask = e; $('pasang').style.display = ''; });
    addEventListener('appinstalled', done);
    $('pasang').addEventListener('click', async () => {
        if (!ask) return;
        ask.prompt();
        await ask.userChoice;
        ask = null; // satu permintaan hanya bisa dipakai sekali
        $('pasang').style.display = 'none';
    });
})();
</script>
@endpush
