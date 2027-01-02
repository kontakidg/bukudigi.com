<x-guest-layout title="Verifikasi Email">
    <h1 class="text-2xl font-bold text-slate-900">Masukkan kode verifikasi</h1>
    <p class="mt-1 text-sm text-slate-500">
        Kami mengirim kode 6 angka ke <strong class="text-slate-700">{{ $email }}</strong>. Kode berlaku {{ $minutes }} menit. Cek juga folder spam.
    </p>

    @if (session('status'))
        <div class="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('register.verify.confirm') }}" class="mt-6 space-y-4">
        @csrf
        <div>
            <label for="code" class="mb-1 block text-sm font-medium text-slate-700">Kode verifikasi</label>
            <input id="code" type="text" name="code" required autofocus
                   inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"
                   class="input @error('code') !border-red-500 @enderror"
                   style="text-align: center; font-size: 1.5rem; letter-spacing: .4em">
            @error('code')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Verifikasi dan Buat Akun</button>
    </form>

    <form method="POST" action="{{ route('register.verify.resend') }}" class="mt-3">
        @csrf
        <button type="submit" class="btn-ghost w-full !py-3">Kirim ulang kode</button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-500">
        Email salah? <a href="{{ route('register') }}" class="font-semibold text-brand-600 hover:underline">Daftar ulang</a>
    </p>
</x-guest-layout>
