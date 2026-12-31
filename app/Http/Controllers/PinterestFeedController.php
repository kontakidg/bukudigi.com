<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Book;
use App\Services\PinterestPinImage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Umpan RSS yang dibaca Pinterest (Pengaturan → Buat Pin dalam jumlah banyak →
 * Publikasi otomatis). Tidak butuh app atau token API.
 */
class PinterestFeedController extends Controller
{
    // Pinterest membaca paling banyak 200 item per umpan
    private const LIMIT = 200;

    public function books(PinterestPinImage $pin): Response
    {
        $items = Book::active()->with('author', 'penName', 'category')
            ->latest('approved_at')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Book $book) => [
                'title' => $book->title,
                'link' => route('books.show', $book->slug),
                'date' => $book->approved_at ?? $book->created_at,
                'category' => $book->category?->name,
                'description' => implode(' ', array_filter([
                    "Ebook {$book->title} oleh {$book->displayAuthor()}.",
                    $book->category ? "Kategori {$book->category->name}." : null,
                    "{$book->formattedPrice()}, baca 8 halaman pertama gratis.",
                    $this->plain($book->description),
                ])),
                'image' => $pin->book($book),
            ]);

        return $this->rss('Ebook Indonesia terbaru | bukudigi.com', route('books.index'), $items->all());
    }

    public function articles(PinterestPinImage $pin): Response
    {
        $items = Article::published()->latest('published_at')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Article $article) => [
                'title' => $article->title,
                'link' => route('blog.show', $article->slug),
                'date' => $article->published_at ?? $article->created_at,
                'category' => $article->category,
                'description' => $this->plain($article->meta_description ?: $article->excerpt ?: $article->content),
                'image' => $pin->article($article),
            ]);

        return $this->rss('Blog bukudigi.com', route('blog.index'), $items->all());
    }

    private function plain(?string $html): string
    {
        // Beri spasi antar tag supaya paragraf tidak menempel
        $text = strip_tags(str_replace('<', ' <', (string) $html));

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function rss(string $title, string $link, array $items): Response
    {
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $disk = Storage::disk('public');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0"><channel>'
            .'<title>'.$e($title).'</title><link>'.$e($link).'</link>'
            .'<description>'.$e($title).'</description><language>id</language>'."\n";

        foreach ($items as $item) {
            // Tanpa gambar Pinterest tidak bisa membuat Pin
            if (! $item['image']) {
                continue;
            }
            $file = 'social/'.basename($item['image']);
            $xml .= '<item>'
                .'<title>'.$e(Str::limit($item['title'], 97)).'</title>'
                .'<link>'.$e($item['link']).'</link>'
                .'<guid isPermaLink="true">'.$e($item['link']).'</guid>'
                .($item['date'] ? '<pubDate>'.$item['date']->toRssString().'</pubDate>' : '')
                .($item['category'] ? '<category>'.$e($item['category']).'</category>' : '')
                .'<description>'.$e(Str::limit($item['description'], 490)).'</description>'
                .'<enclosure url="'.$e($item['image']).'" length="'.($disk->exists($file) ? $disk->size($file) : 0).'" type="image/jpeg"/>'
                ."</item>\n";
        }

        return response($xml.'</channel></rss>', 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
