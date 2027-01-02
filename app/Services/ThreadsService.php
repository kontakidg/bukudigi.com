<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Book;
use App\Models\Setting;
use App\Services\Carousel\UncertainPost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Post otomatis ke Threads (Threads API, graph.threads.net).
 *
 * Alur: buat media container → tunggu FINISHED → threads_publish.
 * Izin token: threads_basic + threads_content_publish. Token berumur 60 hari
 * dan diperpanjang otomatis oleh jadwal `threads:refresh-token`.
 */
class ThreadsService
{
    private const MAX_TEXT = 500;

    private const HOST = 'https://graph.threads.net';

    public function enabled(): bool
    {
        return (bool) Setting::get('threads_autopost_enabled') && ! empty($this->token());
    }

    /** Return ID post Threads, null kalau nonaktif/gagal. */
    public function postBook(Book $book): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        // Kartu 4:5 yang sama dengan Instagram
        $image = app(InstagramService::class)->bookImage($book);
        $text = $this->text(
            "📚 Buku baru: {$book->title}\n✍️ {$book->displayAuthor()}",
            $this->plain($book->description),
            'Baca 8 halaman gratis: '.route('books.show', $book->slug),
        );

        return $this->publish($image, $text, ['book' => $book->slug]);
    }

    public function postArticle(Article $article): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $text = $this->text(
            "✦ {$article->title}",
            $this->plain($article->excerpt ?: $article->content),
            'Baca selengkapnya: '.route('blog.show', $article->slug),
        );

        return $this->publish(app(InstagramService::class)->articleImage($article), $text, ['article' => $article->slug]);
    }

    /**
     * Carousel 2–20 gambar. Melempar error supaya pengirim carousel bisa mengulang.
     *
     * @param  list<string>  $imageUrls
     */
    public function postCarousel(array $imageUrls, string $caption): string
    {
        $children = [];
        foreach (array_slice($imageUrls, 0, 20) as $url) {
            $children[] = $child = $this->createContainer(['media_type' => 'IMAGE', 'image_url' => $url, 'is_carousel_item' => 'true']);
            $this->waitReady($child);
        }
        $container = $this->createContainer([
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'text' => Str::limit($caption, self::MAX_TEXT - 3, '…'),
        ]);
        $this->waitReady($container);

        return $this->publishContainer($container);
    }

    /** Perpanjang token 60 hari lagi. Return false kalau ditolak Threads. */
    public function refreshToken(): bool
    {
        if (! $token = $this->token()) {
            return true;
        }

        $response = Http::timeout(20)->get(self::HOST.'/refresh_access_token', [
            'grant_type' => 'th_refresh_token',
            'access_token' => $token,
        ]);
        if (! $new = $response->json('access_token')) {
            Log::warning('[Threads] Perpanjang token gagal', ['body' => $response->json()]);

            return false;
        }
        Setting::setSecret('threads_access_token', $new);

        return true;
    }

    private function publish(?string $imageUrl, string $text, array $context): ?string
    {
        try {
            $container = $this->createContainer($imageUrl
                ? ['media_type' => 'IMAGE', 'image_url' => $imageUrl, 'text' => $text]
                : ['media_type' => 'TEXT', 'text' => $text]);
            $this->waitReady($container);
            $id = $this->publishContainer($container);
        } catch (\Throwable $e) {
            Log::warning('[Threads] '.$e->getMessage(), $context);

            return null;
        }

        Log::info('[Threads] Terposting', $context + ['media_id' => $id]);

        return $id;
    }

    private function createContainer(array $data): string
    {
        $response = Http::timeout(30)->post(self::HOST.'/v1.0/me/threads', $this->auth() + $data);

        return (string) ($response->json('id')
            ?? throw new RuntimeException('Buat media Threads gagal: '.($response->json('error.message') ?? $response->status())));
    }

    private function waitReady(string $container): void
    {
        for ($try = 1; $try <= 10; $try++) {
            $status = Http::timeout(15)
                ->get(self::HOST."/v1.0/{$container}", $this->auth() + ['fields' => 'status,error_message'])
                ->json('status');
            if ($status === 'FINISHED') {
                return;
            }
            if ($status === 'ERROR' || $status === 'EXPIRED') {
                break;
            }
            Sleep::for(3)->seconds();
        }

        throw new RuntimeException('Threads belum selesai memproses media.');
    }

    private function publishContainer(string $container): string
    {
        try {
            $response = Http::timeout(30)->post(self::HOST.'/v1.0/me/threads_publish', $this->auth() + ['creation_id' => $container]);
        } catch (ConnectionException $e) {
            throw new UncertainPost('Threads tidak menjawab saat menayangkan. Cek @bukudigi sebelum mengirim ulang.', 0, $e);
        }
        if ($response->serverError()) {
            throw new UncertainPost('Threads error saat menayangkan. Cek @bukudigi sebelum mengirim ulang.');
        }

        return (string) ($response->json('id')
            ?? throw new RuntimeException('Publish Threads gagal: '.($response->json('error.message') ?? $response->status())));
    }

    /** Judul, cuplikan, lalu link. Batas 500 huruf: yang dipotong cuplikannya, bukan link. */
    private function text(string $head, string $excerpt, string $link): string
    {
        $room = self::MAX_TEXT - mb_strlen($head) - mb_strlen($link) - 8;
        $excerpt = $room > 60 ? Str::limit($excerpt, min($room, 250), '…') : '';

        return implode("\n\n", array_filter([$head, $excerpt, $link]));
    }

    private function plain(?string $html): string
    {
        $text = preg_replace('~<(br|/p|/div|/li|/h[1-6])[^>]*>~i', ' ', (string) $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private function auth(): array
    {
        return ['access_token' => $this->token()];
    }

    private function token(): ?string
    {
        return Setting::getSecret('threads_access_token');
    }
}
