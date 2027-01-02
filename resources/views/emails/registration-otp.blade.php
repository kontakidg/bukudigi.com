<x-mail::message>
# Kode verifikasi pendaftaran

Halo {{ $name }},

Masukkan kode ini di halaman pendaftaran bukudigi.com:

<x-mail::panel>
<div style="text-align: center; font-size: 30px; font-weight: bold; letter-spacing: 8px">{{ $code }}</div>
</x-mail::panel>

Kode berlaku {{ $minutes }} menit. Jangan berikan kode ini kepada siapa pun.

Jika kamu tidak mendaftar di bukudigi.com, abaikan email ini. Akun tidak akan dibuat tanpa kode tersebut.

Salam,<br>
{{ config('app.name') }}
</x-mail::message>
