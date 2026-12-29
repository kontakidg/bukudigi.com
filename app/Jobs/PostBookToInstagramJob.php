<?php

namespace App\Jobs;

use App\Models\Book;
use App\Services\InstagramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PostBookToInstagramJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(public int $bookId) {}

    public function handle(InstagramService $instagram): void
    {
        $book = Book::find($this->bookId);

        if (! $book || $book->status !== 'active' || $book->ig_posted_at !== null) {
            return;
        }

        if ($mediaId = $instagram->postBook($book)) {
            // Tanpa event model, supaya tidak memicu job lagi
            $book->forceFill(['ig_media_id' => $mediaId, 'ig_posted_at' => now()])->saveQuietly();
        }
    }
}
