<form method="POST" action="{{ route('duitku.pay', $order->order_code) }}" class="mt-6 rounded-lg bg-brand-50 p-4 text-sm text-slate-700">
    @csrf
    <p class="font-semibold">Bayar via Duitku ({{ $duitkuQris ? 'QRIS, Virtual Account, e-wallet' : 'transfer bank Virtual Account atau gerai retail' }})</p>
    @if($duitku['sandbox'])
        <p class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">
            Mode uji coba (sandbox): jangan transfer uang asli.@unless(config('services.duitku.sandbox_fulfill')) File buku belum dikirim lewat jalur ini.@endunless
        </p>
    @endif
    <div class="mt-3 space-y-2">
        @foreach($duitku['methods'] as $m)
            <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2">
                <input type="radio" name="method" value="{{ $m['code'] }}" required @checked($loop->first)>
                @if($m['image'])
                    <img src="{{ $m['image'] }}" alt="" class="h-6 w-12 object-contain">
                @endif
                <span class="flex-1">{{ $m['name'] }}</span>
            </label>
        @endforeach
    </div>
    <button type="submit" class="btn-primary mt-4 w-full !py-3">Bayar Rp {{ number_format(\App\Services\DuitkuService::amountOf($order), 0, ',', '.') }}</button>
</form>
