<x-mail::message>
# Sedikit masukan untuk buku Anda

Halo **{{ $book->displayAuthor() }}**,

Terima kasih sudah mempercayakan buku **"{{ $book->title }}"** kepada bukudigi.com. Supaya buku ini tampil lebih baik, mohon bantuannya untuk melakukan perbaikan berikut:

@foreach ($points as $point)
- {{ $point }}
@endforeach

@if ($note !== '')
**Catatan dari admin:**<br>
{!! nl2br(e($note)) !!}
@endif

<x-mail::button :url="url(route('author.books.edit', $book->slug))">
Perbaiki Buku
</x-mail::button>

Kalau ada yang kurang jelas, silakan balas email ini. Kami senang membantu.

Salam hangat,<br>
**Tim bukudigi.com**
</x-mail::message>
