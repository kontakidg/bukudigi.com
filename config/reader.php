<?php

return [
    /*
     * false = aturan toko yang berlaku sekarang: file hanya bisa diambil selama 30 hari /
     * 10 download. Yang sudah tersimpan offline di aplikasi tetap bisa dibaca.
     * true  = pembeli bisa membuka bukunya di aplikasi kapan saja (selama tidak direfund).
     */
    'lifetime_access' => (bool) env('READER_LIFETIME_ACCESS', false),
];
