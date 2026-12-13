@php
    $addr = config('store.address');
@endphp

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm']) }}>
    <div class="p-6">
        <p class="text-xs font-semibold uppercase tracking-wide text-brand-600">Toko Buku</p>
        <h3 class="mt-1 text-xl font-bold text-slate-900">{{ config('store.name') }}</h3>

        <dl class="mt-5 text-sm grid gap-4 sm:grid-cols-3">
            <div class="flex gap-3">
                <dt class="text-xl leading-none" aria-hidden="true">📍</dt>
                <dd>
                    <span class="block font-semibold text-slate-900">Lokasi / Alamat</span>
                    <address class="text-slate-600" style="font-style: normal">
                        {{ $addr['street'] }}<br>
                        {{ $addr['city'] }} {{ $addr['postal_code'] }}, {{ $addr['region'] }}, {{ $addr['country'] }}
                    </address>
                </dd>
            </div>
            <div class="flex gap-3">
                <dt class="text-xl leading-none" aria-hidden="true">💬</dt>
                <dd>
                    <span class="block font-semibold text-slate-900">WhatsApp</span>
                    <a href="{{ \App\Support\Store::whatsappUrl() }}" target="_blank" rel="noopener"
                       class="text-slate-600 hover:text-brand-600">{{ config('store.whatsapp_display') }}</a>
                </dd>
            </div>
            <div class="flex gap-3">
                <dt class="text-xl leading-none" aria-hidden="true">📧</dt>
                <dd>
                    <span class="block font-semibold text-slate-900">Email</span>
                    <a href="mailto:{{ config('store.email') }}" class="text-slate-600 hover:text-brand-600">{{ config('store.email') }}</a>
                </dd>
            </div>
        </dl>
    </div>
</div>
