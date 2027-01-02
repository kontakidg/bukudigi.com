<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Setting;
use App\Support\PrivateStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Skor kurasi otomatis (0-100). Hanya panduan untuk admin, tidak pernah
 * memblokir approve. Legalitas & isi konten tetap dicek manual.
 */
class BookCuration
{
    public const MANUAL_CHECKS = [
        'Pengunggah berhak menjual buku ini (karya sendiri atau punya izin)',
        'Isi dan sampul tidak melanggar hukum (plagiat, SARA, fitnah)',
        'Tidak ada gambar porno di sampul maupun di dalam buku',
        'File PDF bisa dibuka dan nyaman dibaca (cek awal, tengah, akhir)',
    ];

    public const DEFAULT_MIN_SCORE = 70;

    /** Batas skor "Layak", diatur di Site Settings. */
    public static function minScore(): int
    {
        return (int) Setting::get('curation_min_score', (string) self::DEFAULT_MIN_SCORE);
    }

    /**
     * Hasil per objek buku: tabel admin memanggil evaluate() beberapa kali per baris.
     *
     * @var \WeakMap<Book, array{string, array}>|null
     */
    private static ?\WeakMap $memo = null;

    /** @return array{score:int, label:string, color:string, issues:string[], warnings:string[], fixes:string[], belowMinimum:bool} */
    public static function evaluate(Book $book): array
    {
        static::$memo ??= new \WeakMap;

        // Dihitung ulang kalau atribut buku berubah
        $signature = md5(serialize($book->getAttributes()));
        if ((static::$memo[$book][0] ?? null) !== $signature) {
            static::$memo[$book] = [$signature, static::calculate($book)];
        }

        return static::$memo[$book][1];
    }

    /**
     * Disk private ada di R2, satu kali cek sekitar 0,25 detik. Hanya hasil "ada"
     * yang disimpan, jadi file yang baru diunggah langsung terbaca.
     */
    private static function pdfExists(string $path): bool
    {
        $key = 'curation:pdf:'.md5($path);
        if (Cache::get($key)) {
            return true;
        }

        $exists = PrivateStorage::exists($path);
        if ($exists) {
            Cache::put($key, true, now()->addDay());
        }

        return $exists;
    }

    private static function calculate(Book $book): array
    {
        $score = 0;
        $issues = [];
        $warnings = [];
        // Kalimat sopan untuk email ke penulis
        $fixes = [];

        $add = function (int $points, int $max, string $issue, string $fix) use (&$score, &$issues, &$fixes): void {
            $score += $points;
            if ($points < $max) {
                $issues[] = $issue.' (−'.($max - $points).')';
                $fixes[] = $fix;
            }
        };

        $hasPdf = filled($book->pdf_master_path) && static::pdfExists($book->pdf_master_path);
        $add($hasPdf ? 25 : 0, 25, 'File PDF tidak ditemukan',
            'Mohon unggah ulang file PDF buku, karena filenya belum dapat kami buka.');
        $add(filled($book->cover_path) ? 20 : 0, 20, 'Sampul belum ada',
            'Mohon lengkapi sampul buku.');

        $length = Str::length(trim(strip_tags((string) $book->description)));
        $add($length >= 300 ? 20 : ($length >= 100 ? 10 : 0), 20, 'Deskripsi terlalu pendek (ideal 300 karakter)',
            'Mohon perpanjang deskripsi (sekitar 300 karakter atau lebih): isi buku, manfaatnya, dan untuk siapa.');

        $draft = preg_match('/lorem ipsum|\bTODO\b|\bxxx+\b/i', $book->title.' '.$book->description) === 1;
        $add($draft ? 0 : 15, 15, 'Judul/deskripsi masih berisi teks draft',
            'Mohon rapikan judul dan deskripsi, sepertinya masih ada teks draft.');

        $add($book->category_id ? 10 : 0, 10, 'Kategori belum dipilih',
            'Mohon pilih kategori yang sesuai.');
        $add(filled($book->table_of_contents) ? 5 : 0, 5, 'Daftar isi belum diisi',
            'Mohon isi daftar isi agar pembeli tahu cakupan buku.');
        $add($book->page_count >= 20 ? 5 : 0, 5, 'Jumlah halaman kosong atau di bawah 20',
            'Mohon isi jumlah halaman yang benar (idealnya minimal 20 halaman).');

        $duplicate = Book::query()
            ->whereKeyNot($book->getKey())
            ->where('title', $book->title)
            ->whereIn('status', ['active', 'pending_review'])
            ->exists();
        if ($duplicate) {
            $warnings[] = 'Ada buku lain berjudul sama yang aktif / menunggu review';
        }

        if (preg_match('/kesehatan|keuangan|hukum/i', (string) $book->category?->name)) {
            $warnings[] = 'Kategori sensitif: pastikan tidak ada klaim menyesatkan dan ada disclaimer';
        }

        $content = ContentScanner::inspect($book);
        if ($content['crypto']) {
            $warnings[] = 'Buku kripto/trading: pastikan ada peringatan risiko dan tidak menjanjikan keuntungan';
        }
        if ($content['getRich']) {
            $warnings[] = 'Ada janji cepat kaya / pasti untung: cek klaimnya';
        }

        $words = implode(', ', array_map(fn (string $w, int $n): string => "{$w} ({$n}×)", array_keys($content['hits']), $content['hits']));
        if ($content['porn']) {
            $score = 0;
            array_unshift($issues, 'Terindikasi pornografi: '.$words);
            array_unshift($fixes, 'Mohon hapus bagian yang mengandung unsur pornografi, baik teks maupun gambar. Konten seperti itu tidak dapat kami terbitkan.');
        } elseif ($content['hits']) {
            $warnings[] = 'Ada kata vulgar, cek konteksnya: '.$words;
        }
        if (! $content['scanned']) {
            $warnings[] = 'Isi PDF belum dipindai';
        } elseif (! $content['readable']) {
            $warnings[] = 'PDF nyaris tanpa teks (hasil scan/gambar): isinya harus dicek manual';
        }

        $min = static::minScore();
        [$label, $color] = match (true) {
            $content['porn'] => ['Terindikasi pornografi', 'danger'],
            ! $hasPdf => ['Belum layak', 'danger'],
            $score >= $min => ['Layak', 'success'],
            $score >= $min - 20 => ['Hampir layak', 'warning'],
            default => ['Belum layak', 'danger'],
        };

        if ($content['crypto'] || $content['getRich']) {
            $fixes[] = 'Mohon hindari janji keuntungan atau cepat kaya, dan sertakan peringatan risiko.';
        }
        $belowMinimum = $content['porn'] || ! $hasPdf || $score < $min;

        return compact('score', 'label', 'color', 'issues', 'warnings', 'fixes', 'belowMinimum');
    }

    /** Ringkasan HTML untuk dialog Approve dan form edit. */
    public static function summaryHtml(Book $book): string
    {
        $result = static::evaluate($book);
        $list = fn (array $items): string => '<ul style="list-style:disc;padding-left:1.25rem;text-align:left">'
            .implode('', array_map(fn (string $item): string => '<li>'.e($item).'</li>', $items))
            .'</ul>';

        $html = '<p style="text-align:left"><strong>Skor kurasi: '.$result['score'].'/100 · '.e($result['label']).'</strong> (minimal '.static::minScore().')</p>';

        if ($result['issues']) {
            $html .= '<p style="text-align:left;margin-top:.75rem">Kekurangan:</p>'.$list($result['issues']);
        }
        if ($result['warnings']) {
            $html .= '<p style="text-align:left;margin-top:.75rem">Perhatian:</p>'.$list($result['warnings']);
        }

        return $html.'<p style="text-align:left;margin-top:.75rem">Cek sendiri sebelum approve:</p>'.$list(static::MANUAL_CHECKS);
    }
}
