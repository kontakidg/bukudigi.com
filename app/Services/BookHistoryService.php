<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCoverStyle;
use App\Models\BookProject;
use App\Models\BookProjectChapter;
use App\Support\BookCatalog;
use App\Support\BookMarkup;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Knows every book made before, so that a new one gets its own title, text and
 * cover even when it starts from the same idea.
 */
class BookHistoryService
{
    /** This share of a text standing word for word in an earlier book is too much. */
    public const MAX_SHARED = 0.03;

    private const SHINGLE = 8;

    private function others(BookProject $p)
    {
        return BookProject::whereKeyNot($p->id ?? 0)->whereNotNull('plan');
    }

    public function count(BookProject $p): int
    {
        return $this->others($p)->count();
    }

    // ── Title ───────────────────────────────────────────────────────────

    /** @return Collection<int,string> titles of generated books and of everything in the shop, newest first */
    public function titles(?BookProject $p = null): Collection
    {
        return $this->others($p ?? new BookProject)->latest('id')->get(['id', 'title', 'plan'])->toBase()->map->displayTitle()
            ->concat(Book::when($p?->book_id, fn ($q, $id) => $q->whereKeyNot($id))->latest('id')->pluck('title'))
            ->unique()->values();
    }

    /** The earlier title that is the same or nearly the same, if there is one. */
    public function titleTaken(string $title, ?BookProject $p = null): ?string
    {
        $new = $this->titleParts($title);
        if ($new[0] === '') {
            return null;
        }

        return $this->titles($p)->first(function ($old) use ($new) {
            $old = $this->titleParts($old);
            foreach ([0, 1] as $i) { // whole title, then the part before the colon
                similar_text($new[$i], $old[$i], $percent);
                if ($old[$i] !== '' && $percent >= 88) {
                    return true;
                }
            }

            return false;
        });
    }

    /** @return array{string,string} */
    private function titleParts(string $title): array
    {
        $clean = fn ($s) => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s)));
        $main = $clean(preg_split('/:|\s[–—-]\s/u', $title)[0]);

        return [$clean($title), $main ?: $clean($title)];
    }

    // ── Plan ────────────────────────────────────────────────────────────

    /** Earlier books on a similar topic, closest first. */
    public function related(BookProject $p): Collection
    {
        $words = fn ($s) => array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY));
        $long = fn ($s) => array_filter($words($s), fn ($w) => mb_strlen($w) > 3);
        $mine = $long($p->topic);

        return $this->others($p)->with('chapters:id,book_project_id,position,kind,title,brief')->latest('id')->get()
            ->map(function ($o) use ($p, $mine, $long) {
                $theirs = $long($o->topic);
                $o->closeness = trim($o->topic) === trim($p->topic) ? 1
                    : count(array_intersect($mine, $theirs)) / max(1, count(array_unique([...$mine, ...$theirs])));

                return $o;
            })
            ->filter(fn ($o) => $o->closeness >= 0.12)->sortByDesc('closeness')->take(6)->values()->toBase();
    }

    /** What those books already contain, for the prompts. Empty when there is none. */
    public function describe(Collection $related): string
    {
        return $related->map(function ($o) {
            $plan = $o->plan;
            $names = implode(', ', array_column($plan['characters'] ?? [], 'name'));

            return "- \"{$o->displayTitle()}\". ".Str::limit($plan['premise'] ?? '', 400)
                .(($plan['setting'] ?? '') !== '' ? ' Setting: '.Str::limit($plan['setting'], 160).'.' : '').($names !== '' ? " Characters: {$names}." : '')
                ."\n  Chapters: ".$o->chapters->map(fn ($c) => $c->title.' ('.Str::limit($c->brief['summary'] ?? '', 140).')')->implode('; ');
        })->implode("\n");
    }

    /** Chapter titles of a new outline that an earlier related book already has. */
    public function sharedChapters(array $outline, Collection $related): array
    {
        $old = $related->flatMap(fn ($o) => $o->chapters->where('kind', 'chapter')->pluck('title'))->map(fn ($t) => $this->titleParts($t)[0])->flip();

        return array_values(array_filter(
            array_column(array_filter($outline, fn ($c) => $c['kind'] === 'chapter'), 'title'),
            fn ($t) => $old->has($this->titleParts($t)[0])
        ));
    }

    // ── Text ────────────────────────────────────────────────────────────

    /**
     * Compares word for word with every chapter of every other book.
     *
     * @return array{share:float,passages:array<int,array{text:string,project:int}>}
     */
    public function overlap(BookProject $p, string $text): array
    {
        $words = $this->words($text);
        $total = count($words);
        $places = [];
        for ($i = 0; $i <= $total - self::SHINGLE; $i++) {
            $places[implode(' ', array_slice($words, $i, self::SHINGLE))][] = $i;
        }

        $hit = [];
        if ($places) {
            // One chapter at a time: the whole library does not have to fit in memory
            foreach (BookProjectChapter::where('book_project_id', '!=', $p->id)->whereNotNull('content')->lazyById(50) as $c) {
                $theirs = $this->words($c->content);
                for ($i = 0, $n = count($theirs) - self::SHINGLE; $i <= $n; $i++) {
                    foreach ($places[implode(' ', array_slice($theirs, $i, self::SHINGLE))] ?? [] as $at) {
                        for ($k = $at; $k < $at + self::SHINGLE; $k++) {
                            $hit[$k] ??= $c->book_project_id;
                        }
                    }
                }
            }
        }

        ksort($hit);
        $passages = [];
        $last = -2;
        foreach ($hit as $k => $project) {
            if ($k !== $last + 1) {
                $passages[] = ['text' => '', 'project' => $project];
            }
            $passages[count($passages) - 1]['text'] .= ($k === $last + 1 ? ' ' : '').$words[$k];
            $last = $k;
        }
        usort($passages, fn ($a, $b) => strlen($b['text']) <=> strlen($a['text']));

        return ['share' => $total ? count($hit) / $total : 0.0, 'passages' => $passages];
    }

    private function words(string $text): array
    {
        preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}'’\-]*/u", mb_strtolower(BookMarkup::plain($text)), $m);

        return $m[0];
    }

    // ── Cover ───────────────────────────────────────────────────────────

    /** The chosen style, or for "auto" the one that has not been used for the longest time. */
    public function coverStyle(BookProject $p): string
    {
        $chosen = $p->design['cover_style'] ?? 'auto';
        if (isset(BookCatalog::COVER_STYLES[$chosen])) {
            return $chosen;
        }
        if ($saved = BookCoverStyle::fromChoice($chosen)) {
            return $saved->layout;
        }
        $used = $this->others($p)->latest('id')->pluck('images')->map(fn ($i) => $i['style'] ?? null)->filter()->values();
        if ($last = $p->images['style'] ?? null) {
            $used->prepend($last); // a redraw must not come back in the same clothes
        }
        // Books nobody has made yet start at different places in the list
        $age = fn ($s) => ($at = $used->search($s)) === false ? 1000 + crc32($p->id.$s) % 1000 : $at;

        return collect(BookCatalog::coverStylesFor($p->content_type))->sortByDesc($age)->first();
    }

    /** @return string[] what earlier covers show, this book's own last one included */
    public function coverIdeas(BookProject $p): array
    {
        return $this->others($p)->latest('id')->take(15)->get(['id', 'images', 'plan'])->prepend($p)
            ->map(fn ($o) => Str::limit($o->images['concept'] ?? $o->plan['cover_prompt'] ?? '', 260))->filter()->values()->all();
    }

    /** The earlier book whose cover shows nearly the same picture in nearly the same colours. */
    public function coverTwin(BookProject $p): ?BookProject
    {
        $mine = $this->picturePrint($p->path('cover-art.jpg'));
        if (! $mine) {
            return null;
        }
        foreach ($this->others($p)->latest('id')->get(['id', 'title', 'plan']) as $o) {
            $theirs = $this->picturePrint($o->path('cover-art.jpg'));
            if (! $theirs) {
                continue;
            }
            $shape = count(array_diff_assoc($mine['shape'], $theirs['shape']));
            $colour = array_sum(array_map(fn ($a, $b) => abs($a - $b), $mine['colour'], $theirs['colour'])) / count($mine['colour']);
            if ($shape <= 10 && $colour <= 28) {
                return $o;
            }
        }

        return null;
    }

    /** Light-dark pattern (64 marks) and colours of a cover picture, as painted. */
    private function picturePrint(string $file): ?array
    {
        $im = is_file($file) ? @imagecreatefromjpeg($file) : false;
        if (! $im) {
            return null;
        }
        [$w, $h] = [imagesx($im), imagesy($im)];
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $im, 0, 0, 0, 0, 9, 8, $w, $h);
        $shape = $colour = [];
        for ($y = 0; $y < 8; $y++) {
            $previous = null;
            for ($x = 0; $x < 9; $x++) {
                $c = imagecolorat($small, $x, $y);
                [$r, $g, $b] = [$c >> 16 & 255, $c >> 8 & 255, $c & 255];
                $light = 0.3 * $r + 0.59 * $g + 0.11 * $b;
                if ($previous !== null) {
                    $shape[] = $light > $previous + 1 ? '1' : '0';
                }
                $previous = $light;
                array_push($colour, $r, $g, $b);
            }
        }

        return compact('shape', 'colour');
    }
}
