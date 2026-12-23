<?php

/*
|--------------------------------------------------------------------------
| Identitas toko bukudigi.com (toko buku perorangan)
|--------------------------------------------------------------------------
| Dipakai di homepage, halaman kontak, footer, dan JSON-LD (schema.org BookStore).
*/

return [
    'name' => 'bukudigi.com',
    'description' => 'Toko buku digital: ebook PDF & EPUB pilihan, baca online atau download.',

    'address' => [
        'street' => 'Jl. Jinggawaluya 17',
        'city' => 'Bandung',
        'postal_code' => '40553',
        'region' => 'Jawa Barat',
        'country' => 'Indonesia',
        'country_code' => 'ID',
    ],

    // Nomor WA dalam format internasional tanpa "+" (untuk link wa.me)
    'whatsapp' => '6285199203614',
    'whatsapp_display' => '+62 851-9920-3614',

    'email' => 'hello@bukudigi.com',

    // Penerima pemberitahuan internal (mis. buku baru menunggu review)
    'admin_email' => 'bukudigicom@gmail.com',
];
