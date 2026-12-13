<x-mail::message>
# Selamat datang di bukudigi.com, {{ $user->name }}! 📚

Akun kamu sudah aktif. Sekarang kamu bisa:

- 🛒 Beli ebook PDF & EPUB pilihan
- 📖 Akses preview gratis 5 halaman sebelum beli
- 💾 Download permanen dengan watermark personal
@if(\App\Support\Marketplace::enabled())
- ✍️ (Opsional) Jadi penulis dan jual karyamu sendiri
@endif

<x-mail::button :url="url('/buku')">
Jelajahi Katalog Ebook
</x-mail::button>

@if(\App\Support\Marketplace::enabled())
Atau mulai jadi penulis:

<x-mail::button :url="url('/jual')" color="success">
Daftar Penulis
</x-mail::button>
@endif

Punya pertanyaan? Balas email ini, chat WhatsApp [{{ config('store.whatsapp_display') }}]({{ \App\Support\Store::whatsappUrl() }}), atau buka [Pusat Bantuan]({{ url('/info/bantuan') }}).

Terima kasih sudah bergabung 🎉
**Tim bukudigi.com**
</x-mail::message>
