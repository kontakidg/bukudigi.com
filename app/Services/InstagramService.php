<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Book;
use App\Models\Setting;
use App\Services\Carousel\SlideRenderer;
use App\Services\Carousel\UncertainPost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Post otomatis ke Instagram lewat "Instagram API with Unified Login":
 * tidak perlu Facebook Page, token-nya terpisah dari token Page (Site Settings).
 *
 * Alur Graph API: buat "media container" → tunggu FINISHED → media_publish.
 * Izin token: instagram_basic + instagram_content_publish.
 * Nonaktif sampai toggle di Site Settings dinyalakan.
 */
class InstagramService
{
    private const MAX_CAPTION = 2200;

    protected string $graphUrl = 'https://graph.facebook.com/v19.0';

    public function enabled(): bool
    {
        return (bool) Setting::get('instagram_autopost_enabled')
            && ! empty($this->token());
    }

    /** Return ID media Instagram, null kalau nonaktif/gagal. */
    public function postBook(Book $book): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $disk = Storage::disk('public');
        $card = 'og-cards/'.$book->slug.'.jpg';
        if (! $disk->exists($card)) {
            $card = app(OgCardGenerator::class)->generate($book);
        }
        if (! $card) {
            Log::warning('[Instagram] Gambar buku tidak tersedia', ['book' => $book->slug]);

            return null;
        }

        $caption = app(FacebookPageService::class)->bookCaption(
            $book,
            "📚 Buku baru di bukudigi.com\nBaca 5 halaman pertama gratis, tanpa daftar.\n👉 Link ada di bio.",
            // Instagram membatasi jumlah hashtag per post
            '#ebook #bukudigital #bukudigi #bacaonline #ebookindonesia',
        );

        return $this->publish($disk->url($card), $caption, ['book' => $book->slug]);
    }

    public function postArticle(Article $article): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $imageUrl = $this->articleImage($article);
        if (! $imageUrl) {
            Log::warning('[Instagram] Artikel tanpa cover, dilewati', ['article' => $article->slug]);

            return null;
        }

        $excerpt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(
            strip_tags($article->excerpt ?: $article->content), ENT_QUOTES | ENT_HTML5, 'UTF-8'
        )));
        $excerpt = mb_strlen($excerpt) > 300 ? mb_substr($excerpt, 0, 297).'…' : $excerpt;

        $caption = implode("\n\n", array_filter([
            "✦ {$article->title}",
            $excerpt,
            'Baca selengkapnya di bukudigi.com/blog (link di bio).',
            '#blog #bukudigi #literasi #ebookindonesia',
        ]));

        return $this->publish($imageUrl, $caption, ['article' => $article->slug]);
    }

    /**
     * Carousel 2–10 gambar. Melempar error supaya pengirim carousel bisa mengulang.
     *
     * @param  list<string>  $imageUrls
     * @return string ID media
     */
    public function postCarousel(array $imageUrls, string $caption): string
    {
        $igId = $this->accountId() ?? throw new RuntimeException('Token tidak punya akses ke akun Instagram.');

        $children = [];
        foreach (array_slice($imageUrls, 0, 10) as $url) {
            $children[] = $child = $this->createContainer($igId, ['image_url' => $url, 'is_carousel_item' => 'true']);
            $this->waitReady($child);
        }
        $container = $this->createContainer($igId, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => mb_substr($caption, 0, self::MAX_CAPTION),
        ]);
        $this->waitReady($container);

        try {
            $published = Http::timeout(30)->post(
                "{$this->graphUrl}/{$igId}/media_publish",
                $this->auth() + ['creation_id' => $container]
            );
        } catch (ConnectionException $e) {
            throw new UncertainPost('Instagram tidak menjawab saat menayangkan. Cek @bukudigi sebelum mengirim ulang.', 0, $e);
        }
        if ($published->serverError()) {
            throw new UncertainPost('Instagram error saat menayangkan. Cek @bukudigi sebelum mengirim ulang.');
        }

        return (string) ($published->json('id')
            ?? throw new RuntimeException('Publish gagal: '.($published->json('error.message') ?? $published->status())));
    }

    private function createContainer(string $igId, array $data): string
    {
        $response = Http::timeout(30)->post("{$this->graphUrl}/{$igId}/media", $this->auth() + $data);

        return (string) ($response->json('id')
            ?? throw new RuntimeException('Buat media gagal: '.($response->json('error.message') ?? $response->status())));
    }

    private function waitReady(string $container): void
    {
        for ($try = 1; $try <= 10; $try++) {
            $status = Http::timeout(15)
                ->get("{$this->graphUrl}/{$container}", $this->auth() + ['fields' => 'status_code'])
                ->json('status_code');
            if ($status === 'FINISHED') {
                return;
            }
            if ($status === 'ERROR' || $status === 'EXPIRED') {
                break;
            }
            Sleep::for(3)->seconds();
        }

        throw new RuntimeException('Instagram belum selesai memproses gambar.');
    }

    /**
     * Instagram hanya menerima JPEG dengan rasio 4:5 sampai 1.91:1, jadi cover
     * artikel disalin jadi JPEG; yang di luar rasio diberi bingkai putih.
     */
    public function articleImage(Article $article): ?string
    {
        $disk = Storage::disk('public');
        $path = $article->cover_path;
        if (! $path) {
            $out = 'social/'.$article->slug.'.jpg';
            $disk->put($out, app(SlideRenderer::class)->titleCard($article->title, $article->id));

            return $disk->url($out);
        }

        $data = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? @file_get_contents($path)
            : ($disk->exists($path) ? $disk->get($path) : null);
        $source = $data ? @imagecreatefromstring($data) : false;
        if (! $source) {
            return null;
        }

        $w = imagesx($source);
        $h = imagesy($source);
        $canvasW = (int) max($w, ceil($h * 0.8));
        $canvasH = (int) max($h, ceil($w / 1.91));

        $canvas = imagecreatetruecolor($canvasW, $canvasH);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, intdiv($canvasW - $w, 2), intdiv($canvasH - $h, 2), 0, 0, $w, $h);
        if ($canvasW > 1440) {
            $canvas = imagescale($canvas, 1440);
        }

        ob_start();
        imagejpeg($canvas, null, 90);
        $out = 'social/'.$article->slug.'.jpg';
        $disk->put($out, ob_get_clean());

        return $disk->url($out);
    }

    private function publish(string $imageUrl, string $caption, array $context): ?string
    {
        $igId = $this->accountId();
        if (! $igId) {
            Log::warning('[Instagram] Token tidak punya akses ke akun Instagram', $context);

            return null;
        }

        $container = Http::timeout(30)->post("{$this->graphUrl}/{$igId}/media", $this->auth() + [
            'image_url' => $imageUrl,
            'caption' => mb_substr($caption, 0, self::MAX_CAPTION),
        ]);
        $creationId = $container->json('id');
        if (! $container->successful() || ! $creationId) {
            return $this->fail('Buat media gagal', $container->json(), $context);
        }

        // Meta perlu waktu mengunduh gambar sebelum bisa ditayangkan
        for ($try = 1; $try <= 10; $try++) {
            $status = Http::timeout(15)
                ->get("{$this->graphUrl}/{$creationId}", $this->auth() + ['fields' => 'status_code'])
                ->json('status_code');
            if ($status === 'FINISHED') {
                break;
            }
            if ($status === 'ERROR' || $status === 'EXPIRED' || $try === 10) {
                return $this->fail('Media tidak siap', ['status_code' => $status], $context);
            }
            Sleep::for(3)->seconds();
        }

        $published = Http::timeout(30)->post(
            "{$this->graphUrl}/{$igId}/media_publish",
            $this->auth() + ['creation_id' => $creationId]
        );
        $mediaId = $published->json('id');
        if (! $published->successful() || ! $mediaId) {
            return $this->fail('Publish gagal', $published->json(), $context);
        }

        Log::info('[Instagram] Terposting', $context + ['media_id' => $mediaId]);

        return $mediaId;
    }

    private function accountId(): ?string
    {
        // Kunci cache ikut token, supaya ganti token langsung dipakai
        $key = 'instagram:account_id:'.md5((string) $this->token());
        if ($id = Cache::get($key)) {
            return $id;
        }

        $accounts = collect(Http::timeout(15)
            ->get("{$this->graphUrl}/me/assigned_instagram_accounts", $this->auth() + ['fields' => 'id,username'])
            ->json('data'));
        // Jangan menebak kalau token memegang beberapa akun
        $account = $accounts->firstWhere('username', 'bukudigi') ?? ($accounts->count() === 1 ? $accounts->first() : null);
        if ($id = $account['id'] ?? null) {
            Cache::put($key, $id, now()->addHour());
        }

        return $id;
    }

    private function auth(): array
    {
        return ['access_token' => $this->token()];
    }

    private function token(): ?string
    {
        return Setting::getSecret('instagram_access_token');
    }

    private function fail(string $message, mixed $body, array $context): null
    {
        Log::warning("[Instagram] {$message}", $context + ['body' => $body]);

        return null;
    }
}
