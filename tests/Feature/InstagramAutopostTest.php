<?php

namespace Tests\Feature;

use App\Jobs\PostArticleToInstagramJob;
use App\Models\Article;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=Instagram
 */
class InstagramAutopostTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        Setting::setSecret('instagram_access_token', 'token-uji');
        Storage::fake('public');
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function article(string $status = 'published'): Article
    {
        $image = imagecreatetruecolor(600, 1200); // lebih tinggi dari 4:5
        ob_start();
        imagepng($image);
        Storage::disk('public')->put('c.png', ob_get_clean());

        return Article::create(['title' => 'Uji', 'content' => '<p>Isi</p>', 'cover_path' => 'c.png', 'status' => $status]);
    }

    public function test_tidak_ada_job_selama_toggle_mati(): void
    {
        Bus::fake();
        $this->article();

        Bus::assertNotDispatched(PostArticleToInstagramJob::class);
    }

    public function test_job_dikirim_saat_status_berubah_jadi_terbit(): void
    {
        Bus::fake();
        Setting::set('instagram_autopost_enabled', '1');
        $article = $this->article('draft');
        Bus::assertNotDispatched(PostArticleToInstagramJob::class);

        $article->update(['status' => 'published']);
        Bus::assertDispatchedTimes(PostArticleToInstagramJob::class, 1);
    }

    public function test_artikel_terbit_diposting_sekali(): void
    {
        Setting::set('instagram_autopost_enabled', '1');
        Http::fake([
            '*/me/assigned_instagram_accounts?*' => Http::response(['data' => [['id' => '222', 'username' => 'bukudigi']]]),
            '*/222/media_publish' => Http::response(['id' => 'media-1']),
            '*/222/media' => Http::response(['id' => 'wadah-1']),
            '*/wadah-1?*' => Http::sequence()
                ->push(['status_code' => 'IN_PROGRESS'])
                ->push(['status_code' => 'FINISHED']),
        ]);

        $article = $this->article(); // queue sync: job langsung jalan
        PostArticleToInstagramJob::dispatchSync($article->id);

        $this->assertSame('media-1', $article->fresh()->ig_media_id);
        Http::assertSentCount(5); // akun, wadah, 2x cek status, publish
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get('social/'.$article->slug.'.jpg'));
        $this->assertEqualsWithDelta(0.8, $w / $h, 0.01);
    }

    public function test_token_tanpa_akun_tidak_menandai_terposting(): void
    {
        Setting::set('instagram_autopost_enabled', '1');
        Http::fake(['*/me/assigned_instagram_accounts?*' => Http::response(['data' => []])]);

        $this->assertNull($this->article()->fresh()->ig_posted_at);
        Http::assertSentCount(1);
    }
}
