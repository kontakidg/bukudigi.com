<?php

namespace Tests\Feature;

use App\Filament\Pages\CarouselGenerator as CarouselPage;
use App\Models\Carousel;
use App\Models\Setting;
use App\Models\User;
use App\Services\Carousel\CarouselGenerator;
use App\Services\Carousel\CarouselPlanner;
use App\Services\Carousel\CarouselPublisher;
use App\Services\Carousel\PastelBackground;
use App\Services\Carousel\SlideRenderer;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\TestCase;

class CarouselTest extends TestCase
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
        Storage::fake('public');
        Sleep::fake();
        $this->travelTo(now()->setTime(8, 0));
        config(['services.anthropic.api_key' => 'sk-test']);
    }

    private function plan(int $count, array $picked = [], bool $review = false): void
    {
        app(CarouselPlanner::class)->plan($count, 3, now()->toDateString(), '19:00', 5, $picked, ['instagram', 'facebook'], $review);
    }

    public function test_plan_spaces_dates_and_varies_background_and_pillar(): void
    {
        $this->plan(6);
        $rows = Carousel::orderBy('id')->get();

        $this->assertSame(3, (int) $rows[0]->scheduled_at->diffInDays($rows[1]->scheduled_at));
        $this->assertCount(6, $rows->pluck('style')->unique());
        $this->assertSame(['baca', 'tulis', 'prompt', 'baca', 'tulis', 'prompt'], $rows->pluck('pillar')->all());
    }

    public function test_every_background_style_and_title_card_render(): void
    {
        foreach (array_keys(PastelBackground::STYLES) as $style) {
            $img = app(PastelBackground::class)->render($style, 'mint', 7, 108, 135);
            $this->assertSame([108, 135], [imagesx($img), imagesy($img)], $style);
        }
        $card = app(SlideRenderer::class)->titleCard('Judul artikel tanpa cover', 3);
        $this->assertSame([1080, 1350], array_slice(getimagesizefromstring($card), 0, 2));
    }

    public function test_generator_writes_draws_and_admin_can_edit(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'tool_use', 'name' => 'simpan_carousel', 'input' => [
            'topik' => 'Membaca', 'judul_cover' => '3 Cara Betah Membaca', 'subjudul' => 'Mulai 15 menit',
            'slide' => array_fill(0, 3, ['judul' => 'Jadwalkan', 'isi' => 'Pilih jam yang sama tiap hari.', 'prompt' => '']),
            'penutup_judul' => 'Selamat mencoba', 'penutup_isi' => 'Mulai dari satu.', 'caption' => 'Mau coba yang mana?', 'tagar' => ['literasi'],
        ]]]])]);
        $this->plan(1, [['pillar' => 'baca', 'topic' => 'Betah membaca']], review: true);

        app(CarouselGenerator::class)->step();
        $c = Carousel::first();

        $this->assertSame('draft', $c->status, (string) $c->error);
        $this->assertCount(5, $c->images);
        $this->assertStringContainsString('#bukudigi #literasi', $c->caption);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Repeater::fake();
        $slides = $c->slides;
        $slides[0]['title'] = 'Judul baru';
        Livewire::test(CarouselPage::class)->assertSuccessful();
        Livewire::test(CarouselPage::class)->mountTableAction('lihat', $c)->assertSee('Mau coba yang mana?');
        Livewire::test(CarouselPage::class)->callTableAction('ubah', $c, ['slides' => $slides, 'caption' => $c->caption, 'scheduled_at' => $c->scheduled_at])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Judul baru', $c->fresh()->slides[0]['title']);
        Livewire::test(CarouselPage::class)->callTableAction('latar', $c->fresh());
        $this->assertNotSame($c->style, $c->fresh()->style);
    }

    public function test_due_carousel_is_sent_once_and_only_failed_platform_is_retried(): void
    {
        config(['services.facebook.page_id' => '10', 'services.facebook.app_secret' => 's']);
        Setting::setSecret('facebook_page_access_token', 'fb');
        Setting::setSecret('instagram_access_token', 'ig');
        Setting::set('instagram_autopost_enabled', '1', 'social');
        $this->plan(1);
        Carousel::first()->update(['status' => 'scheduled', 'images' => ['a.jpg', 'b.jpg'], 'caption' => 'Halo']);

        $facebookFails = true;
        $igPublished = 0;
        Http::fake(function ($request) use (&$facebookFails, &$igPublished) {
            $url = $request->url();
            if (str_contains($url, 'assigned_instagram_accounts')) {
                return Http::response(['data' => [['id' => '20', 'username' => 'bukudigi']]]);
            }
            if (str_ends_with($url, '/10/feed')) {
                return $facebookFails ? Http::response(['error' => ['message' => 'sibuk']], 400) : Http::response(['id' => '10_99']);
            }
            if (str_ends_with($url, '/media_publish')) {
                $igPublished++;
            }

            return Http::response(['id' => '555', 'status_code' => 'FINISHED']);
        });
        $publisher = app(CarouselPublisher::class);

        $this->travelTo(now()->setTime(19, 5));
        $this->assertSame(0, $publisher->publishDue());
        $c = Carousel::first();
        $this->assertSame('scheduled', $c->status);
        $this->assertSame(['instagram' => '555'], $c->results);

        $facebookFails = false;
        $this->travelTo(now()->addHour());
        $this->assertSame(1, $publisher->publishDue());
        $this->assertSame('posted', $c->fresh()->status);
        $this->assertSame(1, $igPublished);
    }
}
