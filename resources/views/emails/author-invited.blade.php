<x-mail::message>
# Satu langkah lagi: setujui Syarat Penulis

Halo **{{ $author->display_name }}**,

Akunmu terdaftar sebagai penulis di bukudigi.com. Supaya bisa memakai dashboard dan mengirim buku, baca lalu tanda tangani Syarat dan Ketentuan Penulis dengan nama lengkapmu.

**Pembagian hasil penjualan**

<x-mail::table>
| Penjualan | Penulis | Affiliate | bukudigi.com |
|:--|:-:|:-:|:-:|
| Langsung di toko | **80%** | - | 20% |
| Lewat link affiliate | **70%** | 10% | 20% |
</x-mail::table>

Dihitung dari harga yang dibayar pembeli setelah diskon. Pajak dan biaya transfer Rp 3.250 dipotong saat pencairan.

**Tanggung jawab atas karya**

Kamu bertanggung jawab secara pribadi atas setiap karya yang kamu kirim: isi, sampul, gambar, dan hak ciptanya. Jika ada klaim dari pihak lain atas karyamu, kamu yang menanggungnya.

<x-mail::button :url="route('author.terms')">
Baca dan Tanda Tangani
</x-mail::button>

Masuk dengan akun yang memakai email ini. Jika kamu tidak merasa mendaftar sebagai penulis, abaikan email ini atau balas untuk memberi tahu kami.

Salam,<br>
{{ config('app.name') }}
</x-mail::message>
