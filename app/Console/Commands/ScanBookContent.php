<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Services\ContentScanner;
use Illuminate\Console\Command;

class ScanBookContent extends Command
{
    protected $signature = 'books:scan-content {--all : Pindai ulang juga yang sudah pernah dipindai}';

    protected $description = 'Pindai teks PDF buku untuk unsur pornografi';

    public function handle(): int
    {
        Book::query()->whereIn('status', ['draft', 'pending_review', 'active'])->each(function (Book $book): void {
            if (! $this->option('all') && ContentScanner::inspect($book)['scanned']) {
                return;
            }

            if (! ContentScanner::scanPdf($book)) {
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
