<footer class="mt-16 bg-slate-900 text-slate-300">
    @php $mpOn = \App\Support\Marketplace::enabled(); $addr = config('store.address'); @endphp
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 md:grid-cols-2 {{ $mpOn ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
        <div>
            <a href="{{ route('home') }}" class="inline-flex" aria-label="BukuDigi.com">
                <img src="{{ asset('logo-white.png') }}" alt="BukuDigi.com"
                     width="1200" height="279"
                     class="h-auto w-40">
            </a>
            <p class="mt-3 text-sm text-slate-400">
                Toko buku digital: ebook PDF &amp; EPUB pilihan. Beli, baca online, atau download — instan setelah bayar.
            </p>
            <a href="{{ route('aplikasi') }}" class="mt-5 inline-flex items-center gap-3 rounded-lg text-white" style="border: 1px solid #475569; padding: 8px 16px 8px 12px">
                <svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0 5-5m-5 5-5-5M4 20h16"/></svg>
                <span>
                    <span class="block text-sm font-semibold leading-tight">Pasang Aplikasi</span>
                    <span class="block text-xs text-slate-400">Android &amp; iPhone</span>
                </span>
            </a>
            @php($mayarPay = app(\App\Services\MayarService::class))
            {{-- QRIS dibayar lewat Mayar; di akun Duitku QRIS belum aktif. --}}
            @if($mayarPay->isOffered() && ! $mayarPay->isSandbox())
            <p class="mt-5 text-xs font-semibold text-slate-300">QRIS</p>
            <div class="mt-2 rounded bg-white" style="padding: 4px 3px; width: 66px">
                <img src="https://upload.wikimedia.org/wikipedia/commons/a/a2/Logo_QRIS.svg" alt="QRIS" title="QRIS"
                     loading="lazy" decoding="async" width="60" height="25" style="display: block; width: 100%; height: 25px; object-fit: contain">
            </div>
            @endif
            {{-- Bank yang aktif di akun Duitku (dicek 2027-01-01). Daftar tetap, supaya footer tidak menunggu Duitku. --}}
            @if(app(\App\Services\DuitkuService::class)->isActive() && ! config('services.duitku.sandbox'))
            <p class="mt-5 text-xs font-semibold text-slate-300">Transfer bank (Virtual Account)</p>
            <ul class="mt-2 grid gap-2" style="grid-template-columns: repeat(4, minmax(0, 1fr)); max-width: 18rem">
                @foreach([
                    'Mandiri' => 'MV.PNG', 'BRI' => 'BR.PNG', 'BNI' => 'I1.PNG', 'BSI' => 'BSI.PNG',
                    'CIMB Niaga' => 'B1.PNG', 'Permata' => 'PERMATA.PNG', 'Danamon' => 'DM.PNG', 'Maybank' => 'VA.PNG',
                    'Bank Neo Commerce' => 'NC.PNG', 'Bank Sampoerna' => 'S1.JPG', 'Bank Artha Graha' => 'AG.JPG', 'ATM Bersama' => 'A1.PNG',
                ] as $bank => $logo)
                    <li class="rounded bg-white" style="padding: 4px 3px">
                        <img src="https://images.duitku.com/hotlink-ok/{{ $logo }}" alt="{{ $bank }}" title="{{ $bank }}"
                             loading="lazy" decoding="async" width="48" height="25" style="display: block; width: 100%; height: 25px; object-fit: contain">
                    </li>
                @endforeach
            </ul>
            @endif
        </div>
        <div>
            <h4 class="mb-3 text-sm font-semibold uppercase tracking-wide text-white">Jelajahi</h4>
            <ul class="space-y-2 text-sm">
                <li><a href="{{ route('books.index') }}" class="hover:text-brand-400">Semua Buku</a></li>
                <li><a href="{{ route('kategori.index') }}" class="hover:text-brand-400">Kategori</a></li>
                <li><a href="{{ route('books.index', ['sort' => 'popular']) }}" class="hover:text-brand-400">Buku Populer</a></li>
                <li><a href="{{ route('books.index', ['sort' => 'newest']) }}" class="hover:text-brand-400">Buku Terbaru</a></li>
                <li><a href="{{ route('blog.index') }}" class="hover:text-brand-400">Blog</a></li>
            </ul>
        </div>
        @if($mpOn)
        <div>
            <h4 class="mb-3 text-sm font-semibold uppercase tracking-wide text-white">Untuk Penulis</h4>
            <ul class="space-y-2 text-sm">
                <li><a href="{{ route('jual') }}" class="hover:text-brand-400">Jadi Penulis</a></li>
                <li><a href="{{ route('info.komisi') }}" class="hover:text-brand-400">Komisi & Royalti</a></li>
                <li><a href="{{ route('info.panduan-penulis') }}" class="hover:text-brand-400">Panduan Upload</a></li>
            </ul>
        </div>
        @endif
        <div>
            <h4 class="mb-3 text-sm font-semibold uppercase tracking-wide text-white">Tentang &amp; Legal</h4>
            <ul class="space-y-2 text-sm">
                <li><a href="{{ route('info.tentang') }}" class="hover:text-brand-400">Tentang Kami</a></li>
                <li><a href="{{ route('kontak') }}" class="hover:text-brand-400">Kontak</a></li>
                <li><a href="{{ route('info.bantuan') }}" class="hover:text-brand-400">Pusat Bantuan</a></li>
                <li><a href="{{ route('info.faq') }}" class="hover:text-brand-400">FAQ</a></li>
                <li><a href="{{ route('info.syarat') }}" class="hover:text-brand-400">Syarat &amp; Ketentuan</a></li>
                <li><a href="{{ route('info.privasi') }}" class="hover:text-brand-400">Kebijakan Privasi</a></li>
            </ul>
        </div>
        <div>
            <h4 class="mb-3 text-sm font-semibold uppercase tracking-wide text-white">Hubungi Kami</h4>
            <ul class="space-y-3 text-sm">
                <li class="flex gap-2">
                    <span aria-hidden="true">📍</span>
                    <address style="font-style: normal">{{ $addr['street'] }}<br>{{ $addr['city'] }} {{ $addr['postal_code'] }}, {{ $addr['region'] }}, {{ $addr['country'] }}</address>
                </li>
                <li class="flex gap-2">
                    <span aria-hidden="true">💬</span>
                    <div>
                        <a href="{{ \App\Support\Store::whatsappUrl() }}" target="_blank" rel="noopener" class="hover:text-brand-400">WhatsApp: {{ config('store.whatsapp_display') }}</a>                    </div>
                </li>
                <li class="flex gap-2">
                    <span aria-hidden="true">📧</span>
                    <a href="mailto:{{ config('store.email') }}" class="hover:text-brand-400">{{ config('store.email') }}</a>
                </li>
            </ul>
        </div>
    </div>
    <div class="border-t border-slate-800">
        <div class="mx-auto max-w-7xl px-4 py-4 text-center text-xs text-slate-500">
            © {{ date('Y') }} bukudigi.com · Toko buku digital dari Bandung 📚
        </div>
    </div>
</footer>
