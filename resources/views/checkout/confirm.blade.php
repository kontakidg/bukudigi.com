@extends('layouts.app')

@section('content')
<section class="mx-auto max-w-2xl px-4 py-10">
    <h1 class="text-2xl font-bold">Konfirmasi Pembelian</h1>
    <p class="mt-1 text-sm text-slate-500">Cek detail order sebelum bayar.</p>

    <div class="mt-6 card overflow-hidden">
        <div class="flex gap-4 p-4">
            <div class="h-32 w-24 flex-shrink-0 overflow-hidden rounded bg-slate-100">
                @if($order->book->cover_path)
                    <img src="{{ \Illuminate\Support\Str::startsWith($order->book->cover_path, ['http://', 'https://']) ? $order->book->cover_path : asset('storage/'.$order->book->cover_path) }}"
                         alt="{{ $order->book->title }}" class="h-full w-full object-cover">
                @endif
            </div>
            <div class="flex-1">
                <h2 class="font-bold">{{ $order->book->title }}</h2>
                <p class="mt-1 text-xs text-slate-500">oleh {{ $order->book->displayAuthor() }}</p>
                @if($order->voucher_discount > 0)
                    <p class="mt-3 text-sm text-slate-500"><s>Rp {{ number_format($order->gross_amount, 0, ',', '.') }}</s></p>
                    <p class="text-xl font-bold text-brand-600">Rp {{ number_format($order->net_amount, 0, ',', '.') }}</p>
                @else
                    <p class="mt-3 text-xl font-bold text-brand-600">Rp {{ number_format($order->gross_amount, 0, ',', '.') }}</p>
                @endif
            </div>
        </div>

        @if($order->voucher_id)
            <div class="border-t border-slate-100 bg-green-50 px-4 py-3 text-xs text-green-800">
                <div class="flex items-center justify-between">
                    <span>🎟️ Voucher <strong>{{ $order->voucher->code }}</strong> — {{ $order->voucher->name }}</span>
                    <span class="font-bold">−Rp {{ number_format($order->voucher_discount, 0, ',', '.') }}</span>
                </div>
            </div>
        @endif

        <div class="border-t border-slate-100 bg-slate-50 px-4 py-3 text-xs text-slate-600">
            Order: <span class="font-mono font-semibold">{{ $order->order_code }}</span>
        </div>
    </div>

    @if($mayar)
        @include('checkout._mayar')
    @endif

    @if($duitku)
        @include('checkout._duitku')
    @endif

    @if($paypal)
        {{-- PayPal Smart Buttons --}}
        <div class="mt-6 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
            <p class="font-semibold">💳 Bayar via PayPal</p>

            {{-- Rincian konversi kurs --}}
            <div class="mt-3 overflow-hidden rounded-lg border border-blue-200 bg-white text-slate-700">
                <table class="w-full text-xs">
                    <tr class="border-b border-blue-100">
                        <td class="px-3 py-2 text-slate-500">Harga buku</td>
                        <td class="px-3 py-2 text-right font-medium">Rp {{ number_format($paypal['amount_idr'], 0, ',', '.') }}</td>
                    </tr>
                    <tr class="border-b border-blue-100">
                        <td class="px-3 py-2 text-slate-500">
                            Kurs USD/IDR
                            @if($paypal['rate_source'] === 'live')
                                <span class="ml-1 rounded-full bg-green-100 px-1.5 py-0.5 text-[10px] font-semibold text-green-700">live</span>
                            @else
                                <span class="ml-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700">fallback</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right font-medium">1 USD = Rp {{ number_format($paypal['rate'], 0, ',', '.') }}</td>
                    </tr>
                    <tr class="border-b border-blue-100">
                        <td class="px-3 py-2 text-slate-500">Perhitungan</td>
                        <td class="px-3 py-2 text-right text-slate-500">
                            Rp {{ number_format($paypal['amount_idr'], 0, ',', '.') }} ÷ {{ number_format($paypal['rate'], 0, ',', '.') }}
                        </td>
                    </tr>
                    <tr class="bg-blue-50">
                        <td class="px-3 py-2 font-semibold text-blue-900">Total dibayar ke PayPal</td>
                        <td class="px-3 py-2 text-right text-lg font-bold text-blue-700">${{ number_format($paypal['amount_usd'], 2) }} USD</td>
                    </tr>
                </table>
            </div>

            <p class="mt-2 text-[11px] text-slate-500">
                ⏱ Kurs diperbarui: {{ $paypal['rate_updated'] }}
                @if($paypal['rate_age'] > 0)
                    ({{ $paypal['rate_age'] }} menit lalu)
                @endif
                · Sumber: open.er-api.com · Kurs saat settlement PayPal dapat berbeda sedikit.
            </p>

            {{-- Info kartu yang bisa dipakai --}}
            <details class="mt-3 rounded-lg border border-blue-200 bg-white text-xs text-slate-700">
                <summary class="cursor-pointer select-none px-3 py-2 font-semibold text-blue-800 hover:bg-blue-50">
                    💳 Kartu apa saja yang bisa dipakai di PayPal? ▾
                </summary>
                <div class="border-t border-blue-100 px-3 py-3 space-y-3">
                    <div>
                        <p class="font-semibold text-slate-800 mb-1.5">Kartu Debit — harus berlogo <span class="text-blue-700">Visa</span> atau <span class="text-red-600">Mastercard</span></p>
                        <div class="grid grid-cols-2 gap-x-4 gap-y-1 text-slate-600">
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400 mb-1">Bank Digital (paling mudah)</p>
                                <ul class="space-y-0.5">
                                    <li>✓ Bank Jago <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ Jenius BTPN <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ SeaBank <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ Line Bank <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ Bank Neo (NEO+) <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ Blu by BCA Digital <span class="text-slate-400">(Mastercard)</span></li>
                                    <li>✓ Superbank <span class="text-slate-400">(Mastercard)</span></li>
                                    <li>✓ Motion Banking <span class="text-slate-400">(Visa)</span></li>
                                </ul>
                            </div>
                            <div>
                                <p class="text-[10px] font-semibold uppercase text-slate-400 mb-1">Bank Konvensional <span class="font-normal normal-case">(tipe Visa/MC)</span></p>
                                <ul class="space-y-0.5">
                                    <li>✓ BNI <span class="text-slate-400">(Visa Debit International)</span></li>
                                    <li>✓ Mandiri <span class="text-slate-400">(Visa Debit)</span></li>
                                    <li>✓ BCA <span class="text-slate-400">(Mastercard — bukan GPN)</span></li>
                                    <li>✓ BRI <span class="text-slate-400">(Visa/Mastercard)</span></li>
                                    <li>✓ CIMB Niaga <span class="text-slate-400">(Visa/Mastercard)</span></li>
                                    <li>✓ Permata <span class="text-slate-400">(Visa)</span></li>
                                    <li>✓ Danamon <span class="text-slate-400">(Visa)</span></li>
                                </ul>
                            </div>
                        </div>
                        <p class="mt-2 text-[10px] text-amber-700 bg-amber-50 rounded px-2 py-1">
                            ⚠️ Kartu debit <strong>GPN-only</strong> (tidak ada logo Visa/Mastercard) tidak bisa dipakai di PayPal. Cek kartu fisik/aplikasi bank kamu.
                        </p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 mb-1">Kartu Kredit — semua bisa</p>
                        <p class="text-slate-600">✓ Semua kartu kredit <strong>Visa</strong>, <strong>Mastercard</strong>, <strong>American Express</strong> dari bank manapun dapat digunakan langsung.</p>
                    </div>
                    <div>
                        <p class="font-semibold text-slate-800 mb-1">Belum punya kartu Visa/Mastercard?</p>
                        <p class="text-slate-600">Buka rekening <strong>Bank Jago</strong> atau <strong>Jenius</strong> secara online — kartu Visa debit aktif dalam beberapa hari dan langsung bisa dipakai di PayPal.</p>
                        <p class="mt-1.5 text-[10px] text-slate-400">⏳ QRIS, Transfer Bank, GoPay, OVO akan segera hadir.</p>
                    </div>
                </div>
            </details>
        </div>
        <div id="paypal-button-container" class="mt-6"></div>
        <div id="paypal-loading" class="mt-4 text-center text-sm text-slate-500">⏳ Memuat tombol PayPal…</div>
        <div id="paypal-error" class="mt-4 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"></div>
        <a href="{{ route('books.show', $order->book) }}" class="btn-outline mt-6 w-full !py-3">Batal</a>

        @push('scripts')
            <script src="{{ $paypal['sdk_url'] }}"></script>
            <script>
                (function () {
                    const loading = document.getElementById('paypal-loading');
                    const errorBox = document.getElementById('paypal-error');
                    const showError = (msg) => {
                        errorBox.textContent = msg;
                        errorBox.classList.remove('hidden');
                    };
                    const csrf = document.querySelector('meta[name=csrf-token]').content;

                    if (typeof paypal === 'undefined') {
                        showError('PayPal SDK gagal di-load. Cek koneksi internet & refresh halaman.');
                        loading.style.display = 'none';
                        return;
                    }

                    paypal.Buttons({
                        style: { layout: 'vertical', color: 'gold', shape: 'rect', label: 'pay' },
                        createOrder: function () {
                            return fetch(@json($paypal['create_url']), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                            }).then(r => r.json()).then(data => {
                                if (data.error) throw new Error(data.error);
                                return data.id;
                            });
                        },
                        onApprove: function (data) {
                            loading.textContent = '⏳ Memproses pembayaran…';
                            loading.style.display = 'block';
                            return fetch(@json($paypal['capture_url']), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                            }).then(r => r.json()).then(result => {
                                if (result.success) {
                                    window.location.href = result.redirect;
                                } else {
                                    showError('Pembayaran gagal: ' + (result.error || 'unknown'));
                                    loading.style.display = 'none';
                                }
                            }).catch(e => {
                                showError('Capture error: ' + e.message);
                                loading.style.display = 'none';
                            });
                        },
                        onError: function (err) {
                            showError('PayPal error: ' + (err?.message || 'unknown'));
                            loading.style.display = 'none';
                        },
                        onCancel: function () {
                            // user close popup
                        }
                    }).render('#paypal-button-container').then(() => {
                        loading.style.display = 'none';
                    });
                })();
            </script>
        @endpush
    @elseif(($duitku || $mayar) && $gateway !== 'stub' && ($snap['mode'] ?? null) !== 'live')
        {{-- Mayar / Duitku saja --}}
    @elseif(($snap['mode'] ?? null) === 'stub' && ($gateway === 'stub' || (int) $order->net_amount === 0))
        <div class="mt-6 rounded-lg border border-amber-200 bg-gradient-to-r from-amber-50 to-orange-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">🎉 Promo Early Access!</p>
            <p class="mt-1">Selamat! Kamu dapat akses gratis selama masa promo pembukaan bukudigi.com. Klik tombol di bawah untuk klaim buku ini sekarang — langsung masuk ke Perpustakaan kamu.</p>
        </div>
        <div class="mt-6 flex gap-3">
            <a href="{{ $snap['redirect_url'] }}" class="btn-primary flex-1 !py-3">🎁 Klaim Sekarang</a>
            <a href="{{ route('books.show', $order->book) }}" class="btn-outline !py-3">Batal</a>
        </div>
    @elseif(($snap['mode'] ?? null) === 'live')
        <div class="mt-6 rounded-lg bg-brand-50 p-4 text-sm text-slate-700">
            <p class="font-semibold">💳 Pilihan Pembayaran</p>
            <p class="mt-1">QRIS · Virtual Account (BCA/BNI/Mandiri/Permata/CIMB) · GoPay · OVO · DANA · ShopeePay · Kartu Kredit. Pilih metode di popup berikutnya.</p>
        </div>
        <div class="mt-6 flex gap-3">
            <button id="pay-button" class="btn-primary flex-1 !py-3">Bayar Sekarang</button>
            <a href="{{ route('books.show', $order->book) }}" class="btn-outline !py-3">Batal</a>
        </div>
        @push('scripts')
            <script src="{{ $snap['snap_js_url'] }}" data-client-key="{{ $snap['client_key'] }}"></script>
            <script>
                document.getElementById('pay-button')?.addEventListener('click', function () {
                    if (! window.snap) {
                        alert('Snap.js belum ke-load. Refresh halaman ini.');
                        return;
                    }
                    snap.pay(@json($snap['token']), {
                        onSuccess: function (result) {
                            window.location.href = '{{ route('library') }}?paid={{ $order->order_code }}';
                        },
                        onPending: function (result) {
                            window.location.href = '{{ route('library') }}?pending={{ $order->order_code }}';
                        },
                        onError: function (result) {
                            alert('Pembayaran gagal. Coba lagi atau pilih metode lain.');
                        },
                        onClose: function () {
                            // User close popup tanpa bayar — biarkan, status order tetap pending
                        }
                    });
                });
            </script>
        @endpush
    @else
        <div class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-800">
            <p class="font-semibold">⚠️ Gagal generate token pembayaran</p>
            <p class="mt-1">{{ $snap['message'] ?? 'Error tidak diketahui. Coba lagi atau hubungi support.' }}</p>
        </div>
        <div class="mt-6 flex gap-3">
            <a href="{{ route('books.show', $order->book) }}" class="btn-outline flex-1 !py-3">Kembali</a>
        </div>
    @endif

    <p class="mt-6 text-center text-xs text-slate-500">
        Dengan melanjutkan kamu setuju dengan <a href="{{ route('info.syarat') }}" class="text-brand-600 hover:underline">syarat layanan</a>.
    </p>
</section>
@endsection
