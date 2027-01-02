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

<style>
    .pasang-ikon { position: relative; flex: none; width: 72px; height: 72px; }
    .pasang-ikon::after { content: ''; position: absolute; inset: -7px; border-radius: 50%; border: 4px solid #e0e7ff; border-top-color: #4f46e5; opacity: 0; }
    .proses .pasang-ikon::after { opacity: 1; animation: pasang-putar 1s linear infinite; }
    .selesai .pasang-ikon::after { opacity: 1; border-color: #16a34a; animation: pasang-muncul .35s ease-out; }
    .pasang-bar { display: none; height: 6px; margin-top: 1rem; border-radius: 6px; background: #e0e7ff; overflow: hidden; }
    .proses .pasang-bar { display: block; }
    .pasang-bar i { display: block; width: 35%; height: 100%; border-radius: 6px; background: #4f46e5; animation: pasang-geser 1.2s ease-in-out infinite; }
    @keyframes pasang-putar { to { transform: rotate(360deg); } }
    @keyframes pasang-geser { from { transform: translateX(-100%); } to { transform: translateX(290%); } }
    @keyframes pasang-muncul { from { transform: scale(.7); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .pasang-ikon::after, .pasang-bar i { animation-duration: 4s !important; } }
</style>
<section class="mx-auto max-w-4xl px-4 py-10">
    <div class="card p-6" id="kartu-pasang">
        <div class="flex items-center gap-4">
            <span class="pasang-ikon"><img src="/reader-app/icon-192.png" alt="" width="72" height="72" style="width: 72px; height: 72px"></span>
            <div>
                <h2 class="text-xl font-bold" id="pasang-judul">Pasang di perangkatmu</h2>
                <p class="mt-1 text-sm text-slate-500" id="pasang-info" role="status">Ukurannya kecil dan tidak perlu lewat toko aplikasi.</p>
            </div>
        </div>
        <div class="pasang-bar" aria-hidden="true"><i></i></div>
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
        <div class="card mt-4 p-6" id="kartu-apk">
            <p class="text-sm text-slate-700">Versi APK sudah membawa suara narator, jadi ukurannya lebih besar tetapi bisa langsung dipakai tanpa internet. Tambahan lain: narator tetap membaca saat layar mati, balik halaman dengan tombol volume, dan pengingat membaca harian.</p>
            <a href="{{ route('aplikasi.apk') }}" class="btn-outline mt-4" rel="nofollow" id="unduh-apk">⬇ Unduh APK ({{ $apkMb }} MB)</a>
            <div class="pasang-bar" aria-hidden="true"><i></i></div>
            <p class="mt-3 text-sm font-semibold" id="apk-info" role="status" style="display: none"></p>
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
        <li><strong>Dengarkan bukunya.</strong> Narator wanita atau pria, berbahasa Indonesia dan Inggris, mengikuti bahasa bukunya.</li>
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
    const say = (state, title, text) => { $('kartu-pasang').classList.remove('proses', 'selesai'); if (state) $('kartu-pasang').classList.add(state); $('pasang-judul').textContent = title; $('pasang-info').textContent = text; };
    let ask = null, began = 0, slow, installed = false;
    // Android memberi kabar "appinstalled" sebelum ikonnya muncul. Ini memastikan aplikasinya benar-benar sudah ada di HP.
    const canCheck = os === 'android' && 'getInstalledRelatedApps' in navigator;
    const present = async () => canCheck && (await navigator.getInstalledRelatedApps().catch(() => [])).some((a) => a.platform === 'webapp');
    const done = () => {
        if (installed) return;
        installed = true;
        clearTimeout(slow);
        $('pasang').style.display = 'none';
        $('buka').style.display = '';
        $('buka').textContent = 'Buka aplikasi';
        say('selesai', 'Aplikasi terpasang', 'Cari ikon bukudigi di layar utama.');
    };
    const busy = async () => {
        began = Date.now();
        $('pasang').style.display = $('buka').style.display = 'none';
        say('proses', 'Sedang memasang…', 'Tunggu sampai ikon bukudigi muncul di HP. Jangan tutup halaman ini.');
        // Sebagian browser tidak memberi kabar selesai: jangan berputar selamanya.
        slow = setTimeout(() => { if (installed) return; $('buka').style.display = ''; say('', 'Hampir selesai', 'Pemasangan dilanjutkan oleh perangkatmu. Cek ikon bukudigi di layar utama sebentar lagi.'); }, 120000);
        while (canCheck && !installed && Date.now() - began < 300000) {
            await new Promise((r) => setTimeout(r, 1500));
            if (await present()) done();
        }
    };
    // Tanpa pemeriksaan di atas, kabar dari browser satu-satunya pegangan. Dengan pemeriksaan, kabar ini hanya cadangan.
    const told = () => setTimeout(done, canCheck ? 30000 : Math.max(0, 1500 - (Date.now() - began)));
    present().then((yes) => yes && done());
    addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); ask = e; if (!began) $('pasang').style.display = ''; });
    addEventListener('appinstalled', () => { if (!began) busy(); told(); });
    $('pasang').addEventListener('click', async () => {
        if (!ask) return;
        const now = ask;
        ask = null; // satu permintaan hanya bisa dipakai sekali
        now.prompt();
        const { outcome } = await now.userChoice;
        if (installed || began) return;
        if (outcome === 'accepted') return void busy();
        if (!ask) $('pasang').style.display = 'none';
        say('', 'Pasang di perangkatmu', 'Pemasangan dibatalkan. Kamu bisa memasangnya kapan saja lewat menu browser, lihat caranya di bawah.');
    });
    $('unduh-apk')?.addEventListener('click', () => {
        // Browser tidak memberi tahu halaman kapan unduhannya selesai, jadi pesannya tidak mengaku selesai.
        const info = $('apk-info');
        info.style.display = '';
        info.textContent = 'Mengunduh bukudigi.apk…';
        $('kartu-apk').classList.add('proses');
        clearTimeout(slow);
        slow = setTimeout(() => { $('kartu-apk').classList.remove('proses'); info.textContent = 'Langkah berikutnya: buka bukudigi.apk dari notifikasi unduhan, lalu ketuk Instal.'; }, 6000);
    });
})();
</script>
@endpush
