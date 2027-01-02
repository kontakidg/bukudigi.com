<?php

namespace Tests\Feature;

use App\Jobs\PostArticleToThreadsJob;
use App\Models\Article;
use App\Models\Setting;
use App\Services\ThreadsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ThreadsAutopostTest extends TestCase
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

        Setting::setSecret('threads_access_token', 'token-uji');
        Storage::fake('public');
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function article(): Article
    {
        return Article::create([
            'title' => 'Judul artikel', 'content' => '<p>'.str_repeat('Isi panjang sekali. ', 60).'</p>',
            'status' => 'published', 'published_at' => now(),
        ]);
    }

    public function test_job_hanya_dikirim_saat_toggle_menyala(): void
    {
        Bus::fake();
        $this->article();
        Bus::assertNotDispatched(PostArticleToThreadsJob::class);

        Setting::set('threads_autopost_enabled', '1', 'social');
        $this->article();
        Bus::assertDispatchedTimes(PostArticleToThreadsJob::class, 1);
    }

    public function test_artikel_diposting_sekali_dengan_link_dan_di_bawah_500_huruf(): void
    {
        Bus::fake();
        Setting::set('threads_autopost_enabled', '1', 'social');
        Http::fake(['graph.threads.net/*' => Http::response(['id' => 't-1', 'status' => 'FINISHED'])]);
        $article = $this->article();

        (new PostArticleToThreadsJob($article->id))->handle(app(ThreadsService::class));
        (new PostArticleToThreadsJob($article->id))->handle(app(ThreadsService::class));

        $this->assertSame('t-1', $article->fresh()->threads_media_id);
        Http::assertSentCount(3); // wadah, cek status, publish
        Http::assertSent(fn ($r) => isset($r['text'])
            && mb_strlen($r['text']) <= 500
            && str_ends_with($r['text'], route('blog.show', $article->slug)));
    }

    public function test_token_diperpanjang(): void
    {
        Http::fake(['graph.threads.net/refresh_access_token*' => Http::response(['access_token' => 'token-baru'])]);

        $this->artisan('threads:refresh-token')->assertSuccessful();

        $this->assertSame('token-baru', Setting::getSecret('threads_access_token'));
    }
}
