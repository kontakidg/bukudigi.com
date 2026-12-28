<?php

namespace App\Services;

use App\Models\Book;
use App\Support\PrivateStorage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Pencarian kata kunci untuk kurasi. Hanya membaca teks, gambar di sampul
 * dan di dalam PDF tidak bisa dinilai di sini.
 */
class ContentScanner
{
    /**
     * Kata yang eksplisit saja, supaya buku kesehatan/biologi tidak ikut
     * terjaring ("seks", "payudara", "penis" sengaja tidak dimasukkan).
     */
    private const PORN = 'porno|pornografi|bokep|ngentot|entot|ngewe|kontol|memek|colmek|hentai|blowjob|handjob|creampie|cumshot|cerita dewasa|cerita mesum|cerita seks|telanjang bulat';

    private const CRYPTO = 'kripto|crypto|cryptocurrency|bitcoin|ethereum|altcoin|memecoin|meme coin|coin|token|nft|forex|binary option|trading';

    private const GET_RICH = 'cepat kaya|kaya mendadak|kaya instan|kaya raya|jadi jutawan|jadi miliarder|jadi milyarder|memburu kekayaan|pasti untung|pasti cuan|dijamin untung|dijamin cuan|auto cuan|tanpa modal|uang instan|jutaan per hari|juta per hari';

    /** Jumlah kemunculan kata porno yang dianggap terindikasi. */
    public const PORN_LIMIT = 3;

    /** @return array<string,int> kata => jumlah */
    private static function match(string $pattern, string $text): array
    {
        preg_match_all('/(?<![\pL\pN])(?:'.$pattern.')(?![\pL\pN])/iu', $text, $found);

        return array_count_values(array_map('mb_strtolower', $found[0]));
    }

    private static function metadata(Book $book): string
    {
        return $book->title."\n".$book->description."\n".$book->table_of_contents;
    }

    /**
     * @return array{porn:bool, hits:array<string,int>, crypto:bool, getRich:bool, scanned:bool, readable:bool}
     */
    public static function inspect(Book $book): array
    {
        $text = static::metadata($book);
        $meta = static::match(self::PORN, $text);

        $scan = $book->ai_moderation_result['pdf_scan'] ?? null;
        // Hasil lama tidak berlaku kalau file PDF sudah diganti
        if ($scan && $scan['file'] !== static::fileKey($book)) {
            $scan = null;
        }

        $hits = $meta;
        foreach ($scan['hits'] ?? [] as $word => $count) {
            $hits[$word] = ($hits[$word] ?? 0) + $count;
        }

        return [
            // Di judul/deskripsi/daftar isi: sekali saja sudah cukup
            'porn' => $meta !== [] || array_sum($hits) >= self::PORN_LIMIT,
            'hits' => $hits,
            'crypto' => static::match(self::CRYPTO, $text) !== [],
            'getRich' => static::match(self::GET_RICH, $text) !== [],
            'scanned' => $scan !== null,
            'readable' => (bool) ($scan['readable'] ?? false),
        ];
    }

    private static function fileKey(Book $book): string
    {
        return md5($book->pdf_master_path.'|'.$book->file_size_bytes);
    }

    /** PDF hasil scan (gambar) nyaris tidak punya teks. */
    private static function hasText(string $text): bool
    {
        return mb_strlen(trim($text)) >= 500;
    }

    /** Ubah tiap halaman jadi gambar lalu baca dengan Tesseract. */
    private static function ocr(string $pdf): string
    {
        $dir = sys_get_temp_dir().'/bukudigi-ocr-'.uniqid();
        mkdir($dir);

        try {
            Process::timeout(900)->run(['pdftoppm', '-r', '150', '-gray', '-png', $pdf, $dir.'/p'])->throw();

            $text = '';
            foreach (glob($dir.'/p*.png') as $page) {
                $text .= Process::timeout(180)->run(['tesseract', $page, 'stdout', '-l', 'ind+eng'])->throw()->output()."\n";
            }

            return $text;
        } finally {
            array_map('unlink', glob($dir.'/*'));
            rmdir($dir);
        }
    }

    /** Baca teks PDF lalu simpan hasilnya di books.ai_moderation_result. */
    public static function scanPdf(Book $book, bool $ocr = false): bool
    {
        if (blank($book->pdf_master_path)) {
            return false;
        }

        $file = null;
        try {
            $file = PrivateStorage::localPath($book->pdf_master_path);
            $result = Process::timeout(120)->run(['pdftotext', '-q', '-enc', 'UTF-8', $file['path'], '-']);
            if (! $result->successful()) {
                Log::warning('[ContentScanner] pdftotext gagal', ['book' => $book->id, 'error' => $result->errorOutput()]);

                return false;
            }
            $text = mb_scrub($result->output(), 'UTF-8');

            // Halaman berupa gambar: baca tulisannya dengan OCR
            $usedOcr = $ocr && ! static::hasText($text);
            if ($usedOcr) {
                $text = mb_scrub(static::ocr($file['path']), 'UTF-8');
            }
        } catch (\Throwable $e) {
            Log::warning('[ContentScanner] '.$e->getMessage(), ['book' => $book->id]);

            return false;
        } finally {
            if ($file) {
                PrivateStorage::cleanup($file);
            }
        }

        $book->forceFill(['ai_moderation_result' => array_merge($book->ai_moderation_result ?? [], [
            'pdf_scan' => [
                'file' => static::fileKey($book),
                'readable' => static::hasText($text),
                'ocr' => $usedOcr,
                'hits' => static::match(self::PORN, $text),
                'at' => now()->toIso8601String(),
            ],
        ])])->saveQuietly();

        return true;
    }
}
