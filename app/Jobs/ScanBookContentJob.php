<?php

namespace App\Jobs;

use App\Models\Book;
use App\Services\ContentScanner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ScanBookContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public function __construct(public int $bookId) {}

    public function handle(): void
    {
        if ($book = Book::find($this->bookId)) {
            ContentScanner::scanPdf($book);
        }
    }
}
