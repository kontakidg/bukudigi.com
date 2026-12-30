@extends('layouts.app')

@section('content')
<section class="mx-auto max-w-2xl px-4 py-10">
    <h1 class="text-2xl font-bold">Keranjang</h1>

    @if(session('status'))
        <div class="mt-4 rounded-lg bg-brand-50 p-3 text-sm text-slate-700">{{ session('status') }}</div>
    @endif

    @if($books->isEmpty())
        <div class="mt-6 card p-4 text-sm text-slate-600">Keranjang masih kosong.</div>
        <a href="{{ route('books.index') }}" class="btn-primary mt-4 !py-3">Lihat Semua Buku</a>
    @else
        <div class="mt-6 card overflow-hidden">
            @foreach($books as $book)
                <div class="flex items-center gap-4 border-b border-slate-100 p-4">
                    <div class="h-32 w-24 flex-shrink-0 overflow-hidden rounded bg-slate-100">
                        @if($book->cover_path)
                            <img src="{{ \Illuminate\Support\Str::startsWith($book->cover_path, ['http://', 'https://']) ? $book->cover_path : asset('storage/'.$book->cover_path) }}"
                                 alt="{{ $book->title }}" class="h-full w-full object-cover">
                        @endif
                    </div>
                    <div class="flex-1">
                        <a href="{{ route('books.show', $book) }}" class="font-bold hover:text-brand-600">{{ $book->title }}</a>
                        <p class="mt-1 text-xs text-slate-500">oleh {{ $book->displayAuthor() }}</p>
                        <p class="mt-2 font-bold text-brand-600">Rp {{ number_format($book->price, 0, ',', '.') }}</p>
                        <form method="POST" action="{{ route('cart.remove', $book) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs text-red-600 hover:underline">Hapus</button>
                        </form>
                    </div>
                </div>
            @endforeach
            <div class="flex items-center justify-between bg-slate-50 px-4 py-3 text-sm">
                <span>Total {{ $books->count() }} buku</span>
                <span class="text-xl font-bold text-brand-600">Rp {{ number_format($total, 0, ',', '.') }}</span>
            </div>
        </div>

        @php($duitkuQris = $duitku && collect($duitku['methods'])->contains(fn ($m) => str_contains(strtoupper($m['name']), 'QRIS')))
        @if($duitku)
            <form method="POST" action="{{ route('cart.pay') }}" class="mt-6 rounded-lg bg-brand-50 p-4 text-sm text-slate-700">
                @csrf
                <p class="font-semibold">Bayar via Duitku ({{ $duitkuQris ? 'QRIS, Virtual Account, e-wallet' : 'transfer bank Virtual Account atau gerai retail' }})</p>
                <p class="mt-1 text-xs text-slate-500">Pembayaran hanya untuk buku yang ada di keranjang. Voucher hanya berlaku lewat tombol Beli di halaman buku.</p>
                @if($duitku['sandbox'])
                    <p class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">Mode uji coba (sandbox): jangan transfer uang asli.</p>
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
                <button type="submit" class="btn-primary mt-4 w-full !py-3">Bayar {{ $books->count() }} buku · Rp {{ number_format($total, 0, ',', '.') }}</button>
            </form>
        @endif

        @if($mayar)
        <form method="POST" action="{{ route('cart.pay') }}" class="mt-6 rounded-lg bg-brand-50 p-4 text-sm text-slate-700">
            @csrf
            <p class="font-semibold">Bayar via Mayar ({{ ($duitku ?? null) && ! $duitkuQris ? 'QRIS dan e-wallet' : 'QRIS, Virtual Account, e-wallet' }})</p>
            <p class="mt-1 text-xs text-slate-500">Pembayaran hanya untuk buku yang ada di keranjang. Voucher hanya berlaku lewat tombol Beli di halaman buku.</p>
            @if($mayar['sandbox'])
                <p class="mt-2 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900">Mode uji coba (sandbox): jangan transfer uang asli.</p>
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
            <button type="submit" class="btn-primary mt-4 w-full !py-3">Bayar {{ $books->count() }} buku · Rp {{ number_format($total, 0, ',', '.') }}</button>
        </form>
        @endif

        <p class="mt-4 text-center text-xs text-slate-500">
            Dengan melanjutkan kamu setuju dengan <a href="{{ route('info.syarat') }}" class="text-brand-600 hover:underline">syarat layanan</a>.
        </p>
        <a href="{{ route('books.index') }}" class="btn-outline mt-4 w-full !py-3">Tambah buku lain</a>
    @endif
</section>
@endsection
