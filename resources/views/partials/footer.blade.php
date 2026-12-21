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
                        <a href="{{ \App\Support\Store::whatsappUrl() }}" target="_blank" rel="noopener" class="hover:text-brand-400">WhatsApp: {{ config('store.whatsapp_display') }}</a>
                        @if(request()->routeIs('home'))
                            <br><a href="https://wa.me/6282219184648" target="_blank" rel="noopener" class="hover:text-brand-400">082219184648</a>
                        @endif
                    </div>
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
