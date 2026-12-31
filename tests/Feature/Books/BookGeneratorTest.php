<?php

namespace Tests\Feature\Books;

use App\Filament\Pages\BookGenerator;
use App\Filament\Pages\BookProjectView;
use App\Filament\Pages\SiteSettings;
use App\Jobs\GenerateOgCardJob;
use App\Jobs\GeneratePreviewJob;
use App\Jobs\PostBookToFacebookJob;
use App\Jobs\PostBookToInstagramJob;
use App\Jobs\ScanBookContentJob;
use App\Jobs\RunBookStepJob;
use App\Jobs\SuggestBookTopicsJob;
use App\Models\Author;
use App\Models\Book;
use App\Models\BookCoverStyle;
use App\Models\BookIdea;
use App\Models\BookProject;
use App\Models\Setting;
use App\Models\User;
use App\Services\BookArtService;
use App\Services\BookCoverDesigner;
use App\Services\BookGeneratorService;
use App\Services\BookHistoryService;
use App\Services\BookWriterService;
use App\Services\KieImageService;
use App\Support\ApiKeys;
use App\Support\BookCatalog;
use App\Support\BookMarkup;
use App\Support\PrivateStorage;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Pipeline, PDF, dan EPUB asli; hanya Anthropic dan KIE yang tiruan.
 * Jalankan hanya ke database uji: DB_DATABASE=bukudigi_test php artisan test --filter=BookGenerator
 */
class BookGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private const SOURCE = 'https://stats.example.org/time-use';

    private Author $seller;

    private string $folder;

    /** Answers by the first field of the requested schema; a test may replace them. */
    private array $answers = [];

    private array $requests = [];

    private int $written = 0;

    /** Chapter texts to hand out before new ones are made up. */
    private array $nextChapters = [];

    /** Pattern numbers of the pictures KIE hands out; empty means always the same one. */
    private array $nextPictures = [];

    private int $painted = 0;

    /** What KIE was asked to paint. */
    private array $prompts = [];

    private bool $kieDown = false;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    private function author(string $name): Author
    {
        return Author::create(['user_id' => User::factory()->create()->id, 'display_name' => $name, 'status' => 'verified']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->folder = storage_path('framework/testing/books-'.bin2hex(random_bytes(4)));
        config([
            'filesystems.book_projects' => $this->folder,
            'services.anthropic.api_key' => 'test-key-0001', 'services.kie.api_key' => 'test-key-0002',
        ]);
        Storage::fake('public');
        Bus::fake([GeneratePreviewJob::class, GenerateOgCardJob::class, PostBookToFacebookJob::class, PostBookToInstagramJob::class, ScanBookContentJob::class]);
        $this->seller = $this->author('Mara Ellison');
        $this->fakeAnthropic();
        $this->mock(KieImageService::class, function ($m) {
            $m->shouldReceive('isActive')->andReturn(true);
            $m->shouldReceive('generate')->andReturnUsing(function (string $prompt) {
                $this->prompts[] = $prompt;
                if ($this->kieDown) {
                    return null;
                }
                $this->painted++;

                return ['bytes' => $this->picture(array_shift($this->nextPictures) ?? 1), 'url' => 'https://kie.example/x.png'];
            });
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_non_fiction_goes_from_idea_to_live_book(): void
    {
        $audits = 0;
        $this->answers['issues'] = function () use (&$audits) {
            return ['issues' => $audits++ ? [] : [[
                'chapter' => 2, 'type' => 'terms', 'severity' => 'critical', 'problem' => 'Wrong term',
                'quote' => 'marker2 zebra', 'replacement' => 'marker2 anchor',
            ]]];
        };

        $p = $this->run_(['content_type' => 'self_help', 'publish_mode' => 'publish']);

        $this->assertSame('done', $p->status, (string) $p->error.json_encode($p->checks));
        $levels = collect($p->checks)->pluck('level', 'key');
        foreach (['toc', 'margins', 'consistency', 'originality', 'repetition', 'leftovers', 'length', 'sources', 'pictures', 'pdf', 'epub'] as $key) {
            $this->assertSame('pass', $levels[$key], $key.': '.json_encode(collect($p->checks)->firstWhere('key', $key)));
        }
        $this->assertSame(2, $p->audit['rounds']);
        $this->assertStringContainsString('marker2 anchor', $p->chapters[1]->content);
        $this->assertSame(['introduction', 'conclusion'], [$p->chapters->first()->kind, $p->chapters->last()->kind]);
        $this->assertSame('#27406b', $p->plan['palette']['primary'], 'An unreadable colour falls back');

        $book = $p->book;
        $this->assertSame('active', $book->status);
        $this->assertTrue($book->ai_disclosure);
        $this->assertSame(49000, $book->price);
        $this->assertSame($p->output['layout']['pages'], $book->page_count);
        $this->assertTrue(PrivateStorage::exists($book->pdf_master_path));
        $this->assertTrue(PrivateStorage::exists($book->epub_master_path));
        Storage::disk('public')->assertExists($book->cover_path);
        [$cw, $ch] = getimagesizefromstring(Storage::disk('public')->get($book->cover_path));
        $this->assertSame([1000, 1333], [$cw, $ch], 'The shop shows covers at 3:4 and must not crop the words');
        $this->assertCount(2, $book->tags);
        Bus::assertDispatched(PostBookToFacebookJob::class);

        // Prompt caching needs the same bytes at the front of every chapter request
        $systems = collect($this->requests)->filter(fn ($r) => ! isset($r['output_config']['format']))->map(fn ($r) => $r['system'][0]['text'])->unique();
        $this->assertCount(1, $systems);
        $this->assertGreaterThan(0, $p->usage['usd']);
        $chapterModels = collect($this->requests)->filter(fn ($r) => ! isset($r['output_config']['format']))->pluck('model')->unique()->values()->all();
        $this->assertSame(['claude-haiku-5-5'], $chapterModels);
    }

    public function test_kids_story_gets_a_picture_for_every_scene_and_stays_a_draft(): void
    {
        $p = $this->run_(['content_type' => 'kids_story', 'main_category' => 'fiction']);

        $this->assertSame('done', $p->status, (string) $p->error.json_encode($p->checks));
        $this->assertCount($p->chapters->count(), $p->images['art']);
        $this->assertSame('draft', $p->book->status);
        $this->assertNull($p->research);
        Bus::assertNotDispatched(PostBookToFacebookJob::class);
    }

    public function test_copied_text_keeps_the_book_from_going_live(): void
    {
        $this->answers['titles'] = ['titles' => [], 'matches' => [
            ['passage' => 1, 'url' => self::SOURCE, 'note' => '', 'similarity' => 'identical'],
            ['passage' => 2, 'url' => 'https://never-seen.example/', 'note' => '', 'similarity' => 'identical'],
        ]];

        $p = $this->run_(['publish_mode' => 'publish']);

        $this->assertSame('review', $p->status);
        $this->assertSame('draft', $p->book->status);
        $this->assertCount(1, $p->originality['matches'], 'An address that no search returned is ignored');
        $this->assertSame('fail', collect($p->checks)->firstWhere('key', 'originality')['level']);
        Bus::assertNotDispatched(PostBookToFacebookJob::class);
    }

    public function test_problems_that_never_settle_need_a_person(): void
    {
        $this->answers['issues'] = ['issues' => [[
            'chapter' => 1, 'type' => 'characters', 'severity' => 'critical', 'problem' => 'Age changes',
            'quote' => 'this quote is nowhere in the text', 'replacement' => 'x',
        ]]];

        $p = $this->run_(['publish_mode' => 'schedule', 'publish_at' => now()->addDay()]);

        $this->assertSame(3, $p->audit['rounds']);
        $this->assertSame('review', $p->status);
        $this->assertNull($p->book->scheduled_at);
    }

    public function test_scheduled_book_goes_live_once_at_its_time(): void
    {
        $p = $this->run_(['publish_mode' => 'schedule', 'publish_at' => now()->addHours(2)]);
        $this->assertSame('draft', $p->book->status);
        $this->assertNotNull($p->book->scheduled_at);

        $this->artisan('books:publish-scheduled')->expectsOutputToContain('Published 0');
        $this->travel(3)->hours();
        $this->artisan('books:publish-scheduled')->expectsOutputToContain('Published 1');
        $this->artisan('books:publish-scheduled')->expectsOutputToContain('Published 0');

        $this->assertSame('active', $p->book->refresh()->status);
        $this->assertNull($p->book->scheduled_at);
        Bus::assertDispatchedTimes(PostBookToFacebookJob::class, 1);
    }

    public function test_failed_run_resumes_where_it_stopped_and_old_jobs_do_nothing(): void
    {
        $this->answers['description'] = fn () => throw new \RuntimeException('metadata down');
        $p = $this->run_();
        $this->assertSame('failed', $p->status);
        $this->assertStringContainsString('metadata down', $p->error);
        $written = $this->written;
        $oldRun = $p->run_id;

        unset($this->answers['description']);
        $service = app(BookGeneratorService::class);
        $service->start($p);
        $p = $p->fresh();
        $this->assertSame('done', $p->status, (string) $p->error);
        $this->assertSame($written, $this->written, 'No chapter is written (and paid) twice');

        $before = count($this->requests);
        $service->runStep($p->id, $oldRun, 3);
        $service->runStep($p->id, $p->run_id, 0);
        $this->assertCount($before, $this->requests);
        $this->assertSame(1, Book::count());
    }

    public function test_edited_chapter_is_checked_again_and_updates_the_same_book(): void
    {
        $p = $this->run_();
        $service = app(BookGeneratorService::class);
        $service->editChapter($p, 1, 'A New Opening', $p->chapters[0]->content."\n\nA fresh closing line.");
        $p = $p->fresh();
        $this->assertSame('audit', $service->nextStep($p));
        $service->start($p);

        $p = $p->fresh();
        $this->assertSame('done', $p->status, (string) $p->error);
        $this->assertSame(1, Book::count());
        $this->assertStringContainsString('A New Opening', $p->book->table_of_contents);
    }

    public function test_wizard_validates_and_starts_a_project(): void
    {
        Bus::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(BookGenerator::getUrl())->assertOk()->assertSee('Kategori Utama')->assertSee('Mikro / Artikel')->assertSee('Panduan');

        $page = Livewire::test(BookGenerator::class)
            ->call('generate')->assertHasErrors(['main', 'topic'])
            ->call('suggestTopics')->assertHasErrors('type')
            ->call('chooseMain', 'fiction')->call('chooseType', 'kids_story')
            ->assertSet('font', 'kids_reader')->assertSet('trim', '8x10')->assertSet('illustrations', 'every')
            ->call('chooseMain', 'nonfiction')->assertSet('type', '')
            ->call('chooseType', 'how_to')->assertSet('illustrations', 'none');

        $page->call('suggestTopics')->assertSee('Mencari tren');
        Bus::assertDispatched(SuggestBookTopicsJob::class);
        cache()->put($page->get('ideasKey'), ['ideas' => [['title' => 'Idea one', 'idea' => 'A long enough idea to use.', 'audience' => 'All', 'why' => 'Trend', 'sources' => []]]], 60);
        $page->call('pollIdeas')->assertSet('ideasKey', null)->call('useIdea', 0)->assertSet('topic', 'A long enough idea to use.');

        $year = now()->year + 1;
        $this->travelTo(now()->startOfYear()->addMonth());
        $page->set('pen_name_id', 'new')->set('publish_mode', 'schedule')
            ->call('generate')->assertHasErrors(['new_pen_name', 'publish_at'])
            ->set('new_pen_name', 'June Hale')->set('publish_at', '2020-01-01T10:00')
            ->call('generate')->assertHasErrors('publish_at')
            ->set('publish_at', '2099-01-01T10:00')
            ->call('generate')->assertHasErrors('publish_at')
            ->set('publish_at', $year.'-01-01T10:00')->set('price', '65000')
            ->call('generate')->assertHasNoErrors()->assertRedirect();

        $p = BookProject::sole();
        $this->assertTrue($p->author->is(Author::house()), 'Selalu akun admin, bukan penulis lain');
        $this->assertSame('bukudigi', $p->author->display_name);

        // Nama sampul tersimpan sendiri dan bisa dipilih lagi
        Livewire::test(BookGenerator::class)->set('pen_name_id', 'new')->set('new_pen_name', '  Rara Senja ')
            ->call('savePenName')->assertHasNoErrors()->assertSee('Rara Senja (nama pena)')->assertDontSee('Mara Ellison');
        $this->assertSame(1, Author::house()->penNames()->where('name', 'Rara Senja')->count());
        $this->assertSame('June Hale', $p->authorName());
        $this->assertSame(65000, $p->price);
        $this->assertTrue(\Illuminate\Support\Carbon::parse("{$year}-01-01 10:00", 'Asia/Jakarta')->equalTo($p->publish_at));
        Bus::assertDispatched(RunBookStepJob::class);
    }

    public function test_same_idea_gives_a_book_with_new_title_text_and_cover(): void
    {
        $first = $this->run_(['publish_mode' => 'publish']);
        $this->assertSame('done', $first->status, (string) $first->error.json_encode($first->checks));
        $this->assertSame('Quiet Mornings', $first->displayTitle());

        // The stand-ins try to deliver the same outline, title, first chapter and cover once more
        $this->requests = [];
        $this->painted = 0;
        $this->nextChapters = [$first->chapters[0]->content];
        $this->nextPictures = [1, 2];
        $second = $this->run_(['publish_mode' => 'publish', 'title' => 'Quiet mornings: A Guide']);

        $this->assertSame('done', $second->status, (string) $second->error.json_encode($second->checks));
        $this->assertSame('The Kettle Hour', $second->displayTitle());
        $this->assertSame('The Kettle Hour', $second->book->title);
        $this->assertNotSame($first->chapters[0]->content, $second->chapters[0]->content);
        $this->assertSame(2, $this->painted, 'The look-alike cover is painted again');
        $this->assertSame('pass', collect($second->checks)->firstWhere('key', 'different')['level']);
        $sent = json_encode($this->requests);
        foreach (['Titles already in use', 'Earlier books on a similar topic', 'was refused because', 'A first version repeated', 'already used these pages'] as $rule) {
            $this->assertStringContainsString($rule, $sent);
        }

        // If it stays too similar after a second try, it does not go live
        $this->nextChapters = [$first->chapters[0]->content, $first->chapters[0]->content];
        $this->answers['new_title'] = ['new_title' => 'Tea Before Sunrise', 'subtitle' => ''];
        $third = $this->run_(['publish_mode' => 'publish']);
        $check = collect($third->checks)->firstWhere('key', 'different');
        $this->assertSame('fail', $check['level']);
        $this->assertStringContainsString('Sampul mirip', json_encode($check['items']));
        $this->assertStringContainsString('juga ada di', json_encode($check['items']));
        $this->assertSame(['review', 'draft'], [$third->status, $third->book->status]);
    }

    public function test_fix_button_rewrites_repeats_and_the_book_goes_on(): void
    {
        $twice = 'Again '.implode(' ', array_map(fn ($i) => 'echo'.$i, range(1, 300))).'.';
        $this->nextChapters = [$this->chapterText().$twice, $this->chapterText().$twice];
        $p = $this->run_(['publish_mode' => 'publish']);
        $this->assertSame(['review', 'draft'], [$p->status, $p->book->status]);
        $check = collect($p->checks)->firstWhere('key', 'repetition');
        $this->assertSame('fail', $check['level']);
        $this->assertCount(1, $check['items'], 'One long passage is one line');

        $page = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(BookProjectView::class, ['record' => $p->id])
            ->assertSee('Tulis ulang bagian berulang')->assertActionVisible('fixAll');

        // The first answer misses, so the text is looked at again and corrected in the second round
        $asked = 0;
        $this->painted = 0;
        $this->answers['edits'] = function () use (&$asked, $twice) {
            return ['edits' => [['chapter' => 2, 'quote' => ++$asked === 1 ? 'not in the book' : $twice, 'replacement' => 'As chapter one said, briefly.']]];
        };
        $page->callAction('fixCheck', arguments: ['key' => 'repetition', 'label' => 'Tulis ulang bagian berulang']);

        $p = BookProject::with('chapters', 'book')->find($p->id);
        $this->assertSame(2, $asked);
        $this->assertSame(['done', 'active'], [$p->status, $p->book->status], $p->error.json_encode($p->checks));
        $this->assertNull($p->repair);
        $this->assertStringContainsString($twice, $p->chapters[0]->content);
        $this->assertStringContainsString('As chapter one said', $p->chapters[1]->content);
        $this->assertSame(0, $this->painted, 'Pictures that are fine are not paid for twice');
    }

    public function test_fix_finds_another_title_and_keeps_the_cover_picture(): void
    {
        $this->answers['titles'] = ['titles' => [['title' => 'Quiet Mornings', 'author' => 'Someone', 'url' => self::SOURCE]], 'matches' => []];
        $p = $this->run_();
        $this->assertSame('warn', collect($p->checks)->firstWhere('key', 'originality')['level']);
        $cover = md5_file($p->path('cover.jpg'));
        $this->painted = 0;
        unset($this->answers['titles']);

        app(BookGeneratorService::class)->fix($p, ['originality']);
        $p = BookProject::with('chapters', 'book')->find($p->id);
        $this->assertSame(['done', 'The Kettle Hour', 'The Kettle Hour'], [$p->status, $p->displayTitle(), $p->book->title], (string) $p->error);
        $this->assertNotSame($cover, md5_file($p->path('cover.jpg')));
        $this->assertSame(0, $this->painted);
        $this->assertStringNotContainsString('Quiet Mornings', json_encode($p->output['layout']));
    }

    public function test_one_illustration_can_be_drawn_again_in_a_live_book(): void
    {
        $p = $this->run_(['publish_mode' => 'publish', 'design' => ['illustrations' => 'every'] + BookCatalog::defaultDesign('how_to')]);
        $this->assertSame(['done', 'active'], [$p->status, $p->book->status], $p->error.json_encode($p->checks));
        $this->assertStringNotContainsString('#', implode(' ', $this->prompts), 'Colour codes would be painted into the picture');
        $file = fn (int $n) => md5_file($p->path("art-{$n}.jpg"));
        $before = [$file(1), $file(2), md5_file($p->path('cover.jpg'))];
        $page = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(BookProjectView::class, ['record' => $p->id])->assertSee('Gambar baru');

        [$this->painted, $this->prompts, $this->nextPictures] = [0, [], [3]];
        $page->callAction('newPicture', ['scene' => 'Devon on the sofa, in #E4703F light'], ['position' => 2])->assertHasNoActionErrors();
        $p = $p->fresh(['chapters', 'book']);
        $this->assertSame(['done', 'active', 1], [$p->status, $p->book->status, $this->painted]);
        $this->assertStringContainsString('Devon on the sofa, in warm coral orange light', $this->prompts[0]);
        $this->assertSame([$before[0], $before[2]], [$file(1), md5_file($p->path('cover.jpg'))]);
        $this->assertNotSame($before[1], $new = $file(2));
        $this->assertNotEmpty($p->chapters[1]->brief['summary'], 'Only the scene changes');

        // KIE out of credit: the picture from before stays, and the page says so
        $this->kieDown = true;
        $page->callAction('redraw', ['what' => 'some', 'pictures' => [2]])->assertHasNoActionErrors();
        $p = $p->fresh(['chapters', 'book']);
        $this->assertSame(['done', $new], [$p->status, $file(2)]);
        $check = collect($p->checks)->firstWhere('key', 'pictures');
        $this->assertSame(['warn', ['Ilustrasi bagian 2: gambar sebelumnya tetap dipakai']], [$check['level'], $check['items']]);
    }

    public function test_colours_are_named_in_words(): void
    {
        foreach (['#1f4a4c' => 'deep teal', '#e4703f' => 'warm coral orange', '#fbf6ec' => 'off-white', '#fbeccb' => 'warm cream', '#27406b' => 'deep blue',
            '#d9843a' => 'warm orange', '#111111' => 'near-black', '#5b3a1e' => 'warm brown', '#cc2233' => 'warm red', '#f4c430' => 'warm golden yellow',
            '#2e8b57' => 'clear green', '#ffffff' => 'off-white'] as $hex => $name) {
            $this->assertSame($name, BookArtService::colourName($hex), $hex);
        }
    }

    public function test_subtitle_is_never_printed_twice(): void
    {
        $p = new BookProject(['title' => "I Feel Something: A Field Guide to Naming What's Going On", 'plan' => ['title' => 'x', 'subtitle' => "A Field Guide to Naming What's Going On"]]);
        $this->assertSame(['I Feel Something', "A Field Guide to Naming What's Going On"], [$p->displayTitle(), $p->subtitle()]);
        $this->assertSame("I Feel Something: A Field Guide to Naming What's Going On", $p->fullTitle());
        $p->title = null;
        $p->plan = ['title' => 'Half-Light at 10:30', 'subtitle' => ''];
        $this->assertSame(['Half-Light at 10:30', '', 'Half-Light at 10:30'], [$p->displayTitle(), $p->subtitle(), $p->fullTitle()]);

        $this->assertStringContainsString('guess is ________.”', BookMarkup::html(BookMarkup::typography('Write, "My best guess is ____."')));
    }

    public function test_cover_styles_take_turns_and_can_be_chosen(): void
    {
        $history = app(BookHistoryService::class);
        $make = fn ($design = [], $type = 'how_to') => BookProject::create(['author_id' => $this->seller->id, 'main_category' => $type === 'kids_story' ? 'fiction' : 'nonfiction', 'content_type' => $type,
            'topic' => 'T', 'design' => $design + BookCatalog::defaultDesign($type), 'plan' => ['title' => 'T'.random_int(1, 9999)]]);
        $styles = BookCatalog::coverStylesFor('how_to');
        $used = [];
        foreach ($styles as $_) {
            $p = $make();
            $p->update(['images' => ['style' => $used[] = $history->coverStyle($p)]]);
        }
        $this->assertEqualsCanonicalizing($styles, $used, 'Every style is used once before one comes back');
        $this->assertSame($used[0], $history->coverStyle($make()));
        $this->assertNotSame($p->images['style'], $history->coverStyle($p), 'A redraw changes the style');
        $this->assertSame('night', $history->coverStyle($make(['cover_style' => 'night'])));
        $this->assertContains($history->coverStyle($make([], 'kids_story')), BookCatalog::coverStylesFor('kids_story'));

        foreach (BookCatalog::COVER_STYLES as $key => $s) {
            $this->assertFileExists(public_path("img/cover-styles/{$key}.jpg"));
            $im = app(BookCoverDesigner::class)->compose($key, imagecreatefromstring($this->picture(3)), 300, 450, ['primary' => '#ffffff', 'accent' => '#000000', 'paper' => '#101010'],
                ['title' => 'Überraschend langes Kompositionswort', 'subtitle' => '', 'author' => 'A', 'emphasis' => ''], BookCatalog::FONTS['classic']);
            $this->assertSame([300, 450], [imagesx($im), imagesy($im)], $key);
        }
    }

    public function test_a_surprise_cover_is_saved_as_a_style_that_can_be_worn_again(): void
    {
        Storage::fake('public');
        $own = ['primary' => '#112233', 'accent' => '#445566', 'paper' => '#ffffff'];
        $p = BookProject::create(['author_id' => $this->seller->id, 'main_category' => 'nonfiction', 'content_type' => 'how_to', 'topic' => 'T',
            'design' => BookCatalog::defaultDesign('how_to'), 'plan' => ['title' => 'Kept Look', 'palette' => $own], 'images' => ['style' => 'blocks', 'cover' => 'kie']]);
        File::ensureDirectoryExists($p->path());
        File::put($p->path('thumb.jpg'), $this->picture(3));

        $style = BookCoverStyle::keep($p);
        $this->assertSame(['blocks', $own], [$style->layout, $style->palette]);
        Storage::disk('public')->assertExists($style->preview());
        $this->assertSame('blocks', app(BookHistoryService::class)->coverStyle(tap($p)->update(['design' => ['cover_style' => $style->key()] + $p->design])));
        $this->assertNull(BookCoverStyle::keep($p), 'A chosen look is not saved again');

        // Another book wearing it takes its colours; a redraw with another style gives its own back
        $this->mock(BookWriterService::class)->shouldReceive('coverConcept')->andReturn(['idea' => 'A kite', 'emphasis' => '']);
        $this->mock(KieImageService::class)->shouldReceive('generate')->andReturn(null);
        $mine = ['primary' => '#aa0000', 'accent' => '#00aa00', 'paper' => '#eeeeee'];
        $other = BookProject::create(['author_id' => $this->seller->id, 'main_category' => 'nonfiction', 'content_type' => 'how_to', 'topic' => 'T',
            'design' => ['cover_style' => $style->key()] + BookCatalog::defaultDesign('how_to'), 'plan' => ['title' => 'Borrowed', 'subtitle' => '', 'palette' => $mine, 'cover_prompt' => 'x']]);
        File::ensureDirectoryExists($other->path());
        app(BookArtService::class)->makeCover($other);
        $this->assertSame([$own, $mine, 'blocks'], [$other->plan['palette'], $other->plan['own_palette'], $other->images['style']]);
        $other->update(['design' => ['cover_style' => 'night'] + $other->design, 'images' => []]);
        app(BookArtService::class)->makeCover($other);
        $this->assertSame($mine, $other->plan['palette']);
        File::deleteDirectory($other->path());

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Livewire::test(BookGenerator::class)->call('chooseMain', 'nonfiction')->call('chooseType', 'how_to')
            ->assertSee('Tersimpan ·')->set('cover_style', $style->key())->call('deleteCoverStyle', $style->id)
            ->assertSet('cover_style', 'auto')->assertDontSee('Tersimpan ·');
        Storage::disk('public')->assertMissing($style->preview());
        File::deleteDirectory($p->path());
    }

    public function test_titles_count_as_the_same_when_they_nearly_are(): void
    {
        $history = app(BookHistoryService::class);
        Book::create(['author_id' => $this->seller->id, 'title' => 'The Long Afternoon: How to Slow Down', 'description' => 'x', 'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => 49000, 'status' => 'active']);
        foreach (['the long afternoon', 'The Long Afternoon: Another Subtitle', 'The Long Afternoons'] as $same) {
            $this->assertNotNull($history->titleTaken($same), $same);
        }
        foreach (['The Long Winter', 'Recess for Grown-Ups', 'Afternoon Tea'] as $new) {
            $this->assertNull($history->titleTaken($new), $new);
        }
    }

    public function test_ideas_are_kept_in_the_library_and_reused_without_ai(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $idea = fn ($n) => ['title' => "Idea {$n}", 'idea' => "A long enough brief number {$n}.", 'audience' => 'Parents', 'why' => 'Slow living 100% up',
            'sources' => [['title' => 'Trend page', 'url' => self::SOURCE, 'date' => '2026']]];

        // The job itself saves them, once each, even when nobody is looking at the page
        $writer = $this->mock(BookWriterService::class);
        $writer->shouldReceive('topicIdeas')->twice()->andReturn([$idea(1), $idea(2), $idea(3)]);
        (new SuggestBookTopicsJob('ideas-a', 'how_to', 'en'))->handle($writer);
        (new SuggestBookTopicsJob('ideas-b', 'how_to', 'en'))->handle($writer);
        $this->assertSame(3, BookIdea::count());
        $this->assertSame(BookIdea::min('id'), cache('ideas-a')['ideas'][0]['id']);
        $this->forgetMock(BookWriterService::class);

        // Ideas on a page opened before the library existed are saved with the next click
        Bus::fake();
        Livewire::test(BookGenerator::class)->call('chooseMain', 'fiction')->call('chooseType', 'novel')
            ->set('ideas', [$idea(4)])->call('useIdea', 0)->assertSet('title_text', 'Idea 4');
        $this->assertSame('novel', BookIdea::latest('id')->first()->content_type);

        $saved = BookIdea::where('title', 'Idea 2')->first();
        $page = Livewire::test(BookGenerator::class)->assertSee('Pustaka Ide (4)')->assertDontSee('Idea 2')
            ->set('libraryOpen', true)->assertSee('Idea 2')->assertSee('Trend page')
            ->set('librarySearch', '100%')->assertSee('Idea 1')->set('librarySearch', '1_0')->assertDontSee('Idea 1')
            ->set('librarySearch', '')->set('libraryType', 'novel')->assertSee('Idea 4')->assertDontSee('Idea 2')
            ->call('useSavedIdea', $saved->id)
            ->assertSet('main', 'nonfiction')->assertSet('type', 'how_to')->assertSet('topic', $saved->idea)->assertSet('title_text', 'Idea 2')
            ->call('generate')->assertHasNoErrors();
        $this->assertNotNull($saved->fresh()->used_at);
        $this->assertSame($saved->idea, BookProject::sole()->topic);
        Bus::assertNotDispatched(SuggestBookTopicsJob::class);

        $page->call('deleteIdea', $saved->id);
        $this->assertSame(3, BookIdea::count());
    }

    /** On the server, web requests may only open the site folder and /tmp, and cannot run programs. */
    public function test_book_services_load_under_web_server_limits(): void
    {
        $code = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";'
            .'$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
            .'$app->make(App\\Services\\BookGeneratorService::class); echo "loaded";';
        $process = new Process([
            PHP_BINARY, '-d', 'open_basedir='.base_path().PATH_SEPARATOR.sys_get_temp_dir(),
            '-d', 'disable_functions=shell_exec,proc_open,popen,system,passthru', '-r', $code,
        ], base_path());
        $process->run();

        $this->assertStringEndsWith('loaded', $process->getOutput(), $process->getErrorOutput());
    }

    public function test_project_page_actions_and_files(): void
    {
        $p = $this->run_();
        $file = fn ($name) => route('filament.admin.book-project-file', ['project' => $p->id, 'file' => $name]);

        $this->get($file('pdf'))->assertRedirect();
        $this->actingAs(User::factory()->create())->get($file('pdf'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get($file('pdf'))->assertOk()->assertDownload();
        $this->get($file('epub'))->assertOk();
        $this->get($file('thumb'))->assertOk();
        $this->get($file('secret.txt'))->assertNotFound();
        $this->get(BookProjectView::getUrl(['record' => $p->id]))->assertOk()->assertSee('Pemeriksaan sebelum terbit')->assertSee($p->displayTitle());

        Livewire::test(BookProjectView::class, ['record' => $p->id])
            ->callAction('editChapter', ['title' => 'Changed', 'content' => 'Short but complete.'], ['position' => 1])
            ->assertHasNoActionErrors()->assertActionVisible('rebuild')->assertActionHidden('publishing');
        $this->assertNull($p->fresh()->checks);

        app(BookGeneratorService::class)->start($p->fresh());
        Livewire::test(BookProjectView::class, ['record' => $p->id])
            ->callAction('publishing', ['mode' => 'publish'])->assertHasNoActionErrors();
        $this->assertSame('active', $p->book->refresh()->status);
    }

    public function test_book_uses_the_api_keys_from_site_settings(): void
    {
        $this->assertSame('test-key-0001', ApiKeys::get('anthropic'), 'Cadangan dari .env');
        Setting::setSecret('anthropic_api_key', 'sk-ant-dari-settings');
        Setting::setSecret('kie_api_key', 'kie-dari-settings');
        $this->assertSame(['sk-ant-dari-settings', 'kie-dari-settings'], [ApiKeys::get('anthropic'), ApiKeys::get('kie')]);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Livewire::test(SiteSettings::class)->assertSet('data.book_ai_model', array_key_first(BookCatalog::MODELS))
            ->set('data.book_ai_model', 'claude-sonnet-5-6')->call('save')->assertHasNoErrors()->assertDontSee('dari-settings');
        $this->assertSame('claude-sonnet-5-6', app(BookWriterService::class)->model());
    }

    public function test_a_passing_fault_is_tried_again_by_itself(): void
    {
        $tries = 0;
        $this->answers['description'] = function () use (&$tries) {
            if ($tries++ < 2) {
                throw new \RuntimeException('network hiccup');
            }

            return ['description' => 'A practical book.', 'back_cover' => 'Back.', 'tags' => ['habits'], 'glossary' => []];
        };

        $p = $this->run_();

        $this->assertSame(['done', 3], [$p->status, $tries], (string) $p->error);
    }

    public function test_a_fault_that_cannot_pass_stops_at_once(): void
    {
        $tries = 0;
        $this->answers['description'] = function () use (&$tries) {
            $tries++;
            throw new \App\Exceptions\PermanentAiException('no credit');
        };

        $p = $this->run_();

        $this->assertSame(['failed', 1, 'no credit'], [$p->status, $tries, $p->error]);
    }

    public function test_blanks_for_the_reader_are_fine_in_a_guide_but_not_in_fiction(): void
    {
        $this->nextChapters = [$this->chapterText().' Write a caption for [NAMA MENU] today.'];
        $guide = $this->run_();
        $this->assertSame(['done', 'pass'], [$guide->status, collect($guide->checks)->firstWhere('key', 'leftovers')['level']]);

        $this->nextChapters = [$this->chapterText().' She met [nama tokoh] at noon.'];
        $novel = $this->run_(['content_type' => 'novel', 'main_category' => 'fiction']);
        $this->assertSame('fail', collect($novel->checks)->firstWhere('key', 'leftovers')['level']);
        $this->assertTrue($novel->usage['autofix'], 'Fixed once by itself, then left to a person');
        $this->assertSame('review', $novel->status);
    }

    // ── Stand-ins ───────────────────────────────────────────────────────

    private function run_(array $attributes = []): BookProject
    {
        $type = $attributes['content_type'] ?? 'how_to';
        $p = BookProject::create($attributes + [
            'author_id' => $this->seller->id, 'main_category' => 'nonfiction', 'content_type' => $type,
            'topic' => 'Small morning routines that last', 'design' => BookCatalog::defaultDesign($type),
        ]);
        app(BookGeneratorService::class)->start($p);

        return BookProject::with('chapters', 'book')->find($p->id);
    }

    private function fakeAnthropic(): void
    {
        Http::fake(['api.anthropic.com/*' => function ($request) {
            $body = $request->data();
            $this->requests[] = $body;
            $schema = $body['output_config']['format']['schema']['properties'] ?? null;
            $text = $schema ? json_encode($this->answer(array_key_first($schema), $body)) : $this->chapterText();
            $content = [];
            if (isset($body['tools'])) {
                $content[] = ['type' => 'web_search_tool_result', 'tool_use_id' => 'x', 'content' => [['type' => 'web_search_result', 'url' => self::SOURCE, 'title' => 'T']]];
            }
            $content[] = ['type' => 'text', 'text' => $text];

            return Http::response(['stop_reason' => 'end_turn', 'content' => $content, 'usage' => [
                'input_tokens' => 1000, 'output_tokens' => 1000, 'server_tool_use' => ['web_search_requests' => isset($body['tools']) ? 3 : 0],
            ]]);
        }]);
    }

    private function answer(string $key, array $body): array
    {
        if (isset($this->answers[$key])) {
            return is_callable($this->answers[$key]) ? $this->answers[$key]() : $this->answers[$key];
        }

        return match ($key) {
            'facts' => ['facts' => [['fact' => 'People who tie habits to a moment keep them longer.', 'source_title' => 'Time Use', 'publisher' => 'Stats Office', 'year' => '2026', 'url' => self::SOURCE]], 'datasets' => []],
            'title' => $this->planFor($body['output_config']['format']['schema']),
            'issues' => ['issues' => []],
            'titles' => ['titles' => [], 'matches' => []],
            'idea' => ['idea' => 'A kettle as tall as a lighthouse', 'emphasis' => 'Mornings'],
            'edits' => ['edits' => []],
            'new_title' => ['new_title' => 'The Kettle Hour', 'subtitle' => ''],
            'description' => ['description' => 'A practical book.', 'back_cover' => 'A practical book about mornings.', 'tags' => ['habits', 'Morning Routine', 'habits'], 'glossary' => []],
        };
    }

    private function planFor(array $schema): array
    {
        preg_match('/exactly (\d+) items/', json_encode(end($this->requests)['messages']), $m);
        $chapters = [];
        for ($i = 1; $i <= (int) $m[1]; $i++) {
            $chapters[] = ['kind' => 'chapter', 'title' => "Step in {$i} Days Toward Morning", 'summary' => 'S', 'points' => ['P'], 'illustration_prompt' => 'A window'];
        }

        return [
            'title' => 'Quiet Mornings', 'subtitle' => '', 'premise' => 'P', 'audience' => 'A', 'tone' => 'T', 'setting' => 'S', 'point_of_view' => 'V',
            'characters' => [], 'rules' => ['R'], 'palette' => ['primary' => 'teal', 'accent' => '#e9a23b', 'paper' => '#eef6f4'],
            'visual_style' => 'V', 'cover_prompt' => 'C', 'store_category' => $schema['properties']['store_category']['enum'][0], 'chapters' => $chapters,
        ];
    }

    /** Different words in every chapter, so nothing repeats by accident. */
    private function chapterText(): string
    {
        $n = ++$this->written;
        if ($this->nextChapters) {
            return array_shift($this->nextChapters);
        }
        mt_srand($n * 7919);
        $s = "Here marker{$n} zebra opens the part.";
        // Kids scenes ask for about 175 words, the others for up to 420
        for ($i = 0; $i < ($this->isKids() ? 14 : 28); $i++) {
            $words = [];
            for ($w = 0; $w < 12; $w++) {
                $words[] = chr(mt_rand(97, 122)).'e'.chr(mt_rand(97, 122)).'a'.chr(mt_rand(97, 122)).chr(mt_rand(97, 122));
            }
            $s .= ($i % 7 === 0 ? "\n\n" : ' ').ucfirst(implode(' ', $words)).'.';
        }

        return $this->isKids() ? $s : $s." A cited claim [S1].\n\n```chart\n{\"type\":\"pie\",\"title\":\"Share\",\"unit\":\"%\",\"items\":[{\"label\":\"A\",\"value\":60},{\"label\":\"B\",\"value\":40}],\"source\":\"S1\"}\n```\n\nA last line for part{$n}.";
    }

    private function isKids(): bool
    {
        return $this->requests && str_contains(end($this->requests)['system'][0]['text'], 'Cerita Anak');
    }

    private function picture(int $pattern): string
    {
        $im = imagecreatetruecolor(400, 600);
        mt_srand($pattern);
        for ($y = 0; $y < 600; $y += 40) {
            for ($x = 0; $x < 400; $x += 40) {
                imagefilledrectangle($im, $x, $y, $x + 40, $y + 40, imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
            }
        }
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }
}
