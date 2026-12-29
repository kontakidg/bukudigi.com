<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Book;
use App\Services\Carousel\SlideRenderer;
use Illuminate\Support\Facades\Storage;

/**
 * Gambar Pin 2:3, dibuat sekali lalu dipakai ulang. Nama file ikut judul/cover,
 * jadi otomatis dibuat ulang kalau isinya berubah.
 */
class PinterestPinImage
{
    public function __construct(private InstagramCardGenerator $card) {}

    /** URL gambar, null kalau cover tidak ada atau gagal dibuat. */
    public function book(Book $book): ?string
    {
        $path = $this->path('buku', $book->slug, $book->title.'|'.$book->displayAuthor().'|'.$book->cover_path);

        return $this->cached($path, fn () => $this->card->generate(
            $this->card->coverData($book->cover_path), 'EBOOK', $book->title,
            'oleh '.$book->displayAuthor(), 'Baca 5 Halaman Gratis', $path, true
        ));
    }

    public function article(Article $article): ?string
    {
        $path = $this->path('artikel', $article->slug, $article->title.'|'.$article->cover_path);

        return $this->cached($path, function () use ($article, $path) {
            $made = $this->card->generate(
                $this->card->coverData($article->cover_path), 'ARTIKEL', $article->title,
                null, 'bukudigi.com/blog', $path, true
            );
            if (! $made) {
                Storage::disk('public')->put($path, app(SlideRenderer::class)->titleCard($article->title, $article->id));
            }
        });
    }

    private function path(string $type, string $slug, string $content): string
    {
        return "social/pin-{$type}-{$slug}-".substr(md5($content), 0, 8).'.jpg';
    }

    private function cached(string $path, callable $make): ?string
    {
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            // Halaman dan umpan tidak boleh ikut gagal gara-gara gambar
            rescue($make);
        }

        return $disk->exists($path) ? $disk->url($path) : null;
    }
}
