<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Author;
use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=Pinterest
 */
class PinterestFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    public function test_umpan_artikel_berisi_pin_2_banding_3(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(800, 600);
        ob_start();
        imagepng($image);
        Storage::disk('public')->put('c.png', ob_get_clean());

        Article::create(['title' => 'Uji & Coba', 'content' => '<p>Satu</p><p>Dua</p>', 'cover_path' => 'c.png', 'status' => 'published']);
        Article::create(['title' => 'Rahasia', 'content' => '<p>Isi</p>', 'status' => 'draft']);

        $xml = simplexml_load_string($this->get('/feed/pinterest-artikel.xml')->assertOk()->getContent());

        $this->assertCount(1, $xml->channel->item);
        $item = $xml->channel->item[0];
        $this->assertSame('Uji & Coba', (string) $item->title);
        $this->assertSame('Satu Dua', (string) $item->description);

        $file = 'social/'.basename((string) $item->enclosure['url']);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($file));
        $this->assertSame([1000, 1500], [$w, $h]);
    }

    public function test_halaman_dan_umpan_buku_siap_pinterest(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(600, 900);
        ob_start();
        imagejpeg($image);
        Storage::disk('public')->put('c.jpg', ob_get_clean());
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);
        Book::create([
            'author_id' => $author->id, 'title' => 'Buku Uji', 'slug' => 'buku-uji', 'description' => 'x',
            'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => 25000, 'status' => 'active',
        ]);
        Article::create(['title' => 'Uji', 'slug' => 'uji', 'content' => '<p>Isi</p>', 'author_name' => 'Tim', 'status' => 'published']);

        $this->get('/buku/buku-uji')->assertOk()
            ->assertSee('pinterest.com/pin/create/button', false)
            ->assertSee('product:price:amount', false)
            ->assertSee('social/pin-buku-buku-uji-', false);
        $this->get('/blog/uji')->assertOk()->assertSee('pinterest.com/pin/create/button', false);
        $this->get('/feed/pinterest-buku.xml')->assertOk()->assertSee('<link>'.route('books.show', 'buku-uji').'</link>', false);
    }
}
