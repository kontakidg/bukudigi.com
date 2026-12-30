<form method="POST" action="{{ route('mayar.pay', $order->order_code) }}" class="mt-6 rounded-lg bg-brand-50 p-4 text-sm text-slate-700">
    @csrf
    <p class="font-semibold">Bayar via Mayar ({{ ($duitku ?? null) && ! $duitkuQris ? 'QRIS dan e-wallet' : 'QRIS, Virtual Account, e-wallet' }})</p>
    @if($mayar['sandbox'])
        <p class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">
            Mode uji coba (sandbox): jangan transfer uang asli.@unless(config('services.mayar.sandbox_fulfill')) File buku belum dikirim lewat jalur ini.@endunless
        </p>
    @endif
    @unless(auth()->user()->phone)
        <label class="mt-3 block">
            <span class="text-xs text-slate-600">Nomor HP (diminta Mayar)</span>
            <input type="tel" name="mobile" required pattern="\+?[0-9]{9,15}" placeholder="081234567890" value="{{ old('mobile') }}" class="mt-1 w-full rounded-lg border-slate-200">
        </label>
        @error('mobile')
            <p class="mt-1 text-xs text-red-700">Isi nomor HP 9–15 digit, angka saja.</p>
        @enderror
    @endunless
    <button type="submit" class="btn-primary mt-4 w-full !py-3">Bayar Rp {{ number_format(\App\Services\DuitkuService::amountOf($order), 0, ',', '.') }}</button>
</form>
