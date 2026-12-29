<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Book;
use App\Models\Setting;
use App\Services\Carousel\UncertainPost;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Post otomatis ke Facebook Page saat buku di-approve.
 * Pakai Graph API v19 — endpoint /feed dengan link preview (FB scrape OG tag).
 *
 * Setup:
 *   1. Buat Facebook App di developers.facebook.com
 *   2. Minta permission pages_manage_posts + pages_read_engagement
 *   3. Generate long-lived Page Access Token (tidak expired)
 *   4. Isi .env: FACEBOOK_PAGE_ID + FACEBOOK_PAGE_ACCESS_TOKEN
 */
class FacebookPageService
{
    protected string $graphUrl = 'https://graph.facebook.com/v19.0';

    /** Token dari Site Settings diutamakan; fallback ke .env. */
    private function token(): ?string
    {
        return Setting::getSecret('facebook_page_access_token') ?: config('services.facebook.page_access_token');
    }

    public function isActive(): bool
    {
        return ! empty(config('services.facebook.page_id'))
            && ! empty($this->token())
            && ! empty(config('services.facebook.app_secret'));
    }

    /**
     * Generate appsecret_proof — wajib untuk server-side API calls.
     * HMAC-SHA256 dari access token pakai app_secret sebagai key.
     */
    protected function appsecretProof(): string
    {
        return hash_hmac(
            'sha256',
            $this->token(),
            config('services.facebook.app_secret')
        );
    }

    /**
     * Post buku baru ke Facebook Page.
     * Return post ID kalau sukses, null kalau gagal/nonaktif.
     */
    public function postBook(Book $book): ?string
    {
        if (! $this->isActive()) {
            return null;
        }

        $bookUrl = route('books.show', $book->slug);
        $message = $this->bookCaption($book);

        // Post dengan foto cover (kalau ada) pakai endpoint /photos
        // Kalau tidak ada cover, pakai /feed dengan link
        $token  = $this->token();
        $proof  = $this->appsecretProof();
        $pageId = config('services.facebook.page_id');

        // Pakai /feed + link — Facebook auto-scrape cover dari OG tag halaman buku.
        // Lebih sedikit permission dibanding /photos, cukup pages_manage_posts.
        $response = Http::timeout(15)->post(
            "{$this->graphUrl}/{$pageId}/feed",
            [
                'message'         => $message,
                'link'            => $bookUrl,
                'access_token'    => $token,
                'appsecret_proof' => $proof,
            ]
        );

        if ($response->successful()) {
            $postId = $response->json('post_id') ?? $response->json('id');
            Log::info('[Facebook] Buku dipost', [
                'book'    => $book->slug,
                'post_id' => $postId,
            ]);
            return $postId;
        }

        Log::warning('[Facebook] Post gagal', [
            'book'   => $book->slug,
            'status' => $response->status(),
            'body'   => $response->json(),
        ]);

        return null;
    }

    /**
     * Satu postingan Page berisi banyak foto: unggah tanpa diterbitkan, lalu gabungkan.
     *
     * @param  list<string>  $imageUrls
     * @return string ID postingan
     */
    public function postAlbum(array $imageUrls, string $caption): string
    {
        $pageId = config('services.facebook.page_id');
        $auth = ['access_token' => $this->token(), 'appsecret_proof' => $this->appsecretProof()];

        $data = ['message' => $caption];
        foreach ($imageUrls as $i => $url) {
            $photo = Http::timeout(30)->post("{$this->graphUrl}/{$pageId}/photos", $auth + ['url' => $url, 'published' => 'false']);
            $id = $photo->json('id')
                ?? throw new RuntimeException('Unggah foto ke Facebook gagal: '.($photo->json('error.message') ?? $photo->status()));
            $data["attached_media[$i]"] = json_encode(['media_fbid' => (string) $id]);
        }

        try {
            $response = Http::timeout(30)->post("{$this->graphUrl}/{$pageId}/feed", $auth + $data);
        } catch (ConnectionException $e) {
            throw new UncertainPost('Facebook tidak menjawab saat menayangkan. Cek Page sebelum mengirim ulang.', 0, $e);
        }
        if ($response->serverError()) {
            throw new UncertainPost('Facebook error saat menayangkan. Cek Page sebelum mengirim ulang.');
        }

        return (string) ($response->json('id')
            ?? throw new RuntimeException('Posting album gagal: '.($response->json('error.message') ?? $response->status())));
    }

    /**
     * Susunan caption: hook dari deskripsi → judul & penulis → tentang penulis
     * → ajakan "buku baru di bukudigi.com" di paling bawah.
     */
    public function bookCaption(Book $book, ?string $cta = null, ?string $tags = null): string
    {
        $book->loadMissing('author', 'penName', 'category');

        $paragraphs = $this->paragraphs($book->description);
        $hook = $this->excerpt($paragraphs[0] ?? '', 220);
        // Hook pendek (mis. cuma satu pertanyaan) → sambung dengan paragraf kedua
        $more = mb_strlen($hook) < 160 ? $this->excerpt($paragraphs[1] ?? '', 260) : '';

        $bio = implode(' ', $this->paragraphs($book->penName?->bio ?? $book->author?->bio));
        $bio = $this->excerpt($bio, 260);

        $blocks = [
            $hook,
            $more,
            "📖 {$book->title}\n✍️ {$book->displayAuthor()}"
                . ($book->category ? " · {$book->category->name}" : ''),
            $bio ? "Tentang penulis:\n{$bio}" : '',
            $cta ?? "📚 Buku baru di bukudigi.com\n"
                . "Baca 5 halaman pertama gratis, tanpa daftar.\n"
                . '👉 ' . route('books.show', $book->slug),
            $tags ?? '#ebook #bukudigital #bukudigi'
                . ($book->category ? ' #' . $this->toHashtag($book->category->name) : '')
                . ' #bacaonline #ebookindonesia',
        ];

        return implode("\n\n", array_filter($blocks));
    }

    /** Teks polos per paragraf (HTML dibuang, baris kosong dilewati). */
    private function paragraphs(?string $text): array
    {
        $text = preg_replace('~<(br|/p|/div|/li|/h[1-6])[^>]*>~i', "\n", (string) $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter(array_map(
            fn ($line) => trim(preg_replace('/\s+/u', ' ', $line)),
            preg_split('/\R/u', $text)
        )));
    }

    /** Potong di akhir kalimat kalau bisa, kalau tidak di akhir kata. */
    private function excerpt(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max);
        if (preg_match('/^.{60,}[.!?]/u', $cut, $m)) {
            return $m[0];
        }

        return rtrim(preg_replace('/\s+\S*$/u', '', $cut), ' ,;:') . '…';
    }

    /**
     * Post artikel blog ke Facebook Page.
     * Return post ID kalau sukses, null kalau gagal/nonaktif.
     */
    public function postArticle(Article $article): ?string
    {
        if (! $this->isActive()) {
            return null;
        }

        $url = route('blog.show', $article->slug);

        $excerpt = strip_tags($article->excerpt ?: $article->content);
        $excerpt = trim(preg_replace('/\s+/', ' ', $excerpt));
        $excerpt = mb_strlen($excerpt) > 220 ? mb_substr($excerpt, 0, 217) . '…' : $excerpt;

        $message = "✦ {$article->title}\n\n"
            . ($excerpt ? "{$excerpt}\n\n" : '')
            . "Baca selengkapnya 👇\n{$url}\n\n"
            . "#blog #bukudigi"
            . ($article->category ? " #" . $this->toHashtag($article->category) : '')
            . " #literasi #ebookindonesia";

        $token  = $this->token();
        $proof  = $this->appsecretProof();
        $pageId = config('services.facebook.page_id');

        $response = Http::timeout(15)->post(
            "{$this->graphUrl}/{$pageId}/feed",
            [
                'message'         => $message,
                'link'            => $url,
                'access_token'    => $token,
                'appsecret_proof' => $proof,
            ]
        );

        if ($response->successful()) {
            $postId = $response->json('post_id') ?? $response->json('id');
            Log::info('[Facebook] Artikel dipost', [
                'article' => $article->slug,
                'post_id' => $postId,
            ]);
            return $postId;
        }

        Log::warning('[Facebook] Post artikel gagal', [
            'article' => $article->slug,
            'status'  => $response->status(),
            'body'    => $response->json(),
        ]);

        return null;
    }

    private function toHashtag(?string $str): string
    {
        if (! $str) return 'buku';
        return preg_replace('/[^a-zA-Z0-9]/', '', str_replace(' ', '', ucwords(strtolower($str))));
    }
}
