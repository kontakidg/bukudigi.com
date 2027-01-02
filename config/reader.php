<?php

return [

    // APK versi situs. Tombol unduh di /aplikasi muncul hanya kalau berkas ini ada. Tidak masuk git; diunggah terpisah.
    'apk' => storage_path('app/aplikasi/bukudigi.apk'),
    // Narator di web memakai beberapa inti prosesor sekaligus. Nyalakan hanya kalau server web mengirim
    // Cross-Origin-Embedder-Policy untuk /reader-app/ (docs/APLIKASI.md); tanpa itu pembuka PDF diblokir browser.
    'isolated' => (bool) env('READER_ISOLATED', false),
    /*
     * true  = pembeli bisa membuka bukunya di aplikasi tanpa batas waktu, selama tidak direfund
     *         (keputusan pemilik, 2027-01-02). Unduh dari halaman Perpustakaan tetap 30 hari / 10 kali.
     * false = aplikasi ikut batas 30 hari / 10 kali. Yang sudah tersimpan offline tetap bisa dibaca.
     */
    'lifetime_access' => (bool) env('READER_LIFETIME_ACCESS', true),
];
