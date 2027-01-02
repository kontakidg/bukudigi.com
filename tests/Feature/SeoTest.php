<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    private function book(array $extra = []): Book
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Sari Penulis', 'status' => 'verified']);
        $cat = Category::create(['name' => 'Uji Resep', 'slug' => 'uji-resep', 'is_active' => true]);

        return Book::create($extra + [
            'author_id' => $author->id, 'category_id' => $cat->id, 'title' => 'Kue Cokelat',
            'description' => "# Kue Cokelat\nBuku ini memandu kamu membuat kue cokelat yang lembut dan enak dari dapur rumah.",
            'price' => 15000, 'cover_path' => 'c.jpg', 'pdf_master_path' => '', 'status' => 'active', 'approved_at' => now(),
        ]);
    }

    /** @return array{title: string, desc: string, canonical: string, robots: string} */
    private function meta(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $json) {
            $this->assertIsArray(json_decode($json, true), "JSON-LD rusak di $url");
        }
        $pick = function (string $re) use ($html, $url): string {
            $this->assertSame(1, preg_match_all($re, $html, $m), "$re di $url");

            return html_entity_decode($m[1][0], ENT_QUOTES | ENT_HTML5);
        };
        $this->assertSame(1, preg_match_all('/<h1/', $html), "h1 di $url");
        $pick('/<meta name="keywords" content="([^"]+)"/');

        return [
            'title' => $pick('#<title>([^<]+)</title>#'),
            'desc' => $pick('/<meta name="description" content="([^"]+)"/'),
            'canonical' => $pick('/<link rel="canonical" href="([^"]+)"/'),
            'robots' => $pick('/<meta name="robots" content="([^"]+)"/'),
        ];
    }

    public function test_setiap_halaman_publik_punya_meta_sendiri(): void
    {
        $book = $this->book();
        $article = Article::create(['title' => 'Tips Membaca', 'content' => '<p>Isi artikel yang cukup.</p>', 'author_name' => 'Redaksi', 'status' => 'published', 'published_at' => now()->subDay()]);

        $titles = $descs = [];
        foreach ([route('home'), route('books.index'), route('books.show', $book), route('kategori.index'),
            route('kategori.show', $book->category), route('blog.index'), route('blog.show', $article), route('kontak'),
            route('info.tentang'), route('info.bantuan'), route('info.syarat'), route('info.privasi'), route('info.faq')] as $url) {
            $m = $this->meta($url);
            $this->assertLessThanOrEqual(65, mb_strlen($m['title']), $m['title']);
            $this->assertLessThanOrEqual(160, mb_strlen($m['desc']), $m['desc']);
            $this->assertSame($url, $m['canonical']);
            $this->assertStringStartsWith('index, follow', $m['robots']);
            $titles[] = $m['title'];
            $descs[] = $m['desc'];
        }
        $this->assertSame($titles, array_unique($titles));
        $this->assertSame($descs, array_unique($descs));
    }

    public function test_halaman_filter_dan_halaman_kosong(): void
    {
        $book = $this->book();
        Category::create(['name' => 'Kosong', 'slug' => 'uji-kosong', 'is_active' => true]);

        $this->assertSame(route('books.index').'?page=2', $this->meta(route('books.index', ['page' => 2]))['canonical']);
        $this->assertSame(route('books.index'), $this->meta(route('books.index', ['sort' => 'popular', 'page' => 2]))['canonical']);
        $this->assertSame('noindex, follow', $this->meta(route('kategori.show', 'uji-kosong'))['robots']);
        $this->assertSame('noindex, follow', $this->meta(route('cari', ['q' => 'kue']))['robots']);

        $this->get(route('sitemap'))->assertOk()
            ->assertSee(route('kategori.show', $book->category))->assertDontSee('uji-kosong');
    }

    public function test_membuka_buku_tidak_mengubah_lastmod(): void
    {
        $book = $this->book();
        $before = $book->fresh()->updated_at;
        $this->travel(2)->hours();
        $this->get(route('books.show', $book))->assertOk();
        $this->assertSame(1, $book->fresh()->views_count);
        $this->assertEquals($before, $book->fresh()->updated_at);
    }

    public function test_www_dan_http_dialihkan_hanya_di_produksi(): void
    {
        config(['app.url' => 'https://bukudigi.com']);
        $this->get('http://www.bukudigi.com/blog')->assertOk();

        $this->app['env'] = 'production';
        $this->get('http://bukudigi.com/buku?page=2')->assertStatus(301)->assertRedirect('https://bukudigi.com/buku?page=2');
        $this->get('https://www.bukudigi.com/blog')->assertStatus(301)->assertRedirect('https://bukudigi.com/blog');
        $this->get('https://bukudigi.com/blog')->assertOk();
        $this->assertNotSame(301, $this->post('http://bukudigi.com/pembayaran/mayar/callback')->getStatusCode());
    }
}
