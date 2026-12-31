<?php

namespace App\Services;

use App\Filament\Resources\BookResource;
use App\Jobs\GeneratePreviewJob;
use App\Jobs\RunBookStepJob;
use App\Models\Book;
use App\Models\BookProject;
use App\Models\Tag;
use App\Support\BookCatalog;
use App\Support\BookDocument;
use App\Support\BookMarkup;
use App\Support\PrivateStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Takes a book project from idea to shop, one step per queue job. The next step
 * always follows from what is still missing, so Resume, Redraw and Edit only
 * have to clear what must be made again.
 */
class BookGeneratorService
{
    /** Readings of the whole manuscript before a person has to decide. */
    private const MAX_AUDITS = 3;

    /** Rounds of corrections one press of a Fix button may take. */
    private const MAX_REPAIRS = 3;

    /** Seconds to wait before a step that failed is tried again. */
    private const RETRY_AFTER = [60, 300, 900];

    public function __construct(
        private BookWriterService $writer,
        private BookArtService $art,
        private BookPdfBuilder $pdf,
        private BookEpubBuilder $epub,
        private BookQualityService $quality,
        private BookHistoryService $history,
    ) {}

    // ── Pipeline ────────────────────────────────────────────────────────

    public function start(BookProject $p): void
    {
        $p->update(['status' => 'queued', 'error' => null, 'run_id' => (string) Str::uuid(), 'run_seq' => 0]);
        RunBookStepJob::dispatch($p->id, $p->run_id, 0);
    }

    public function cancel(BookProject $p): void
    {
        // A step already at work finishes, but its run no longer exists, so nothing follows
        $p->update(['status' => 'cancelled', 'run_id' => null]);
    }

    /** Called by the queue. Each (run, seq) pair can be taken only once. */
    public function runStep(int $id, string $run, int $seq): void
    {
        $taken = BookProject::whereKey($id)->where('run_id', $run)->where('run_seq', $seq)
            ->whereIn('status', ['queued', 'running'])
            ->update(['run_seq' => $seq + 1, 'status' => 'running', 'updated_at' => now()]);
        if (! $taken) {
            return;
        }

        $p = BookProject::with('chapters')->findOrFail($id);
        $step = $this->nextStep($p);
        $p->update(['step' => $step]);
        $this->perform($p, $step);

        $p = BookProject::with('chapters')->find($id);
        if (! $p || $p->run_id !== $run) {
            return; // cancelled, restarted or deleted meanwhile
        }
        if ($step !== 'publish') {
            $p->touch();
            RunBookStepJob::dispatch($id, $run, $seq + 1);
        }
    }

    public function fail(int $id, string $run, string $message): void
    {
        BookProject::whereKey($id)->where('run_id', $run)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'error' => Str::limit($message, 1000), 'updated_at' => now()]);
    }

    /** A passing fault (network, overload, a cut-off answer, a restarted worker) does not stop the book. */
    public function retryOrFail(int $id, string $run, int $retry, string $message): void
    {
        $p = BookProject::whereKey($id)->where('run_id', $run)->whereIn('status', ['queued', 'running'])->first();
        if (! $p) {
            return;
        }
        if ($retry >= count(self::RETRY_AFTER)) {
            $this->fail($id, $run, $message);

            return;
        }
        $p->touch();
        RunBookStepJob::dispatch($id, $run, $p->run_seq, $retry + 1)->delay(now()->addSeconds(self::RETRY_AFTER[$retry]));
    }

    public function nextStep(BookProject $p): string
    {
        if ($p->research === null && $p->type()['research']) {
            return 'research';
        }
        if ($p->plan === null) {
            return 'plan';
        }
        if ($c = $p->chapters->first(fn ($c) => $c->content === null)) {
            return "write:{$c->position}";
        }
        if ($p->repair !== null) {
            return 'repair';
        }
        if (! ($p->audit['done'] ?? false)) {
            return 'audit';
        }
        if ($p->originality === null) {
            return 'originality';
        }
        if ($p->metadata === null) {
            return 'metadata';
        }
        if (! isset($p->images['cover']) || ($p->images['text'] ?? null) !== $p->coverText()) {
            return 'cover';
        }
        foreach ($this->illustrated($p) as $position) {
            if (! isset($p->images['art'][$position])) {
                return "illustrate:{$position}";
            }
        }
        if ($p->output === null) {
            return 'build';
        }

        return $p->checks === null ? 'check' : 'publish';
    }

    /** @return int[] chapter positions that get a picture */
    public function illustrated(BookProject $p): array
    {
        $all = $p->chapters->pluck('position')->all();
        $main = $p->chapters->where('kind', 'chapter')->pluck('position')->values()->all();

        return match ($p->design['illustrations']) {
            'every' => $all,
            'openers' => $main,
            'some' => count($main) <= 4 ? $main
                : array_map(fn ($i) => $main[(int) round($i * (count($main) - 1) / 3)], range(0, 3)),
            default => [],
        };
    }

    /** @return array{done:int,total:int} for the progress bar */
    public function progress(BookProject $p): array
    {
        $chapters = $p->chapters->count() ?: BookCatalog::LENGTHS[$p->word_target][$p->isKids() ? 'kids' : 'chapters'];
        $pictures = $p->chapters->isEmpty() ? 0 : count($this->illustrated($p));
        $done = ($p->type()['research'] && $p->research !== null ? 1 : 0) + ($p->plan !== null ? 1 : 0)
            + $p->chapters->whereNotNull('content')->count()
            + count(array_filter([$p->audit['done'] ?? false, $p->originality, $p->metadata, $p->images['cover'] ?? null, $p->output, $p->checks]))
            + count($p->images['art'] ?? []) + (in_array($p->status, ['done', 'review'], true) ? 1 : 0);
        $total = ($p->type()['research'] ? 1 : 0) + 1 + $chapters + 6 + $pictures + 1;

        return ['done' => min($done, $total), 'total' => $total];
    }

    private function perform(BookProject $p, string $step): void
    {
        [$name, $n] = array_pad(explode(':', $step), 2, 0);
        match ($name) {
            'research' => $p->update(['research' => $this->writer->research($p)]),
            'plan' => $this->plan($p),
            'write' => $this->write($p, (int) $n),
            'repair' => $this->repair($p),
            'audit' => $this->audit($p),
            'originality' => $p->update(['originality' => $this->writer->originality($p, $this->passages($p))]),
            'metadata' => $p->update(['metadata' => $this->writer->metadata($p)]),
            'cover' => $this->art->makeCover($p),
            'illustrate' => $this->illustrate($p, (int) $n),
            'build' => $this->build($p),
            'check' => $p->update(['checks' => $this->quality->check($p, new BookDocument($p))]),
            'publish' => $this->publish($p),
        };
    }

    // ── Steps ───────────────────────────────────────────────────────────

    private function plan(BookProject $p): void
    {
        // One at a time: two books planned side by side would not know of each other
        Cache::lock('book-plan', 1100)->block(600, fn () => $this->makePlan($p));
    }

    private function makePlan(BookProject $p): void
    {
        if ($p->title && $this->history->titleTaken($p->title, $p)) {
            $p->update(['title' => null]); // an idea used before brings its old title along
        }
        $plan = $this->writer->plan($p);
        $c = $plan['palette'];
        $plan['palette'] = [
            'primary' => BookArtService::hex($c['primary'], '#27406b'),
            'accent' => BookArtService::hex($c['accent'], '#d9843a'),
            'paper' => BookArtService::hex($c['paper'], '#f5f3ee'),
        ];
        $outline = $plan['chapters'];
        unset($plan['chapters']);

        DB::transaction(function () use ($p, $plan, $outline) {
            $p->chapters()->delete();
            $last = count($outline) - 1;
            $t = $p->type();
            foreach ($outline as $i => $c) {
                $p->chapters()->create([
                    'position' => $i + 1,
                    'kind' => $i === 0 && $t['open'] ? 'introduction' : ($i === $last && $t['close'] ? 'conclusion' : 'chapter'),
                    'title' => Str::limit(BookMarkup::strip($c['title']), 200, ''),
                    'brief' => ['summary' => $c['summary'], 'points' => $c['points'], 'illustration_prompt' => $c['illustration_prompt']],
                ]);
            }
            $p->update(['plan' => $plan, 'category_id' => $p->category_id ?: $plan['store_category_id']]);
        });
    }

    private function write(BookProject $p, int $position): void
    {
        $c = $p->chapters->firstWhere('position', $position);
        $text = $this->writer->chapter($p, $c);
        if ($text === '') {
            throw new RuntimeException("Bab {$position} kosong. Tekan Lanjutkan untuk mencoba lagi.");
        }
        $same = $this->history->overlap($p, $text);
        if ($same['share'] >= BookHistoryService::MAX_SHARED) {
            $again = $this->writer->chapter($p, $c, array_slice(array_column($same['passages'], 'text'), 0, 15));
            if ($again !== '' && $this->history->overlap($p, $again)['share'] < $same['share']) {
                $text = $again;
            }
        }
        $c->update(['content' => $text]);
    }

    /** Read, correct, read again until a reading brings up nothing serious. */
    private function audit(BookProject $p): void
    {
        $audit = $p->audit ?? [];
        $round = ($audit['rounds'] ?? 0) + 1;
        // Only corrections stay on record from earlier readings; what is still wrong will be found again
        $issues = array_values(array_filter($audit['issues'] ?? [], fn ($i) => $i['fixed']));
        $serious = false;

        foreach ($this->writer->audit($p) as $issue) {
            $issue['round'] = $round;
            $issue['fixed'] = $this->correct($p, $issue);
            $serious = $serious || $issue['severity'] === 'critical';
            $issues[] = $issue;
        }

        $p->update(['audit' => [
            'rounds' => $round,
            'issues' => $issues,
            'settled' => ! $serious,
            'done' => ! $serious || $round >= self::MAX_AUDITS,
        ]]);
    }

    private function correct(BookProject $p, array $issue): bool
    {
        $c = $p->chapters->firstWhere('position', $issue['chapter']);
        $quote = trim($issue['quote']);
        if (! $c || mb_strlen($quote) < 3 || substr_count($c->content, $quote) !== 1) {
            return false; // not certain which place is meant
        }
        $text = trim(preg_replace("/\n{3,}/", "\n\n", str_replace($quote, trim($issue['replacement']), $c->content)));
        if ($text === '') {
            return false;
        }

        return $c->update(['content' => $text]);
    }

    /** Carries out what fix() noted down, and looks again whether the repeats are really gone. */
    private function repair(BookProject $p): void
    {
        $r = $p->repair;
        if ($r['title']) {
            $plan = $this->writer->retitle($p, $r['title']);
            $p->update(['title' => null, 'plan' => $plan, 'metadata' => null, 'repair' => ['title' => []] + $r]);

            return;
        }

        $problems = [...$r['problems'], ...$this->openRepeats($p, $r)];
        if ($problems) {
            foreach ($this->writer->repair($p, array_slice($problems, 0, 80)) as $edit) {
                $this->correct($p, $edit);
            }
        }
        $r = ['problems' => [], 'round' => $r['round'] + 1] + $r;
        $p->update(['repair' => $problems && $r['round'] < self::MAX_REPAIRS && $this->openRepeats($p, $r) ? $r : null]);
    }

    /** @return string[] passages still standing twice in this book or also in an earlier one */
    private function openRepeats(BookProject $p, array $r): array
    {
        $open = $r['repeats'] ? $this->quality->repeats($p)[1] : [];
        if ($r['overlap']) {
            $same = $this->history->overlap($p, $p->chapters->pluck('content')->implode("\n\n"));
            if ($same['share'] >= BookHistoryService::MAX_SHARED) {
                array_push($open, ...array_map(fn ($s) => "Also in an earlier book, say it in a new way: \"{$s['text']}\"", $same['passages']));
            }
        }

        return $open;
    }

    /** Twelve sentences spread over the book that would be recognised if they were copied. */
    private function passages(BookProject $p): array
    {
        $per = max(1, (int) ceil(12 / max(1, $p->chapters->count())));
        $picked = [];
        foreach ($p->chapters as $c) {
            $sentences = preg_split('/(?<=[.!?…])["”’]?\s+/u', BookMarkup::plain((string) $c->content));
            $score = [];
            foreach ($sentences as $s) {
                $s = trim(preg_replace('/\s+/', ' ', $s));
                $words = BookMarkup::wordCount($s);
                if ($words >= 9 && $words <= 32) {
                    $score[$s] = mb_strlen($s) / $words * min($words, 18);
                }
            }
            arsort($score);
            array_push($picked, ...array_slice(array_keys($score), 0, $per));
        }
        // Evenly over the whole book, not only its beginning
        $step = max(1, count($picked) / 12);
        $out = [];
        for ($i = 0; $i < count($picked) && count($out) < 12; $i += $step) {
            $out[] = $picked[(int) $i];
        }

        return $out;
    }

    private function illustrate(BookProject $p, int $position): void
    {
        $prompt = $p->chapters->firstWhere('position', $position)->brief['illustration_prompt'];
        $ok = $this->art->makeIllustration($p, $position, $prompt);
        $images = $p->images;
        $images['art'][$position] = $ok ? 'kie' : 'missing';
        $p->update(['images' => $images]);
    }

    private function build(BookProject $p): void
    {
        $doc = new BookDocument($p);
        $layout = $this->pdf->build($doc, $p->path('book.pdf'));
        $this->epub->build($doc, $p->path('book.epub'));
        $p->update(['output' => ['pdf' => 'book.pdf', 'epub' => 'book.epub', 'layout' => $layout, 'built_at' => now()->toIso8601String()]]);
    }

    // ── Shop ────────────────────────────────────────────────────────────

    private function publish(BookProject $p): void
    {
        $blocked = BookQualityService::blocked($p->checks);
        // What the Fix button can do is done once without being asked; after that a person decides
        $fixable = BookQualityService::fixable($p->checks);
        if ($fixable && empty($p->usage['autofix'])) {
            $p->update(['usage' => ['autofix' => true] + ($p->usage ?? [])]);
            $this->fix($p, $fixable);

            return;
        }
        // A live book keeps its old files until the new ones pass
        if (! $blocked || $p->book?->status !== 'active') {
            $this->submit($p);
        }
        // A book that failed its checks must not go live on an earlier schedule either
        $blocked ? $p->book?->update(['scheduled_at' => null]) : $this->release($p);
        $p->update(['status' => $blocked ? 'review' : 'done', 'step' => null]);
    }

    /** Creates the shop book as a draft, or updates the one made earlier. */
    public function submit(BookProject $p): Book
    {
        $title = Str::limit($p->fullTitle(), 250, '');
        $book = $p->book;
        $slug = $book?->slug ?? Str::slug(Str::limit($title, 200, '')).'-'.Str::lower(Str::random(6));
        $dir = "books/{$slug}";

        PrivateStorage::putFromLocal($p->filePath('pdf'), "{$dir}/master.pdf");
        PrivateStorage::putFromLocal($p->filePath('epub'), "{$dir}/master.epub");
        // Named after its content, so browsers and social networks never keep showing an old one
        $picture = $this->art->shopCover($p);
        $cover = "book-covers/{$p->author_id}/{$slug}-".substr(md5($picture), 0, 8).'.jpg';
        Storage::disk('public')->put($cover, $picture);
        if ($book?->cover_path && $book->cover_path !== $cover) {
            Storage::disk('public')->delete($book->cover_path);
        }

        $contents = array_map(fn ($e) => $e['title'], $p->output['layout']['toc']);
        $data = [
            'author_id' => $p->author_id,
            'pen_name_id' => $p->pen_name_id,
            'category_id' => $p->category_id,
            'title' => $title,
            'slug' => $slug,
            'cover_path' => $cover,
            'pdf_master_path' => "{$dir}/master.pdf",
            'epub_master_path' => "{$dir}/master.epub",
            'page_count' => $p->output['layout']['pages'],
            'file_size_bytes' => filesize($p->filePath('pdf')),
            'table_of_contents' => Str::limit(implode("\n", $contents), 2900),
        ];

        if ($book) {
            // Shop text and price may have been edited by hand since
            unset($data['category_id']);
            $book->update($data);
            if ($book->preview_pdf_path) {
                GeneratePreviewJob::dispatch($book->id);
            }

            return $book;
        }

        $book = Book::create($data + [
            'description' => Str::limit($p->metadata['description'], 4900),
            'price' => $p->price,
            'status' => 'draft',
            'ai_disclosure' => true,
            'ai_platforms_used' => ['Claude', 'Nano Banana'],
            'submitted_at' => now(),
        ]);
        // Noted at once, so a repeated step updates this book and never makes a second one
        $p->update(['book_id' => $book->id]);
        $book->tags()->sync(collect($p->metadata['tags'])->take(7)
            ->map(fn ($t) => Str::limit(trim(Str::lower($t)), 50, ''))
            ->filter(fn ($t) => Str::slug($t) !== '')->unique(fn ($t) => Str::slug($t))
            ->map(fn ($t) => Tag::firstOrCreate(['slug' => Str::slug($t)], ['name' => $t])->id)->all());
        $p->setRelation('book', $book);

        return $book;
    }

    /** Carries out the chosen draft / publish / schedule on the shop book. */
    public function release(BookProject $p): void
    {
        $book = $p->book()->first();
        if (! $book || ! in_array($book->status, ['draft', 'pending_review'], true)) {
            return;
        }
        $due = $p->publish_mode === 'schedule' && $p->publish_at?->isPast();
        if ($p->publish_mode === 'publish' || $due) {
            $book->update(['scheduled_at' => null]);
            BookResource::approveBook($book, notify: false);
        } else {
            $book->update(['scheduled_at' => $p->publish_mode === 'schedule' ? $p->publish_at : null]);
        }
    }

    /** Draft books whose time has come. Called every five minutes. */
    public function publishDue(): int
    {
        $n = 0;
        foreach (Book::where('status', 'draft')->where('scheduled_at', '<=', now())->pluck('id') as $id) {
            // Taken in one statement, so two schedulers never publish (and post) the same book twice
            if (Book::whereKey($id)->where('status', 'draft')->whereNotNull('scheduled_at')->update(['scheduled_at' => null])) {
                BookResource::approveBook(Book::find($id), notify: false);
                $n++;
            }
        }

        return $n;
    }

    // ── Changes by hand ─────────────────────────────────────────────────

    public function editChapter(BookProject $p, int $position, string $title, string $content): void
    {
        $p->chapters()->where('position', $position)->firstOrFail()->update(['title' => $title, 'content' => trim($content)]);
        // New words: read and compared again before the book is rebuilt
        $p->update(['repair' => null, 'audit' => null, 'originality' => null, 'output' => null, 'checks' => null]);
    }

    /**
     * Repairs what the named checks found, then reads, builds and checks the book again.
     *
     * @param  string[]  $keys
     */
    public function fix(BookProject $p, array $keys): void
    {
        $repair = ['title' => [], 'problems' => [], 'repeats' => false, 'overlap' => false, 'round' => 0];
        $images = $p->images ?? [];
        $originality = $p->originality;
        foreach ($p->checks ?? [] as $c) {
            if (! in_array($c['key'], $keys, true) || ! BookQualityService::fixLabel($c)) {
                continue;
            }
            switch ($c['key']) {
                case 'repetition':
                    $repair['repeats'] = true;
                    break;
                case 'different':
                    $repair['overlap'] = true;
                    if ($old = $this->history->titleTaken($p->displayTitle(), $p)) {
                        $repair['title'][] = $old;
                    }
                    if ($this->history->coverTwin($p)) {
                        unset($images['cover'], $images['reference']);
                    }
                    break;
                case 'originality':
                    $c['level'] === 'warn' ? $repair['title'] = array_column($originality['titles'], 'title')
                        : array_push($repair['problems'], ...array_map(fn ($m) => 'Chapter text that also stands on the web, write it anew: "'.$originality['passages'][$m['passage'] - 1].'"', $originality['matches']));
                    $originality = null;
                    break;
                case 'pictures':
                    $images = $this->withoutFailed($images);
                    break;
                case 'length':
                    $l = BookCatalog::LENGTHS[$p->word_target];
                    $n = $p->wordCount();
                    $repair['problems'][] = $n < $l['min']
                        ? "The book has {$n} words and needs at least {$l['min']}. Deepen the thinnest chapters with new examples, steps or scenes: quote the sentence after which the new text belongs, and give that sentence and the new paragraphs as replacement."
                        : "The book has {$n} words and may have at most {$l['max']}. Cut what adds least: quote whole paragraphs and return an empty replacement.";
                    break;
                case 'leftovers':
                    foreach ($p->chapters as $chapter) {
                        if (trim((string) $chapter->content) === '') {
                            $chapter->update(['content' => null]); // written again
                        }
                    }
                    // no break: the other places are corrected like any problem
                case 'consistency':
                case 'sources':
                    array_push($repair['problems'], ...array_map(fn ($i) => "{$c['label']}: {$i}", $c['items']));
                    break;
            }
        }

        $data = ['images' => $images, 'originality' => $originality, 'output' => null, 'checks' => null];
        $text = $repair['problems'] || $repair['repeats'] || $repair['overlap'];
        if ($text || $repair['title']) {
            $data['repair'] = $repair;
        }
        if ($text) {
            // Changed words are read again; earlier corrections stay on record
            $data += ['audit' => ['rounds' => 0, 'done' => false, 'issues' => array_values(array_filter($p->audit['issues'] ?? [], fn ($i) => $i['fixed']))]];
        }
        $p->update($data);
        $this->start($p);
    }

    private function withoutFailed(array $images): array
    {
        if (($images['cover'] ?? '') !== 'kie') {
            unset($images['cover'], $images['reference']);
        }
        $images['art'] = array_filter($images['art'] ?? [], fn ($s) => $s === 'kie');

        return $images;
    }

    /**
     * @param  string  $what  cover | missing | some | all
     * @param  int[]  $positions  chapters whose illustration is drawn again, for "some"
     */
    public function redraw(BookProject $p, string $what, string $style = 'auto', array $positions = []): void
    {
        $images = $p->images ?? [];
        $design = $p->design;
        if ($what === 'missing') {
            $images = $this->withoutFailed($images);
        } elseif ($what === 'some') {
            // The old file stays until the new picture is there, so a failure never leaves a hole in the book
            $images['art'] = array_diff_key($images['art'] ?? [], array_flip($positions));
        } else {
            unset($images['cover'], $images['reference']);
            $design['cover_style'] = $style;
            if ($what === 'all') {
                unset($images['art']);
            }
        }
        $p->update(['images' => $images, 'design' => $design, 'output' => null, 'checks' => null]);
        $this->start($p);
    }

    /** One illustration again, with the scene as the user now describes it. */
    public function redrawIllustration(BookProject $p, int $position, string $scene): void
    {
        $c = $p->chapters->firstWhere('position', $position);
        $c->update(['brief' => ['illustration_prompt' => trim($scene)] + $c->brief]);
        $this->redraw($p, 'some', positions: [$position]);
    }
}
