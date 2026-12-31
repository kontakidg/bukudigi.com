<?php

namespace App\Services;

use App\Models\BookProject;
use App\Models\BookProjectChapter;
use App\Models\Category;
use App\Models\Setting;
use App\Support\BookCatalog;
use App\Support\BookMarkup;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/** Every question the Book Generator asks Claude: topics, research, plan, chapters, checks, shop text. */
class BookWriterService
{
    public function __construct(private AnthropicService $ai, private BookHistoryService $history) {}

    public function model(): string
    {
        $model = (string) Setting::get('book_ai_model');

        return isset(BookCatalog::MODELS[$model]) ? $model : array_key_first(BookCatalog::MODELS);
    }

    /**
     * Three topics backed by what people searched, bought and discussed in the last six months.
     *
     * @return array<int,array{title:string,idea:string,audience:string,why:string,sources:array}>
     */
    public function topicIdeas(string $type, string $language, string $hint = ''): array
    {
        $t = BookCatalog::type($type);
        $from = now()->subMonths(6)->format('j F Y');
        $today = now()->format('j F Y');

        $r = $this->ai->message([
            'model' => $this->model(),
            'effort' => 'medium',
            'searches' => 8,
            'system' => 'You are an acquisitions editor for bukudigi.com, an Indonesian online e-book store. You find book topics with proven, current demand. You only report trends you found on the web in this conversation, with the page that shows it.',
            'content' => "Today is {$today}. Search the web for what has been trending between {$from} and {$today} in this kind of book: {$t['label']} (".BookCatalog::MAIN[$t['main']]['label'].").\n"
                ."Look at bestseller and new-release lists, publishing news, reader communities and search-trend reports. Ignore pages older than {$from}.\n"
                .($language === 'id' ? "The readers are in Indonesia: prefer trends seen in Indonesia, in Indonesian and international sources.\n" : '')
                .($hint !== '' ? "The author is already thinking about: \"{$hint}\". Stay close to that.\n" : '')
                ."\nThen propose exactly 3 clearly different book ideas that ride a trend you found. Each must be an original concept: not a sequel, imitation or summary of an existing book, no real people as subjects, no trademarked characters or brands. For a retelling, use only a traditional tale in the public domain.\n\n"
                ."title: a working title. idea: 2 to 4 sentences the author can use directly as a writing brief. audience: who buys it. why: the trend in one or two sentences, with the time it was seen. sources: 1 to 3 pages from your searches that show the trend.\n"
                .'Write title, idea, audience and why in '.BookCatalog::LANGUAGES[$language].'.',
            'schema' => $this->object([
                'ideas' => $this->list($this->object([
                    'title' => 'string', 'idea' => 'string', 'audience' => 'string', 'why' => 'string',
                    'sources' => $this->list($this->object(['title' => 'string', 'url' => 'string', 'date' => 'string'])),
                ])),
            ]),
        ]);

        return array_slice(array_map(function ($idea) use ($r) {
            $idea['sources'] = $this->realSources($idea['sources'], $r['urls']);

            return $idea;
        }, $r['json']['ideas']), 0, 3);
    }

    /** Facts with sources for non-fiction; the traditional tale and its status for a retelling. */
    public function research(BookProject $p): array
    {
        $retelling = $p->content_type === 'retelling';
        $used = $this->history->related($p)->flatMap(fn ($o) => array_column($o->research['sources'] ?? [], 'title'))->unique()->take(40)->implode('; ');
        $r = $this->ask($p, [
            'effort' => 'medium',
            'searches' => 8,
            'system' => 'You are a careful research editor. You only write down what a page you found actually says. You never invent a number, a study or a source.',
            'content' => 'Today is '.now()->format('j F Y').". Research for a book.\nKind: {$p->type()['label']}\nTopic and brief: {$p->topic}\n\n"
                .($retelling
                    ? 'Find the traditional tale this is based on: its oldest known written versions, origin, core plot and traditional names, and whether it is in the public domain. Note which well-known elements come from modern films or novels and must be avoided. Put each point in facts.'
                    : 'Find 10 to 15 solid, checkable facts that this book needs: definitions, figures, dates, proven methods, common mistakes, opposing findings. Prefer primary and official sources, and recent ones for anything that changes. Include a few sets of comparable figures (3 to 7 values each, same unit, same source) that would make a useful chart, in datasets. Leave datasets empty if you find none.')
                .($used !== '' ? "\nEarlier books on this topic already used these pages: {$used}. Look for other facts and other figures, and return to these pages only for something the book cannot do without." : '')
                ."\nfact: the finding in your own words, never copied sentences.",
            'schema' => $this->object([
                'facts' => $this->list($this->object(['fact' => 'string', 'source_title' => 'string', 'publisher' => 'string', 'year' => 'string', 'url' => 'string'])),
                'datasets' => $this->list($this->object([
                    'title' => 'string', 'unit' => 'string', 'url' => 'string', 'source_title' => 'string', 'publisher' => 'string', 'year' => 'string',
                    'items' => $this->list($this->object(['label' => 'string', 'value' => 'number'])),
                ])),
            ]),
        ]);

        // Number the sources S1, S2 ... once per page, and drop anything not seen in the search results
        $sources = [];
        $number = function (array $row) use (&$sources, $r) {
            if (! $this->realSources([$row], $r['urls'])) {
                return null;
            }
            foreach ($sources as $id => $s) {
                if ($s['url'] === $row['url']) {
                    return $id;
                }
            }
            $id = 'S'.(count($sources) + 1);
            $sources[$id] = ['title' => $row['source_title'], 'publisher' => $row['publisher'], 'year' => $row['year'], 'url' => $row['url']];

            return $id;
        };

        $facts = $datasets = [];
        foreach ($r['json']['facts'] as $f) {
            if ($id = $number($f)) {
                $facts[] = ['source' => $id, 'fact' => $f['fact']];
            }
        }
        foreach ($r['json']['datasets'] as $d) {
            if (count($d['items']) >= 2 && $id = $number($d)) {
                $datasets[] = ['source' => $id, 'title' => $d['title'], 'unit' => $d['unit'], 'items' => $d['items']];
            }
        }

        return compact('facts', 'datasets', 'sources');
    }

    /** Title, book bible and chapter outline. */
    public function plan(BookProject $p): array
    {
        $t = $p->type();
        $length = BookCatalog::LENGTHS[$p->word_target];
        $count = $length[$p->isKids() ? 'kids' : 'chapters'];
        $frame = ($t['open'] ? 1 : 0) + ($t['close'] ? 1 : 0);
        $categories = $this->storeCategories($t['store']);

        $kinds = $t['open'] || $t['close']
            ? "Start with one item of kind introduction and finish with one of kind conclusion; the {$count} between them are kind chapter."
            : 'All of kind chapter; the last one ends the book.';

        $related = $this->history->related($p);
        $earlier = $this->history->describe($related);
        $titles = $this->history->titles($p)->take(300);
        $covers = $related->map(fn ($o) => '- '.Str::limit($o->plan['cover_prompt'] ?? '', 300).' Colours '.implode(', ', $o->plan['palette'] ?? []))->implode("\n");

        $request = [
            'effort' => 'high',
            'max_tokens' => 24000,
            'system' => $this->editorRules($p),
            'content' => "Plan this book.\nKind: {$t['label']}. {$t['guide']}\nTopic and brief from the author: {$p->topic}\n"
                .($p->title ? "Title chosen by the author, keep it exactly: {$p->title}\nIf it has a part after a colon, that part is the subtitle.\n" : '')
                ."Length: about {$length['words']} words in total.\n"
                ."Outline: exactly ".($count + $frame)." items. {$kinds} ".($p->isKids() ? "Each is one ".($count > 11 && $length['words'] < 4000 ? 'scene of the picture book, with one clear picture.' : 'short chapter.') : '')."\n"
                .$this->researchText($p)
                .($titles->isNotEmpty() ? "\n# Titles already in use\nThe new title must differ clearly from all of these, also in the part before a colon:\n- ".$titles->implode("\n- ")."\n" : '')
                .($earlier !== '' ? "\n# Earlier books on a similar topic\n{$earlier}\nThe reader may own these. Even if the brief is the same, plan a different book: another angle and structure, other chapter titles, examples, exercises and advice; in fiction another plot, setting, conflict, ending and other characters with other names.\n# Their covers\n{$covers}\nGive this cover another main subject, viewpoint and composition, and choose clearly different colours.\n" : '')
                ."\nFields:\n"
                ."- title, subtitle: original and specific. Do not reuse the title of a known book. The title holds no colon and no subtitle, and the subtitle repeats nothing of the title. Subtitle may be empty for fiction.\n"
                ."- premise: the book in 2 or 3 sentences. audience, tone, setting, point_of_view (with tense).\n"
                ."- characters: everyone who appears more than once, with fixed facts (age, looks, clothing, voice, relations). Empty for non-fiction.\n"
                ."- rules: facts that must stay the same in every chapter: timeline with days or dates, places, objects, how things work, exact terms and spellings, the promise to the reader.\n"
                ."- palette: three hex colours that fit the book: primary (dark enough for text on white), accent (lively), paper (very light tint).\n"
                ."- visual_style: one sentence, in English, describing medium, light and mood for all pictures. Never name a living artist, studio, brand or existing character.\n"
                ."- cover_prompt: in English, one strong focal image for the cover, with a calm area in the upper third for the title. No text in the picture.\n"
                ."- store_category: the best fit.\n"
                ."- chapters: title without the word chapter or a number; summary of what happens or is taught and how it links to the one before; points to cover; illustration_prompt in English showing one moment or idea of this chapter, repeating the looks of any character in it.",
            'schema' => $this->object([
                'title' => 'string', 'subtitle' => 'string', 'premise' => 'string', 'audience' => 'string', 'tone' => 'string',
                'setting' => 'string', 'point_of_view' => 'string',
                'characters' => $this->list($this->object(['name' => 'string', 'role' => 'string', 'details' => 'string'])),
                'rules' => $this->list('string'),
                'palette' => $this->object(['primary' => 'string', 'accent' => 'string', 'paper' => 'string']),
                'visual_style' => 'string', 'cover_prompt' => 'string',
                'store_category' => ['type' => 'string', 'enum' => array_values($categories)],
                'chapters' => $this->list($this->object([
                    'kind' => ['type' => 'string', 'enum' => $frame ? ['introduction', 'chapter', 'conclusion'] : ['chapter']],
                    'title' => 'string', 'summary' => 'string', 'points' => $this->list('string'), 'illustration_prompt' => 'string',
                ])),
            ]),
        ];
        $plan = $this->ask($p, $request)['json'];

        $shared = $this->history->sharedChapters($plan['chapters'], $related);
        if (count($shared) >= max(2, count($plan['chapters']) / 4)) {
            $request['content'] .= "\n\nAn outline you made before was refused because earlier books already have these chapters: ".implode('; ', $shared).'. Plan something else.';
            $plan = $this->ask($p, $request)['json'];
        }

        if (count($plan['chapters']) < 3) {
            throw new RuntimeException('Kerangka buku terlalu pendek. Tekan Lanjutkan untuk menyusun ulang.');
        }
        $plan['title'] = Str::limit(trim($p->title ?: BookMarkup::strip($plan['title'])), 200, '');
        if (! $p->title) {
            $plan = $this->freshTitle($p, $plan, array_column($plan['chapters'], 'title'));
        }
        $plan['earlier_books'] = $earlier;
        $plan['store_category_id'] = array_search($plan['store_category'], $categories, true) ?: null;

        return $plan;
    }

    /** Asks for another title until it is one that no earlier book has. */
    private function freshTitle(BookProject $p, array $plan, array $chapters, array $refused = []): array
    {
        for ($try = 0; ; $try++) {
            if ($old = $this->history->titleTaken($plan['title'], $p)) {
                $refused[] = "{$plan['title']} (too close to \"{$old}\")";
            } elseif ($try || ! $refused) {
                return $plan;
            }
            if ($try === 3) {
                throw new RuntimeException('Belum ditemukan judul baru untuk ide ini. Mulai lagi dengan judul Anda sendiri.');
            }
            $r = $this->ask($p, [
                'effort' => 'low',
                'system' => $this->editorRules($p),
                'content' => "A book needs a new title.\nPremise: {$plan['premise']}\nAudience: {$plan['audience']}\nTone: {$plan['tone']}\nChapters: ".implode('; ', $chapters)
                    ."\n\nRefused: ".implode('; ', $refused)."\nTitles already in use:\n- ".$this->history->titles($p)->take(300)->implode("\n- ")
                    ."\n\nGive an original, specific title built on other words and another image than all of these, and a subtitle (may be empty for fiction). The title holds no colon and no subtitle.",
                'schema' => $this->object(['new_title' => 'string', 'subtitle' => 'string']),
            ])['json'];
            $plan['title'] = Str::limit(trim(BookMarkup::strip($r['new_title'])), 200, '');
            $plan['subtitle'] = $r['subtitle'];
        }
    }

    /** The plan with another title, because the present one is taken in our shop or elsewhere. */
    public function retitle(BookProject $p, array $reasons): array
    {
        return $this->freshTitle($p, $p->plan, $p->chapters->pluck('title')->all(), ["{$p->fullTitle()} (already used: ".implode(', ', $reasons).')']);
    }

    /**
     * What this book's cover shows, thought up for the chosen style.
     *
     * @return array{idea:string,emphasis:string}
     */
    public function coverConcept(BookProject $p, string $style, string $medium): array
    {
        $s = BookCatalog::COVER_STYLES[$style];
        $plan = $p->plan;
        try {
            return $this->ask($p, [
                'effort' => 'medium',
                'system' => 'You are an award-winning book cover designer. Your covers stop people who scroll: one surprising, meaningful idea, never a stock-photo cliché.',
                'content' => "Title: {$p->fullTitle()}\nKind: {$p->type()['label']}\nPremise: {$plan['premise']}\nAudience: {$plan['audience']}\nTone: {$plan['tone']}\nSetting: {$plan['setting']}\n"
                    .($plan['characters'] ? 'Characters: '.implode('; ', array_map(fn ($c) => "{$c['name']}: {$c['details']}", $plan['characters']))."\n" : '')
                    ."Style: {$s['label']}. {$medium}. Composition: {$s['compose']}\n\n"
                    ."These covers exist already. Use another main subject, metaphor and scene than any of them:\n- ".implode("\n- ", $this->history->coverIdeas($p))
                    ."\n\nThink of five very different ideas: a visual metaphor, an impossible scale, an ordinary object doing something extraordinary, a scene caught at its most telling moment, two images fused into one. Drop the obvious ones and keep the most original that still tells a buyer at a glance what the book is about"
                    .($p->isKids() ? ' and delights a child' : '').".\n"
                    ."idea: 2 to 4 sentences in English for an illustrator: subject, action, viewpoint, light, mood, telling details. Readable at thumbnail size, so one clear focal point. No text, letters, signs, book covers or logos in the picture, no real people, no existing characters.\n"
                    .'emphasis: the one or two words of the title that carry its meaning, copied exactly. They get a second colour.',
                'schema' => $this->object(['idea' => 'string', 'emphasis' => 'string']),
            ])['json'];
        } catch (RuntimeException $e) {
            // The plan holds a simpler idea; a cover is not worth stopping the book for
            Log::warning('[BookWriter] No cover concept', ['project' => $p->id, 'error' => $e->getMessage()]);

            return ['idea' => $plan['cover_prompt'], 'emphasis' => ''];
        }
    }

    /**
     * One chapter, written with every earlier chapter in view.
     *
     * @param  string[]  $avoid  passages that came out the same as in an earlier book
     */
    public function chapter(BookProject $p, BookProjectChapter $c, array $avoid = []): string
    {
        $words = $this->chapterWords($p, $c);
        $content = [];
        foreach ($p->chapters->where('position', '<', $c->position) as $done) {
            $content[] = ['type' => 'text', 'text' => "<chapter number=\"{$done->position}\" title=\"{$done->title}\">\n{$done->content}\n</chapter>"];
        }
        if ($content) {
            // Everything up to here is identical in the next request, so it is read from cache
            $content[count($content) - 1]['cache_control'] = ['type' => 'ephemeral'];
        }

        $last = $c->position === $p->chapters->max('position');
        $content[] = ['type' => 'text', 'text' => "Write item {$c->position}: \"{$c->title}\" ({$c->kind}).\n"
            ."What it must do: {$c->brief['summary']}\nCover: ".implode('; ', $c->brief['points'])."\n"
            ."Length: {$words} words, give or take ten percent.\n"
            .($last ? "This is the last one: close every open thread.\n" : "Later chapters follow, so do not wrap up the whole book here.\n")
            .($avoid ? "A first version repeated passages of an earlier book. Use other examples, scenes and wording, and none of these: \"".implode('"; "', $avoid)."\"\n" : '')
            .'Return only the text of this chapter, without its title.'];

        $model = (string) Setting::get('book_write_model');
        $model = isset(BookCatalog::WRITE_MODELS[$model]) ? $model : array_key_first(BookCatalog::WRITE_MODELS);
        $request = ['model' => $model, 'effort' => 'medium', 'system' => $this->bible($p)];
        $text = $this->cleanChapter($this->ask($p, $request + ['content' => $content])['text'], $c->title);

        // Clearly short of the length that was asked for: one more try with the draft in view
        if (BookMarkup::wordCount($text) < $words * 0.7) {
            $content[] = ['type' => 'text', 'text' => "<draft>\n{$text}\n</draft>\nThe draft has only ".BookMarkup::wordCount($text)." words. Write it again in full at {$words} words by deepening scenes, examples and steps. No filler and no repetition."];
            $longer = $this->cleanChapter($this->ask($p, $request + ['content' => $content])['text'], $c->title);
            $text = BookMarkup::wordCount($longer) > BookMarkup::wordCount($text) ? $longer : $text;
        }

        return $text;
    }

    /** Reads the whole manuscript against the book bible. Quotes are exact so fixes can be applied by code. */
    public function audit(BookProject $p): array
    {
        return $this->ask($p, [
            'effort' => 'high',
            'max_tokens' => 24000,
            'system' => $this->bible($p),
            'content' => $this->manuscript($p)."\n\nYou are now the continuity editor. Read the whole manuscript against the plan and against itself. Report only real problems:\n"
                ."- characters: name, age, looks, knowledge, relations or voice that change without reason\n"
                ."- timeline, setting, objects, mood: contradictions between chapters\n"
                ."- topic: parts that leave the subject or the promise of the title\n"
                ."- terms: the same thing under different names, or numbers that disagree\n"
                ."- repetition: the same scene, example, advice or phrase used again, or one taken from the earlier books listed above\n"
                ."- facts: claims that contradict the numbered sources, or precise figures, studies and quotations with no source\n"
                ."- rights: text, characters, lyrics, quotations or brands that belong to someone else\n"
                ."- safety: advice that could hurt a reader, or content wrong for the audience\n\n"
                ."severity: critical if a reader would notice it as an error or it could cause legal or real harm, otherwise minor.\n"
                ."quote: the shortest passage that holds the problem, copied character for character from one paragraph of that chapter, markers included.\n"
                .'replacement: what should stand there instead, same language and style, ready to print. An empty replacement deletes the quote. Return an empty list if the manuscript is clean.',
            'schema' => $this->object([
                'issues' => $this->list($this->object([
                    'chapter' => 'integer',
                    'type' => ['type' => 'string', 'enum' => ['characters', 'timeline', 'setting', 'mood', 'topic', 'terms', 'repetition', 'facts', 'rights', 'safety']],
                    'severity' => ['type' => 'string', 'enum' => ['critical', 'minor']],
                    'problem' => 'string', 'quote' => 'string', 'replacement' => 'string',
                ])),
            ]),
        ])['json']['issues'];
    }

    /**
     * Corrections for problems the final checks found.
     *
     * @param  string[]  $problems
     * @return array<int,array{chapter:int,quote:string,replacement:string}>
     */
    public function repair(BookProject $p, array $problems): array
    {
        return $this->ask($p, [
            'effort' => 'medium',
            'max_tokens' => 32000,
            'system' => $this->bible($p),
            'content' => $this->manuscript($p)."\n\nThe final checks of this manuscript found these problems. The passages are shown in lower case without punctuation:\n- ".implode("\n- ", $problems)
                ."\n\nCorrect every one of them with as little change as possible.\n"
                ."- A repeated passage stays in one place, where it fits best. Everywhere else say it freshly and briefly in other words, or cut it. An exercise keeps its steps, but its instructions are worded for that chapter alone.\n"
                ."- A safety notice stays complete once. Elsewhere keep one short sentence that sends the reader to that place or to the right help, worded differently in each chapter. Never remove the only warning a chapter has.\n"
                ."- Keep facts, source numbers, names, tone and the marks of the format. Add no new claims.\n\n"
                ."quote: the whole sentence or sentences to replace, copied character for character from one paragraph or list item of that chapter, markers included, and found only once in it.\n"
                .'replacement: what stands there instead, in the language of the book, ready to print. An empty replacement deletes the quote.',
            'schema' => $this->object([
                'edits' => $this->list($this->object(['chapter' => 'integer', 'quote' => 'string', 'replacement' => 'string'])),
            ]),
        ])['json']['edits'];
    }

    /** Searches the web for telling sentences and for the title. */
    public function originality(BookProject $p, array $passages): array
    {
        $list = '';
        foreach ($passages as $i => $s) {
            $list .= ($i + 1).". {$s}\n";
        }
        $title = $p->fullTitle();

        $r = $this->ask($p, [
            'model' => BookCatalog::CHECK_MODEL,
            'effort' => 'medium',
            'searches' => 15,
            'system' => 'You check manuscripts for plagiarism before publication. You report only matches you saw in a search result in this conversation, with its address. Finding nothing is a normal result.',
            'content' => "Book title: \"{$title}\" by {$p->authorName()}\n\nPassages from the manuscript:\n{$list}\n"
                ."1. Search the title in quotation marks. List existing books with the same or a confusingly similar title.\n"
                ."2. Search the most distinctive part of each passage in quotation marks. List passages that also appear elsewhere.\n"
                ."similarity: identical (same words), close (same sentence lightly changed) or common (an ordinary phrase anyone would write).",
            'schema' => $this->object([
                'titles' => $this->list($this->object(['title' => 'string', 'author' => 'string', 'url' => 'string'])),
                'matches' => $this->list($this->object([
                    'passage' => 'integer', 'url' => 'string', 'note' => 'string',
                    'similarity' => ['type' => 'string', 'enum' => ['identical', 'close', 'common']],
                ])),
            ]),
        ]);

        return [
            'searches' => $r['usage']['searches'],
            'passages' => $passages,
            'titles' => $this->realSources($r['json']['titles'], $r['urls']),
            'matches' => array_values(array_filter(
                $this->realSources($r['json']['matches'], $r['urls']),
                fn ($m) => $m['similarity'] !== 'common' && isset($passages[$m['passage'] - 1])
            )),
        ];
    }

    /** Shop description, back cover, tags and glossary, written from the finished text. */
    public function metadata(BookProject $p): array
    {
        $language = BookCatalog::LANGUAGES[$p->language];

        return $this->ask($p, [
            'effort' => 'low',
            'system' => $this->bible($p),
            'content' => $this->manuscript($p)."\n\nThe manuscript is final. Write in {$language}:\n"
                ."- description: 120 to 200 words for the shop page, plain text in short paragraphs. Say what the book gives the reader. No claims about reviews, sales, awards or the author, and no ending given away.\n"
                ."- meta_title: page title for Google, at most 60 characters, the book title (shortened if needed) with the main search phrase.\n"
                ."- meta_description: 120 to 155 characters for Google, one or two plain sentences on what the reader gets, same rules.\n"
                ."- back_cover: 60 to 90 words for the back cover, same rules.\n"
                ."- tags: 5 to 7 search terms of one to three words, no brand or author names.\n"
                .($p->type()['glossary'] ? "- glossary: 8 to 15 terms the book really uses, each explained in one sentence, in alphabetical order.\n" : "- glossary: an empty list.\n"),
            'schema' => $this->object([
                'description' => 'string', 'meta_title' => 'string', 'meta_description' => 'string', 'back_cover' => 'string', 'tags' => $this->list('string'),
                'glossary' => $this->list($this->object(['term' => 'string', 'meaning' => 'string'])),
            ]),
        ])['json'];
    }

    public function chapterWords(BookProject $p, BookProjectChapter $c): int
    {
        $total = BookCatalog::LENGTHS[$p->word_target]['words'];
        // Introduction and conclusion get half the space of a chapter
        $weight = fn ($x) => $x->kind === 'chapter' ? 2 : 1;

        return (int) round($total * $weight($c) / $p->chapters->sum($weight));
    }

    // ── shared prompt parts ─────────────────────────────────────────────

    private function editorRules(BookProject $p): string
    {
        $language = BookCatalog::LANGUAGES[$p->language];

        return "You write complete, publishable books for bukudigi.com, an Indonesian online e-book store. Language of the book: {$language}.\n\n"
            ."Rules for every book:\n"
            ."- Original work only. Never copy or closely paraphrase existing books, articles, films, songs or poems. No lyrics. No characters, worlds or brands that belong to someone else. No quotations put in the mouth of real people.\n"
            ."- Never invent facts, studies, statistics, testimonials or credentials. In non-fiction, made-up people in examples are introduced as examples.\n"
            ."- Natural, specific prose with varied sentences. Avoid stock phrases, summaries of what was just said, and lists where a paragraph reads better.\n"
            ."- Content suits the audience. No sexual content, no hate, no instructions that could hurt someone.";
    }

    /** Stable text at the front of every chapter request: identical bytes, so it is cached. */
    private function bible(BookProject $p): string
    {
        $plan = $p->plan;
        $t = $p->type();
        $s = $this->editorRules($p)."\n\n# This book\nTitle: {$p->fullTitle()}"
            ."\nKind: {$t['label']}. {$t['guide']}\nAuthor's brief: {$p->topic}\nPremise: {$plan['premise']}\nAudience: {$plan['audience']}\nTone: {$plan['tone']}\nSetting: {$plan['setting']}\nPoint of view: {$plan['point_of_view']}\n";
        if ($plan['characters']) {
            $s .= "\n# Characters\n";
            foreach ($plan['characters'] as $c) {
                $s .= "- {$c['name']} ({$c['role']}): {$c['details']}\n";
            }
        }
        $s .= "\n# Must stay the same throughout\n- ".implode("\n- ", $plan['rules'])."\n\n# Outline\n";
        foreach ($p->chapters as $c) {
            $s .= "{$c->position}. [{$c->kind}] {$c->title}: {$c->brief['summary']}\n";
        }
        // Kept with the plan, so the text stays the same while other books are being made
        if ($earlier = $plan['earlier_books'] ?? '') {
            $s .= "\n# Earlier books on a similar topic\nReaders may own these. Repeat none of their scenes, characters, examples, exercises, comparisons or wording.\n{$earlier}\n";
        }
        $s .= $this->researchText($p);

        $s .= "\n# Repeated parts\nA method, formula, fill-in line, disclaimer or safety notice stands in full once, where it is introduced. Later chapters point back to it in a few words of their own, worded differently each time. Never the same ten words twice in the book".($p->isKids() ? ', except a refrain that belongs to the story' : '').".\n";
        $s .= "\n# Format\nPlain paragraphs separated by a blank line. *italic* and **bold** sparingly. `***` alone on a line for a scene break.\n";
        if ($p->isFiction()) {
            return $s."No headings, lists or boxes in fiction. Dialogue in double quotation marks.";
        }

        return $s."## for sections (2 to 5 per chapter) and ### below them. - and 1. for lists.\n"
            ."Text boxes: a line ```tip, ```note, ```warning, ```exercise or ```summary, then the text, then a line ```.\n"
            ."Table, only where comparison needs it: ```table then {\"title\":\"\",\"columns\":[],\"rows\":[[]],\"source\":\"S1\"} then ```. At most 4 columns with short cells, because the page is narrow. With more to compare, turn the table round or use two tables.\n"
            ."Chart, where real figures tell the story: ```chart then {\"type\":\"pie|bar|line\",\"title\":\"\",\"unit\":\"%\",\"items\":[{\"label\":\"\",\"value\":0}],\"source\":\"S1\"} then ```. Pie only for parts of one whole, 3 to 6 slices; line only for time.\n"
            ."Figures in charts and tables come from the numbered sources. If a figure is only an example, set \"source\" to \"example\".\n"
            ."Put the source number, such as [S3], right after each claim taken from a source. Never write a source number that is not in the list.";
    }

    private function researchText(BookProject $p): string
    {
        $r = $p->research;
        if (empty($r['facts'])) {
            return '';
        }
        $s = "\n# Checked facts by source number\n";
        foreach ($r['facts'] as $f) {
            $s .= "[{$f['source']}] {$f['fact']}\n";
        }
        foreach ($r['datasets'] as $d) {
            $s .= "[{$d['source']}] Data, {$d['title']} ({$d['unit']}): ".implode('; ', array_map(fn ($i) => "{$i['label']} = {$i['value']}", $d['items']))."\n";
        }

        return $s;
    }

    private function manuscript(BookProject $p): string
    {
        return $p->chapters->map(fn ($c) => "<chapter number=\"{$c->position}\" title=\"{$c->title}\">\n{$c->content}\n</chapter>")->implode("\n");
    }

    private function cleanChapter(string $text, string $title): string
    {
        $text = trim(preg_replace('/^```(?:markdown|md)?\s*\n(.*)\n```$/s', '$1', trim($text)));
        // The builder prints the title itself
        $lines = explode("\n", $text, 2);
        $first = Str::slug(preg_replace('/^#+\s*|\*\*/', '', $lines[0]));
        if ($first !== '' && (str_starts_with($lines[0], '# ') || $first === Str::slug($title))) {
            $text = trim($lines[1] ?? '');
        }

        return $text;
    }

    /** @return array<int,string> id => name */
    private function storeCategories(string $parentSlug): array
    {
        $parent = Category::where('slug', $parentSlug)->first();
        $rows = Category::where('is_active', true)->where('parent_id', $parent?->id)->orderBy('sort_order')->pluck('name', 'id')->all();
        if ($parent && ! $rows) {
            $rows = [$parent->id => $parent->name];
        }

        return $rows ?: [0 => 'General'];
    }

    private function ask(BookProject $p, array $request): array
    {
        $model = $request['model'] ?? $this->model();
        $r = $this->ai->message(['model' => $model] + $request);

        $usage = $p->usage ?? [];
        [$in, $out, $read, $write] = BookCatalog::PRICES[$model];
        $u = $r['usage'];
        // Haiku costs five times as much once a prompt passes 100K tokens
        if (str_starts_with($model, 'claude-haiku') && $u['input'] + $u['cache_read'] + $u['cache_write'] > 100000) {
            [$in, $out, $read, $write] = [$in * 5, $out * 5, $read * 5, $write * 5];
        }
        $cost = ($u['input'] * $in + $u['output'] * $out + $u['cache_read'] * $read + $u['cache_write'] * $write) / 1e6 + $u['searches'] * 0.01;
        $step = explode(':', (string) $p->step)[0] ?: 'other';
        $usage['steps'][$step] = round(($usage['steps'][$step] ?? 0) + $cost, 4);
        $usage['tokens'] = ($usage['tokens'] ?? 0) + $u['input'] + $u['output'] + $u['cache_read'] + $u['cache_write'];
        $usage['searches'] = ($usage['searches'] ?? 0) + $u['searches'];
        $usage['usd'] = round(($usage['usd'] ?? 0) + $cost, 4);
        $p->update(['usage' => $usage]);

        return $r;
    }

    /** Keep only rows whose address really came back from the search. */
    private function realSources(array $rows, array $urls): array
    {
        $norm = fn ($u) => strtolower(rtrim(preg_replace('~^https?://(www\.)?|[?#].*$~i', '', (string) $u), '/'));
        $seen = array_flip(array_map($norm, $urls));

        return array_values(array_filter($rows, fn ($r) => preg_match('~^https?://~i', $r['url'] ?? '') && isset($seen[$norm($r['url'])])));
    }

    private function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => array_map(fn ($v) => is_string($v) ? ['type' => $v] : $v, $properties),
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    private function list(string|array $items): array
    {
        return ['type' => 'array', 'items' => is_string($items) ? ['type' => $items] : $items];
    }
}
