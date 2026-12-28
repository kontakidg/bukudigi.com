<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\ContentScanner;
use Illuminate\Console\Command;

class ScanBookContent extends Command
{
    protected $signature = 'books:scan-content
        {--all : Pindai ulang juga yang sudah pernah dipindai}
        {--ocr : Pakai OCR untuk PDF berupa gambar (lambat)}
        {--latest= : Hanya sekian buku terbaru}';

    protected $description = 'Pindai teks PDF buku untuk unsur pornografi';

    public function handle(): int
    {
        $query = Book::query()->whereIn('status', ['draft', 'pending_review', 'active'])->latest('created_at');
        if ($latest = (int) $this->option('latest')) {
            $query->limit($latest);
        }

        $ocr = (bool) $this->option('ocr');

        $query->get()->each(function (Book $book) use ($ocr): void {
            $known = ContentScanner::inspect($book);
            if (! $this->option('all') && $known['scanned'] && ($known['readable'] || ! $ocr)) {
                return;
            }

            if (! ContentScanner::scanPdf($book, $ocr)) {
                $this->warn("Gagal dibaca: #{$book->id} {$book->title}");

                return;
            }

            $result = ContentScanner::inspect($book->refresh());
            $note = $result['porn'] ? 'TERINDIKASI '.json_encode($result['hits']) : ($result['readable'] ? 'aman' : 'tidak ada teks');
            $this->line("#{$book->id} {$note} | {$book->title}");
        });

        return self::SUCCESS;
    }
}
