<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Konsep berubah dari marketplace → toko buku perorangan.
 * Ganti teks setting yang masih menyebut "marketplace" (hanya kalau isinya memang
 * menyebut marketplace — teks custom lain dari admin tidak disentuh).
 */
return new class extends Migration
{
    private array $copy = [
        'hero_subtagline' => 'Toko buku digital dengan koleksi ebook pilihan. Watermark personal di setiap halaman, langsung bisa dibaca setelah bayar.',
        'site_tagline_meta' => 'Toko buku digital: ebook PDF & EPUB pilihan. Baca online atau download, watermark personal, instan setelah bayar.',
    ];

    public function up(): void
    {
        foreach ($this->copy as $key => $value) {
            DB::table('settings')
                ->where('key', $key)
                ->where('value', 'like', '%arketplace%')
                ->update(['value' => $value, 'updated_at' => now()]);
            Cache::forget("setting:{$key}");
        }

        // marketplace_enabled tidak perlu di-insert: kosong = OFF (default).
    }

    public function down(): void
    {
        // Teks lama tidak dikembalikan (bisa diubah manual dari Site Settings).
    }
};
