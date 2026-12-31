<?php

namespace App\Support;

use App\Models\BookProject;

/**
 * The finished book as an ordered structure, read by both the PDF and the EPUB
 * builder so the two always hold the same parts, numbers and references.
 */
class BookDocument
{
    /** @var array<int,array{id:string,kind:string,title:string,label:string,position:int,blocks:array,art:?string}> */
    public array $sections = [];

    /** @var array<int,array{text:string,url:string}> numbered from 1 in order of first use */
    public array $references = [];

    /** @var string[] source numbers in the text that do not exist */
    public array $unknownSources = [];

    /** Picture books: scenes instead of chapters, and no contents page. */
    public bool $picture;

    /** Longer books get a half title and start their parts on a right-hand page. */
    public bool $formal;

    private array $numbers = [];

    public function __construct(public BookProject $project)
    {
        $this->picture = $project->isKids() && $project->word_target === 'micro';
        $this->formal = in_array($project->word_target, ['short', 'novella'], true) && ! $project->isKids();

        $n = 0;
        foreach ($project->chapters as $c) {
            $isChapter = $c->kind === 'chapter';
            $n += $isChapter ? 1 : 0;
            $art = $project->path("art-{$c->position}.jpg");
            $label = match (true) {
                $this->picture => '',
                $isChapter => $project->label('chapter').' '.$n,
                default => $project->label($c->kind),
            };
            $this->sections[] = [
                'id' => 'part-'.$c->position,
                'kind' => $c->kind,
                'title' => BookMarkup::typography($c->title),
                'label' => $label,
                'position' => $c->position,
                'blocks' => $this->cite(BookMarkup::parse((string) $c->content)),
                'art' => is_file($art) ? $art : null,
            ];
        }
    }

    public function hasContents(): bool
    {
        return ! $this->picture;
    }

    public function chapterCount(): int
    {
        return count(array_filter($this->sections, fn ($s) => $s['kind'] === 'chapter'));
    }

    /** How a section is listed in the contents. */
    public function entry(array $s): string
    {
        return $s['kind'] === 'chapter' && $s['label'] !== ''
            ? substr($s['label'], strrpos($s['label'], ' ') + 1).'. '.$s['title'] : $s['title'];
    }

    public function glossary(): array
    {
        return $this->project->metadata['glossary'] ?? [];
    }

    public function bio(): string
    {
        return trim((string) ($this->project->penName?->bio ?: $this->project->author?->bio));
    }

    /** @return string[] */
    public function copyright(): array
    {
        $p = $this->project;
        $l = fn ($k) => $p->label($k);

        return array_values(array_filter([
            '© '.date('Y').' '.$p->authorName(),
            $l('rights'),
            $p->isFiction() ? $l('fiction') : $l('advice'),
            $p->content_type === 'retelling' ? $l('retelling') : null,
            $l('ai'),
            $l('edition').', '.date('Y').'. bukudigi.com',
        ]));
    }

    public function sourceLine(string $source): string
    {
        $p = $this->project;
        if (preg_match('/^\[(\d+)\]$/', $source, $m)) {
            return $p->label('source').': '.$this->references[(int) $m[1]]['text'].' ['.$m[1].']';
        }

        return $p->label('example');
    }

    /** [S7] becomes [2]: numbered in the order the reader meets them. */
    private function cite(array $blocks): array
    {
        array_walk_recursive($blocks, function (&$v, $key) {
            if (! is_string($v)) {
                return;
            }
            if ($key === 'source' && preg_match('/^S\d+$/', $v)) {
                $v = "[$v]";
            }
            // "[S1, S2]" and "[S1][S2]" both occur
            $v = preg_replace_callback('/\s*\[(S\d+(?:\s*[,;]\s*S\d+)*)\]/', function ($m) use ($key) {
                $out = [];
                foreach (preg_split('/\s*[,;]\s*/', $m[1]) as $id) {
                    if ($n = $this->number($id)) {
                        $out[] = "[$n]";
                    }
                }

                return $out ? ($key === 'source' ? '' : ' ').implode('', $out) : '';
            }, $v);
            $v = $key === 'source' ? $v : ltrim($v);
        });

        return $blocks;
    }

    private function number(string $id): ?int
    {
        $s = $this->project->research['sources'][$id] ?? null;
        if (! $s) {
            $this->unknownSources[] = $id;

            return null;
        }
        if (! isset($this->numbers[$id])) {
            $this->numbers[$id] = count($this->numbers) + 1;
            $parts = array_filter([$s['publisher'], $s['title'], $s['year']], fn ($v) => trim((string) $v) !== '');
            $this->references[$this->numbers[$id]] = ['text' => implode('. ', $parts), 'url' => $s['url']];
        }

        return $this->numbers[$id];
    }
}
