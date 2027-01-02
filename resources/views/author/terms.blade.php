<x-app-layout>
    @php($signed = $author->hasAcceptedTerms())
    <x-slot name="header">
        <h1 class="text-2xl font-bold">📜 Syarat dan Ketentuan Penulis</h1>
        <p class="mt-1 text-sm text-slate-500">Versi {{ \App\Models\Author::TERMS_VERSION }}</p>
    </x-slot>

    <div class="mx-auto max-w-3xl px-4 py-8">
        @if (session('status'))
            <div class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ session('status') }}</div>
        @endif

        @if($signed)
            <div class="mb-6 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">
                ✓ Ditandatangani oleh <strong>{{ $author->terms_signature }}</strong> pada {{ $author->terms_accepted_at->translatedFormat('d F Y, H:i') }}.
            </div>
        @else
            <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                <p class="font-semibold">🔒 Halaman penulis terkunci sampai kamu menandatangani syarat ini</p>
                <p class="mt-1">Baca syaratnya, lalu isi persetujuan di bagian bawah. Buku yang sudah tayang tetap dijual dan royaltinya tetap tercatat.</p>
            </div>
        @endif

        <div class="card p-6 prose prose-slate max-w-none">
            @include('author.partials.terms-body')
        </div>

        @unless($signed)
            <form method="POST" action="{{ route('author.terms.accept') }}" class="card mt-6 space-y-4 p-6">
                @csrf
                <input type="hidden" name="version" value="{{ \App\Models\Author::TERMS_VERSION }}">
                <h2 class="text-lg font-bold">Persetujuan Penulis</h2>

                @if($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                    </div>
                @endif

                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="agree" value="1" required @checked(old('agree')) class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span>Saya sudah membaca dan menyetujui Syarat dan Ketentuan Penulis, termasuk pembagian hasil penjualan.</span>
                </label>
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="responsible" value="1" required @checked(old('responsible')) class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span>Saya <strong>bertanggung jawab sepenuhnya dan secara pribadi</strong> atas setiap karya yang saya kirim ke bukudigi.com.</span>
                </label>

                <div>
                    <label for="signature" class="mb-1 block text-sm font-medium text-slate-700">Tanda tangan: ketik nama lengkap sesuai KTP</label>
                    <input id="signature" name="signature" type="text" required minlength="3" maxlength="120" autocomplete="name"
                           value="{{ old('signature') }}" class="input" style="font-family: 'Segoe Script', 'Brush Script MT', cursive; font-size: 1.35rem">
                    <p class="mt-1 text-xs text-slate-500">{{ now()->translatedFormat('d F Y') }}. Nama, waktu, alamat IP, dan perangkatmu dicatat sebagai bukti persetujuan.</p>
                </div>

                <button type="submit" class="btn-primary w-full !py-3">Setuju dan Tanda Tangani</button>
            </form>
        @endunless

        <div class="card mt-6 p-6">
            <h2 class="text-lg font-bold">📤 Cara upload buku</h2>
            <div class="prose prose-slate mt-3 max-w-none text-sm">@include('author.partials.upload-guide')</div>
        </div>

        @if($signed)
            <a href="{{ route('author.dashboard') }}" class="btn-outline mt-4 w-full !py-3">Kembali ke Dashboard</a>
        @endif
    </div>
</x-app-layout>
