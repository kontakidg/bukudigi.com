<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Setting;
use App\Support\PrivateStorage;
use Illuminate\Support\Str;

/**
 * Skor kurasi otomatis (0-100). Hanya panduan untuk admin, tidak pernah
 * memblokir approve. Legalitas & isi konten tetap dicek manual.
 */
class BookCuration
{
    public const MANUAL_CHECKS = [
        'Pengunggah berhak menjual buku ini (karya sendiri atau punya izin)',
        'Isi dan sampul tidak melanggar hukum (plagiat, SARA, pornografi, fitnah)',
        'File PDF bisa dibuka dan nyaman dibaca (cek awal, tengah, akhir)',
    ];

    public const DEFAULT_MIN_SCORE = 70;

    /** Batas skor "Layak", diatur di Site Settings. */
    public static function minScore(): int
    {
        return (int) Setting::get('curation_min_score', (string) self::DEFAULT_MIN_SCORE);
    }

    /** @return array{score:int, label:string, color:string, issues:string[], warnings:string[]} */
    public static function evaluate(Book $book): array
    {
        $score = 0;
        $issues = [];
        $warnings = [];

        $add = function (int $points, int $max, string $issue) use (&$score, &$issues): void {
            $score += $points;
            if ($points < $max) {
                $issues[] = $issue.' (−'.($max - $points).')';
            }
        };

        $hasPdf = filled($book->pdf_master_path) && PrivateStorage::exists($book->pdf_master_path);
        $add($hasPdf ? 25 : 0, 25, 'File PDF tidak ditemukan');
        $add(filled($book->cover_path) ? 20 : 0, 20, 'Sampul belum ada');

        $length = Str::length(trim(strip_tags((string) $book->description)));
        $add($length >= 300 ? 20 : ($length >= 100 ? 10 : 0), 20, 'Deskripsi terlalu pendek (ideal 300 karakter)');

        $draft = preg_match('/lorem ipsum|\bTODO\b|\bxxx+\b/i', $book->title.' '.$book->description) === 1;
        $add($draft ? 0 : 15, 15, 'Judul/deskripsi masih berisi teks draft');

        $add($book->category_id ? 10 : 0, 10, 'Kategori belum dipilih');
        $add(filled($book->table_of_contents) ? 5 : 0, 5, 'Daftar isi belum diisi');
        $add($book->page_count >= 20 ? 5 : 0, 5, 'Jumlah halaman kosong atau di bawah 20');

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

        $min = static::minScore();
        [$label, $color] = match (true) {
            ! $hasPdf => ['Belum layak', 'danger'],
            $score >= $min => ['Layak', 'success'],
            $score >= $min - 20 => ['Hampir layak', 'warning'],
            default => ['Belum layak', 'danger'],
        };

        return compact('score', 'label', 'color', 'issues', 'warnings');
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
