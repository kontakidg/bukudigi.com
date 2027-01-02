<?php

return [

    // APK versi situs. Tombol unduh di /aplikasi muncul hanya kalau berkas ini ada. Tidak masuk git; diunggah terpisah.
    'apk' => storage_path('app/aplikasi/bukudigi.apk'),
    /*
     * false = aturan toko yang berlaku sekarang: file hanya bisa diambil selama 30 hari /
     * 10 download. Yang sudah tersimpan offline di aplikasi tetap bisa dibaca.
     * true  = pembeli bisa membuka bukunya di aplikasi kapan saja (selama tidak direfund).
     */
    'lifetime_access' => (bool) env('READER_LIFETIME_ACCESS', false),
];
