<?php

namespace App\Services;

use App\Models\BookProject;
use App\Support\BookCatalog;
use App\Support\BookDocument;
use App\Support\BookMarkup;
use RuntimeException;
use TCPDF;
use TCPDF_FONTS;

/**
 * Sets a book as PDF: front cover, front matter, contents, chapters, back matter
 * and back cover in one file, on a KDP page size with every font embedded.
 *
 * The contents page comes before the chapters, so the book is laid out again
 * until the printed page numbers equal the real ones.
 */
class BookPdfBuilder
{
    private const LINE = 1.42;          // line height

    private const BOTTOM = 23;          // mm; the page number and the buyer's stamp sit below the text

    private const TOP = 21;

    private TCPDF $pdf;

    private BookProject $p;

    private BookDocument $doc;

    private float $w;

    private float $h;

    private float $m;

    private float $size;

    private string $body;

    private string $head;

    private string $primary;

    private string $accent;

    private string $tint;

    private int $bodyStart = 0;

    /** physical page => 'plain' (nothing), 'opener' (number only), 'text' (number and running head) */
    private array $pages = [];

    private array $entries = [];

    private array $charts = [];

    public function __construct(private BookArtService $art) {}

    /**
     * @return array{pages:int,body_start:int,toc:array,toc_pages:int[],reference_count:int}
     */
    public function build(BookDocument $doc, string $file): array
    {
        $this->doc = $doc;
        $this->p = $doc->project;
        $this->charts = [];
        $trim = BookCatalog::TRIMS[$this->p->design['trim']];
        [$this->w, $this->h, $this->m] = [$trim['w'], $trim['h'], $trim['margin']];
        $font = BookCatalog::FONTS[$this->p->design['font']];
        $this->size = $font['size'] * ($this->p->design['text_size'] === 'large' ? 1.16 : 1);
        $this->body = $font['body'];
        $this->head = str_replace('-', '', $font['heading']);
        $palette = $this->p->plan['palette'];
        $this->primary = BookArtService::deep($palette['primary']);
        $this->accent = $palette['accent'];
        $this->tint = BookArtService::mix($palette['paper'], '#ffffff', 0.35);

        $known = [];
        for ($pass = 0; $pass < 5; $pass++) {
            $tocPages = $this->layout($known);
            $now = array_column($this->entries, 'page');
            if ($now === $known) {
                break;
            }
            $known = $now;
        }
        if ($now !== $known) {
            throw new RuntimeException('The contents page did not settle on fixed page numbers.');
        }

        $total = $this->pdf->getNumPages(); // Output() clears the document
        $this->pdf->Output($file, 'F');

        return [
            'pages' => $total,
            'body_start' => $this->bodyStart,
            'toc' => $this->entries,
            'toc_pages' => $tocPages,
            'reference_count' => count($doc->references),
        ];
    }

    /** @return int[] physical pages holding the contents */
    private function layout(array $known): array
    {
        $this->open();
        $this->entries = $this->pages = $tocPages = [];
        $doc = $this->doc;

        $this->cover();
        $this->endpaper();
        if ($doc->formal) {
            $this->halfTitle();
        }
        $this->titlePage();
        $this->copyrightPage();
        if (trim((string) $this->p->dedication) !== '') {
            $this->dedicationPage();
        }
        if ($doc->hasContents()) {
            $this->recto();
            $first = $this->pdf->getNumPages() + 1;
            $links = $this->contentsPage($known);
            $tocPages = range($first, $this->pdf->getNumPages());
        }

        $this->recto();
        $this->bodyStart = $this->pdf->getNumPages() + 1;
        foreach ($doc->sections as $section) {
            $doc->picture ? $this->scene($section) : $this->chapter($section);
        }
        $this->backMatter();

        $this->furniture();
        $this->backCover();

        foreach ($links ?? [] as $i => $link) {
            if (isset($this->entries[$i])) {
                $this->pdf->setLink($link, $this->entries[$i]['y'], $this->entries[$i]['physical']);
            }
        }

        return $tocPages;
    }

    private function open(): void
    {
        $pdf = $this->pdf = new TCPDF('P', 'mm', [$this->w, $this->h], true, 'UTF-8', false);
        $pdf->setCreator('bukudigi.com');
        $pdf->setAuthor($this->p->authorName());
        $pdf->setTitle($this->p->displayTitle());
        $pdf->setSubject($this->p->subtitle());
        $pdf->setKeywords(implode(', ', $this->p->metadata['tags'] ?? []));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setMargins($this->m, self::TOP, $this->m, true);
        $pdf->setAutoPageBreak(true, self::BOTTOM);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellHeightRatio(self::LINE);
        $pdf->setImageScale(1);
        $pdf->setJPEGQuality(90);
        $pdf->setDisplayMode('fullpage', 'SinglePage', 'UseNone');
        $pdf->setLanguageArray(['a_meta_language' => $this->p->language]);
        $none = [['h' => 0, 'n' => 0], ['h' => 0, 'n' => 0]];
        $pdf->setHtmlVSpace(['div' => $none, 'p' => $none]);

        foreach (['' => '', 'B' => '-b', 'I' => '-i', 'BI' => '-bi'] as $style => $suffix) {
            $name = $this->body.$suffix;
            // Comic Neue comes without a bold italic here
            $pdf->AddFont($this->body, $style, $this->font(is_file(BookCatalog::fontFile($name)) ? $name : $this->body.'-b'));
        }
        $heading = BookCatalog::FONTS[$this->p->design['font']]['heading'];
        if ($heading !== $this->body.'-b') {
            $pdf->AddFont($this->head, '', $this->font($heading));
        }
        $this->text();
    }

    /** TCPDF needs its own version of each font; made once, kept in storage. */
    private function font(string $name): string
    {
        $dir = storage_path('app/book-fonts/');
        $file = $dir.str_replace('-', '', $name).'.php';
        if (! is_file($file)) {
            is_dir($dir) || mkdir($dir, 0775, true);
            if (! TCPDF_FONTS::addTTFfont(BookCatalog::fontFile($name), 'TrueTypeUnicode', '', 32, $dir) || ! is_file($file)) {
                throw new RuntimeException("Font {$name} could not be prepared.");
            }
        }

        return $file;
    }

    // ── Front matter ────────────────────────────────────────────────────

    private function page(string $kind): void
    {
        $this->pdf->AddPage();
        $this->pages[$this->pdf->getPage()] = $kind;
    }

    /** In longer books the next part starts on a right-hand (odd) page. */
    private function recto(): void
    {
        if ($this->doc->formal && $this->pdf->getNumPages() % 2 === 1) {
            $this->page('plain');
        }
    }

    private function cover(): void
    {
        $this->page('plain');
        $this->full($this->p->path('cover.jpg'));
        $this->pdf->Bookmark($this->p->label('cover'), 0, 0);
    }

    private function full(string $image): void
    {
        $this->pdf->setAutoPageBreak(false, 0);
        $this->pdf->Image($image, 0, 0, $this->w, $this->h, '', '', '', false, 300);
        $this->pdf->setAutoPageBreak(true, self::BOTTOM);
    }

    /** Coloured page behind the cover, in the cover's colours. */
    private function endpaper(): void
    {
        $this->page('plain');
        $pdf = $this->pdf;
        $pdf->Rect(0, 0, $this->w, $this->h, 'F', [], BookArtService::rgb($this->primary));
        $dot = BookArtService::rgb(BookArtService::mix($this->primary, BookArtService::light($this->accent), 0.32));
        for ($y = 9, $row = 0; $y < $this->h; $y += 9, $row++) {
            for ($x = $row % 2 ? 4.5 : 9; $x < $this->w; $x += 9) {
                $pdf->Circle($x, $y, 0.75, 0, 360, 'F', [], $dot);
            }
        }
        if ($this->p->isKids()) {
            $pdf->RoundedRect($this->m, $this->h * 0.36, $this->w - 2 * $this->m, 56, 6, '1111', 'F', [], [255, 255, 255]);
            $this->display(20, $this->primary);
            $pdf->setXY($this->m, $this->h * 0.36 + 10);
            $pdf->Cell(0, 10, $this->p->label('belongs'), 0, 0, 'C');
            $pdf->setLineStyle(['width' => 0.5, 'color' => BookArtService::rgb($this->accent)]);
            $pdf->Line($this->m + 18, $this->h * 0.36 + 42, $this->w - $this->m - 18, $this->h * 0.36 + 42);
        }
    }

    private function halfTitle(): void
    {
        $this->page('plain');
        $this->pdf->setY($this->h * 0.30);
        $this->display(20, $this->primary);
        $this->lines($this->p->displayTitle(), 'C', 1.25);
        $this->page('plain');
    }

    private function titlePage(): void
    {
        $this->page('plain');
        $this->pdf->Bookmark($this->p->label('title_page'), 0, 0);
        $this->pdf->setY($this->h * 0.20);
        $title = $this->p->displayTitle();
        $this->display(mb_strlen($title) > 45 ? 25 : 32, $this->primary);
        $this->lines($title, 'C', 1.2);
        $this->pdf->Ln(5);
        $this->ornament();
        $this->pdf->Ln(6);
        if ($this->p->subtitle() !== '') {
            $this->text('I', $this->size * 1.18, '#444444');
            $this->lines($this->p->subtitle(), 'C');
        }
        $this->pdf->setY($this->h * 0.76);
        $this->text('B', $this->size * 1.3, '#222222');
        $this->lines($this->p->authorName(), 'C');
    }

    private function copyrightPage(): void
    {
        $this->page('plain');
        $size = min(9, $this->size * 0.8);
        $this->text('', $size, '#333333');
        $text = implode("\n\n", $this->doc->copyright());
        $this->pdf->setY($this->h - self::BOTTOM - $this->pdf->getStringHeight($this->width(), $text) - 2);
        $this->pdf->MultiCell(0, 0, $text, 0, 'L');
    }

    private function dedicationPage(): void
    {
        $this->recto();
        $this->page('plain');
        $this->pdf->setY($this->h * 0.32);
        $this->text('I', $this->size * 1.15, '#333333');
        $this->lines($this->p->dedication, 'C');
    }

    /** @return int[] link per entry */
    private function contentsPage(array $known): array
    {
        $this->page('opener');
        $pdf = $this->pdf;
        $this->display(24, $this->primary);
        $this->lines($this->p->label('contents'), 'C');
        $pdf->Ln(2);
        $this->ornament();
        $pdf->Ln(8);

        $links = [];
        $col = 12;
        foreach ($this->plannedEntries() as $i => $title) {
            $this->text('', $this->size);
            $w = $this->width() - $col;
            $need = $pdf->getStringHeight($w, $title);
            $this->room($need + 1);
            $y = $pdf->GetY();
            $link = $links[$i] = $pdf->AddLink();
            $pdf->MultiCell($w, 0, $title, 0, 'L', false, 1, $this->m, $y);
            $end = $pdf->GetY();

            // Dots from the end of the last line to the number
            $line = $this->lineHeight();
            $last = $this->lastLineWidth($title, $w);
            $pdf->setLineStyle(['width' => 0.22, 'dash' => '0.3,1.5', 'color' => [150, 150, 150], 'cap' => 'round']);
            if ($last + 3 < $w) {
                $pdf->Line($this->m + $last + 2, $end - $line * 0.32, $this->m + $w + 2, $end - $line * 0.32);
            }
            $pdf->setLineStyle(['width' => 0.2, 'dash' => 0]);
            $this->text('B', $this->size, $this->primary);
            $pdf->setXY($this->m + $w, $end - $line);
            $pdf->Cell($col, $line, (string) ($known[$i] ?? ''), 0, 0, 'R');
            $pdf->Link($this->m, $y, $this->width(), $end - $y, $link);
            $pdf->setY($end + 1.6);
        }

        return $links;
    }

    /** @return string[] titles in the order the parts are printed */
    private function plannedEntries(): array
    {
        $doc = $this->doc;

        return [...array_map(fn ($s) => $doc->entry($s), $doc->sections), ...array_values(array_filter([
            $doc->glossary() ? $this->p->label('glossary') : null,
            $doc->references ? $this->p->label('references') : null,
            $doc->bio() !== '' ? $this->p->label('about') : null,
        ]))];
    }

    /** Remember where a part really landed. */
    private function mark(string $entry, string $heading): void
    {
        $physical = $this->pdf->getPage();
        $this->entries[] = [
            'title' => $entry, 'heading' => $heading, 'physical' => $physical,
            'page' => $physical - $this->bodyStart + 1, 'y' => 0,
        ];
        $this->pdf->Bookmark($entry, 0, 0);
    }

    // ── Body ────────────────────────────────────────────────────────────

    private function chapter(array $s): void
    {
        $this->page('opener');
        $pdf = $this->pdf;
        $this->mark($this->doc->entry($s), $s['title']);

        if ($s['art']) {
            $h = $this->width() * 0.62;
            $this->picture($s['art'], $this->m, self::TOP, $this->width(), $h);
            $pdf->setY(self::TOP + $h + 9);
        } else {
            $pdf->setY($this->h * 0.17);
        }

        // "Introduction" as label over the title "Introduction" would say it twice
        if (mb_strtolower($s['label']) !== mb_strtolower($s['title'])) {
            $this->text('B', 9.5, BookArtService::mix($this->primary, $this->accent, 0.35));
            $pdf->setFontSpacing(0.7);
            $this->lines(mb_strtoupper($s['label']), 'C');
            $pdf->setFontSpacing(0);
            $pdf->Ln(1.5);
        }
        $this->display(mb_strlen($s['title']) > 38 ? 20 : 25, $this->primary);
        $this->lines($s['title'], 'C', 1.2);
        $pdf->Ln(3);
        $this->ornament();
        $pdf->Ln($s['art'] ? 6 : 11);

        $this->blocks($s['blocks'], true);
    }

    /** Picture book: the picture fills the upper part of the page, the words stand below it. */
    private function scene(array $s): void
    {
        $this->page('opener');
        $this->mark($s['title'], $s['title']);
        $pdf = $this->pdf;
        if ($s['art']) {
            $h = ($this->w - 20) * 0.75;
            $this->picture($s['art'], 10, 10, $this->w - 20, $h);
            $pdf->setY($h + 16);
        } else {
            $pdf->setY(self::TOP + 6);
        }
        $this->display(21, $this->primary);
        $this->lines($s['title'], 'C', 1.2);
        $pdf->Ln(2.5);
        $this->blocks($s['blocks'], true);
    }

    private function blocks(array $blocks, bool $first = false): void
    {
        $fiction = $this->p->isFiction() && ! $this->p->isKids();
        $gap = $this->lineHeight();
        $indent = false;

        foreach ($blocks as $i => $b) {
            switch ($b['type']) {
                case 'p':
                    $this->text();
                    $this->paragraph($b['text'], $fiction && $indent ? 5.5 : 0, $fiction ? 'J' : 'L');
                    // Fiction runs on with indents; everything else has space between paragraphs
                    $this->pdf->Ln($fiction ? 0 : $gap * 0.5);
                    $indent = true;

                    continue 2;
                case 'h':
                    $this->heading($b);
                    break;
                case 'list':
                    $this->bullets($b);
                    break;
                case 'quote':
                    $this->quote($b['text']);
                    break;
                case 'break':
                    if ($i < count($blocks) - 1) {
                        $this->room($gap * 4);
                        $this->pdf->Ln($gap * 0.7);
                        $this->ornament();
                        $this->pdf->Ln($gap * 0.8);
                    }
                    break;
                case 'box':
                    $this->box($b);
                    break;
                case 'table':
                    $b['cards'] ? $this->cards($b) : $this->table($b);
                    break;
                case 'chart':
                    $this->chart($b);
                    break;
            }
            $indent = false;
        }
    }

    private function paragraph(string $text, float $indent = 0, string $align = 'L', float $x = 0, float $right = 0): void
    {
        $w = $this->width() - $x - $right;
        // Never leave the first line of a paragraph alone at the foot of a page
        $lines = $this->pdf->getNumLines(BookMarkup::strip($text), $w - 1);
        $this->room($this->lineHeight() * min(2, $lines));
        // Nor its last line alone at the top of the next: send two over
        $fit = (int) floor($this->space() / $this->lineHeight() + 0.01);
        if ($lines > 3 && $lines - $fit === 1) {
            $this->pdf->setAutoPageBreak(true, self::BOTTOM + $this->lineHeight());
        }
        $style = $indent ? ' style="text-indent:'.$indent.'mm"' : '';
        $this->pdf->writeHTMLCell($w, 0, $this->m + $x, $this->pdf->GetY(), "<div{$style}>".BookMarkup::html($text).'</div>', 0, 1, false, true, $align);
        $this->pdf->setAutoPageBreak(true, self::BOTTOM);
    }

    private function heading(array $b): void
    {
        $big = $b['level'] === 2;
        $line = $this->lineHeight();
        $this->room($line * ($big ? 5 : 4));
        if ($this->pdf->GetY() > self::TOP + 1) {
            $this->pdf->Ln($line * ($big ? 0.7 : 0.35));
        }
        $big ? $this->display($this->size * 1.5, $this->primary) : $this->text('B', $this->size * 1.12, $this->primary);
        $this->lines($b['text'], 'L', 1.22);
        $this->pdf->Ln($line * 0.35);
        $this->text();
    }

    private function bullets(array $b, float $x = 0, float $right = 0): void
    {
        foreach ($b['items'] as $i => $item) {
            $this->text();
            $lines = $this->pdf->getNumLines(BookMarkup::strip($item), $this->width() - $x - $right - 7);
            $this->room($this->lineHeight() * min(2, $lines));
            $y = $this->pdf->GetY();
            if ($b['ordered']) {
                $this->text('B', $this->size, $this->primary);
                $this->pdf->setXY($this->m + $x, $y);
                $this->pdf->Cell(6, 0, ($i + 1).'.', 0, 0, 'L');
                $this->text();
            } else {
                $this->pdf->Circle($this->m + $x + 2, $y + $this->lineHeight() * 0.52, 0.75, 0, 360, 'F', [], BookArtService::rgb($this->accent));
            }
            $this->pdf->setY($y);
            $this->paragraph($item, 0, 'L', $x + 7, $right);
            $this->pdf->Ln($this->lineHeight() * 0.22);
        }
        $this->pdf->Ln($this->lineHeight() * 0.35);
    }

    private function quote(string $text): void
    {
        $this->text('I', $this->size * 1.05, '#333333');
        $h = $this->pdf->getStringHeight($this->width() - 14, BookMarkup::strip($text));
        $this->room(min($h + 4, $this->space()));
        [$page, $y] = [$this->pdf->getPage(), $this->pdf->GetY()];
        $this->paragraph($text, 0, 'L', 8, 6);
        if ($this->pdf->getPage() === $page) {
            $this->pdf->Rect($this->m + 2, $y + 0.8, 0.9, $this->pdf->GetY() - $y - 1.6, 'F', [], BookArtService::rgb($this->accent));
        }
        $this->pdf->Ln($this->lineHeight() * 0.5);
        $this->text();
    }

    private function box(array $b): void
    {
        // Set once out of sight to learn the exact height, then for real on its tinted panel
        $draw = function () use ($b) {
            $this->pdf->Ln(3.5);
            $this->text('B', $this->size * 0.92, $this->primary);
            $this->pdf->setX($this->m + 6);
            $this->pdf->Cell(0, 0, mb_strtoupper($this->p->label($b['kind'])), 0, 1);
            $this->pdf->Ln(0.8);
            foreach ($b['blocks'] as $inner) {
                if ($inner['type'] === 'list') {
                    $this->bullets($inner, 6, 5);
                } else {
                    $this->text($inner['type'] === 'h' ? 'B' : '');
                    $this->paragraph($inner['text'], 0, 'L', 6, 5);
                    $this->pdf->Ln($this->lineHeight() * 0.35);
                }
            }
            $this->pdf->Ln(1.5);
        };

        $h = $this->measure($draw);
        $this->pdf->Ln(1);
        if ($h !== null) {
            $this->room($h);
            $y = $this->pdf->GetY();
            $this->pdf->RoundedRect($this->m, $y, $this->width(), $h, 2.2, '1111', 'F', [], BookArtService::rgb($this->tint));
            $this->pdf->Rect($this->m, $y + 2.2, 1.3, $h - 4.4, 'F', [], BookArtService::rgb($this->accent));
            $this->pdf->setY($y);
        }
        $draw();
        $this->pdf->Ln($this->lineHeight() * 0.6);
        $this->text();
    }

    /** Height of what $draw prints, or null if it is taller than a page. */
    private function measure(callable $draw): ?float
    {
        $this->pdf->startTransaction();
        $this->pdf->AddPage();
        [$page, $y] = [$this->pdf->getPage(), $this->pdf->GetY()];
        $draw();
        $h = $this->pdf->getPage() === $page ? $this->pdf->GetY() - $y : null;
        $this->pdf = $this->pdf->rollbackTransaction();

        return $h;
    }

    private function table(array $b): void
    {
        $pdf = $this->pdf;
        $n = count($b['columns']);
        $size = $this->size * 0.86;

        // Column widths follow the text but always add up to the text width, so nothing can reach the margin
        $weights = [];
        for ($c = 0; $c < $n; $c++) {
            $len = max(array_map(fn ($r) => mb_strlen($r[$c]), [...$b['rows'], $b['columns']]));
            $weights[$c] = min(34, max(9, $len));
        }
        $widths = array_map(fn ($x) => $this->width() * $x / array_sum($weights), $weights);

        $row = function (array $cells, bool $header, bool $shade) use ($pdf, $widths, $size) {
            $this->text($header ? 'B' : '', $size, $header ? '#ffffff' : '#222222');
            $pdf->setCellPaddings(2, 1.5, 2, 1.5);
            $h = max(array_map(fn ($t, $w) => $pdf->getStringHeight($w, $t), $cells, $widths));
            $y = $pdf->GetY();
            if ($header || $shade) {
                $pdf->Rect($this->m, $y, $this->width(), $h, 'F', [], BookArtService::rgb($header ? $this->primary : $this->tint));
            }
            $x = $this->m;
            foreach ($cells as $c => $t) {
                $right = ! $header && $c > 0 && preg_match('/^[\s$€£]*[\d.,]+\s*%?$/u', $t);
                $pdf->MultiCell($widths[$c], $h, $t, 0, $right ? 'R' : 'L', false, 0, $x, $y, true, 0, false, true, $h, 'M');
                $x += $widths[$c];
            }
            $pdf->setCellPaddings(0, 0, 0, 0);
            $pdf->setY($y + $h);

            return $h;
        };

        $this->caption($b['title'], 28);
        $row($b['columns'], true, false);
        foreach ($b['rows'] as $i => $cells) {
            $this->text('', $size);
            $pdf->setCellPaddings(2, 1.5, 2, 1.5);
            $h = max(array_map(fn ($t, $w) => $pdf->getStringHeight($w, $t), $cells, $widths));
            $pdf->setCellPaddings(0, 0, 0, 0);
            if ($h > $this->space()) {
                $pdf->AddPage();
                $row($b['columns'], true, false);
            }
            $row($cells, false, $i % 2 === 1);
        }
        $pdf->setLineStyle(['width' => 0.4, 'color' => BookArtService::rgb($this->primary)]);
        $pdf->Line($this->m, $pdf->GetY(), $this->m + $this->width(), $pdf->GetY());
        $this->source($b['source']);
    }

    /** A table too wide for the page: one panel per row, its columns written underneath each other. */
    private function cards(array $b): void
    {
        $this->caption($b['title'], 34);
        foreach ($b['rows'] as $cells) {
            $draw = function () use ($b, $cells) {
                $this->pdf->Ln(2.6);
                $this->text('B', $this->size, $this->primary);
                $this->paragraph($cells[0], 0, 'L', 5, 5);
                $this->text('', $this->size * 0.92);
                foreach (array_slice($cells, 1, null, true) as $c => $t) {
                    if ($t !== '') {
                        $this->paragraph('**'.$b['columns'][$c].':** '.$t, 0, 'L', 5, 5);
                    }
                }
                $this->pdf->Ln(2.6);
            };
            $h = $this->measure($draw);
            if ($h !== null) {
                $this->room($h);
                $this->pdf->RoundedRect($this->m, $this->pdf->GetY(), $this->width(), $h, 2.2, '1111', 'F', [], BookArtService::rgb($this->tint));
            }
            $draw();
            $this->pdf->Ln(2.2);
        }
        $this->source($b['source']);
    }

    private function chart(array $b): void
    {
        $key = md5(json_encode($b));
        [$file, $ratio] = $this->charts[$key] ??= $this->art->chart($this->p, $b, $this->p->path("chart-{$key}.png"));
        $w = $this->width();
        $h = min($w / $ratio, $this->h - self::TOP - self::BOTTOM - 30);
        $w = $h * $ratio;
        $this->caption($b['title'], $h + 14);
        $this->pdf->Image($file, $this->m + ($this->width() - $w) / 2, $this->pdf->GetY() + 1, $w, $h, 'PNG', '', '', false, 300);
        $this->pdf->setY($this->pdf->GetY() + $h + 2);
        $this->source($b['source']);
    }

    private function caption(string $title, float $follows): void
    {
        $this->pdf->Ln($this->lineHeight() * 0.3);
        $this->room($follows);
        if ($title !== '') {
            $this->text('B', $this->size, $this->primary);
            $this->lines($title, 'L', 1.3);
            $this->pdf->Ln(1.6);
        }
    }

    private function source(string $source): void
    {
        $this->pdf->Ln(1);
        $this->text('I', $this->size * 0.76, '#666666');
        $this->lines($this->doc->sourceLine($source), 'L', 1.3);
        $this->pdf->Ln($this->lineHeight() * 0.8);
        $this->text();
    }

    // ── Back matter ─────────────────────────────────────────────────────

    private function backMatter(): void
    {
        $doc = $this->doc;
        if ($this->p->isFiction()) {
            $this->room(18);
            $this->pdf->Ln(8);
            $this->display(15, $this->primary);
            $this->lines($this->p->label('end'), 'C');
        }
        if ($terms = $doc->glossary()) {
            $this->part('glossary');
            foreach ($terms as $t) {
                $this->text();
                $this->paragraph('**'.BookMarkup::typography(BookMarkup::strip($t['term'])).'**: '.BookMarkup::typography($t['meaning']));
                $this->pdf->Ln($this->lineHeight() * 0.35);
            }
        }
        if ($doc->references) {
            $this->part('references');
            foreach ($doc->references as $n => $r) {
                $this->text('', $this->size * 0.88);
                $this->room($this->lineHeight() * 3);
                $y = $this->pdf->GetY();
                $this->pdf->setXY($this->m, $y);
                $this->pdf->Cell(9, 0, "[{$n}]", 0, 0, 'L');
                $this->pdf->setY($y);
                $this->paragraph($r['text'].'.', 0, 'L', 9);
                $this->text('', $this->size * 0.76, '#555555');
                $this->pdf->MultiCell($this->width() - 9, 0, $r['url'], 0, 'L', false, 1, $this->m + 9);
                $this->pdf->Ln($this->lineHeight() * 0.35);
            }
        }
        if ($doc->bio() !== '') {
            $this->part('about');
            $this->text('B', $this->size * 1.15, $this->primary);
            $this->lines($this->p->authorName(), 'L');
            $this->pdf->Ln(2);
            foreach (preg_split('/\n\s*\n/', $doc->bio()) as $para) {
                $this->text();
                $this->paragraph(BookMarkup::typography(trim($para)));
                $this->pdf->Ln($this->lineHeight() * 0.5);
            }
        }
    }

    private function part(string $label): void
    {
        $title = $this->p->label($label);
        $this->page('opener');
        $this->mark($title, $title);
        $this->display(22, $this->primary);
        $this->lines($title, 'L');
        $this->pdf->Ln(1);
        $this->pdf->Rect($this->m, $this->pdf->GetY(), 18, 0.9, 'F', [], BookArtService::rgb($this->accent));
        $this->pdf->Ln(7);
    }

    private function backCover(): void
    {
        // An even number of pages, as printers need
        if ($this->pdf->getNumPages() % 2 === 0) {
            $this->page('plain');
        }
        $this->page('plain');
        $this->full($this->p->path('back.jpg'));
        $pdf = $this->pdf;
        $this->pdf->setAutoPageBreak(false, 0);
        $pdf->setY($this->h * 0.14);
        $this->display(20, '#ffffff');
        $this->lines($this->p->displayTitle(), 'C', 1.2);
        $pdf->Ln(4);
        $this->ornament(BookArtService::light($this->accent));
        $pdf->Ln(8);
        // Shrink until the text ends well above the foot of the page
        for ($size = min(12.5, $this->size * 1.06); $size > 7; $size -= 0.5) {
            $this->text('', $size, '#ffffff');
            if ($pdf->GetY() + $pdf->getStringHeight($this->width(), $this->p->metadata['back_cover']) < $this->h * 0.83) {
                break;
            }
        }
        $pdf->MultiCell(0, 0, BookMarkup::typography(BookMarkup::strip($this->p->metadata['back_cover'])), 0, 'C');
        $pdf->setY($this->h * 0.88);
        $this->text('B', 11, '#ffffff');
        $this->lines($this->p->authorName(), 'C');
    }

    /** Page numbers and running heads, added when every page's role is known. */
    private function furniture(): void
    {
        $pdf = $this->pdf;
        for ($i = 3, $n = $pdf->getNumPages(); $i <= $n; $i++) {
            $kind = $this->pages[$i] ?? 'text';
            if ($kind === 'plain') {
                continue;
            }
            $pdf->setPage($i);
            $pdf->setAutoPageBreak(false, 0); // setPage() brings back the page's own setting
            $body = $i >= $this->bodyStart;
            $this->text('', 9, '#555555');
            $pdf->setXY($this->m, $this->h - 17.5);
            $pdf->Cell($this->width(), 4, $body ? (string) ($i - $this->bodyStart + 1) : $this->roman($i - 2), 0, 0, 'C');
            if ($kind === 'text' && $body && ! $this->p->isKids()) {
                $this->text('I', 8.5, '#777777');
                $pdf->setXY($this->m, 11.5);
                $title = $this->p->displayTitle();
                $pdf->Cell($this->width(), 4, $i % 2 ? (mb_strlen($title) > 60 ? mb_substr($title, 0, 57).'…' : $title) : $this->p->authorName(), 0, 0, 'C');
            }
        }
        $pdf->lastPage();
        $pdf->setAutoPageBreak(true, self::BOTTOM);
    }

    // ── Small tools ─────────────────────────────────────────────────────

    private function text(string $style = '', ?float $size = null, string $color = '#1c1c1c'): void
    {
        $this->pdf->setFont($this->body, $style, $size ?? $this->size, $this->font($this->fontName($style)));
        $this->pdf->setTextColorArray(BookArtService::rgb($color));
    }

    private function fontName(string $style): string
    {
        $name = $this->body.($style === '' ? '' : '-'.strtolower($style));

        return is_file(BookCatalog::fontFile($name)) ? $name : $this->body.'-b';
    }

    private function display(float $size, string $color): void
    {
        $heading = BookCatalog::FONTS[$this->p->design['font']]['heading'];
        $heading === $this->body.'-b'
            ? $this->pdf->setFont($this->body, 'B', $size)
            : $this->pdf->setFont($this->head, '', $size);
        $this->pdf->setTextColorArray(BookArtService::rgb($color));
    }

    /** Plain lines in the current font. */
    private function lines(string $text, string $align, float $ratio = self::LINE): void
    {
        $this->pdf->setCellHeightRatio($ratio);
        $this->pdf->MultiCell(0, 0, BookMarkup::typography($text), 0, $align, false, 1, $this->m);
        $this->pdf->setCellHeightRatio(self::LINE);
    }

    private function ornament(?string $color = null): void
    {
        $y = $this->pdf->GetY() + 1;
        $c = $this->w / 2;
        $rgb = BookArtService::rgb($color ?? $this->accent);
        $this->pdf->Polygon([$c, $y - 1.5, $c + 1.5, $y, $c, $y + 1.5, $c - 1.5, $y], 'F', [], $rgb);
        $this->pdf->setLineStyle(['width' => 0.3, 'color' => $rgb]);
        $this->pdf->Line($c - 15, $y, $c - 4, $y);
        $this->pdf->Line($c + 4, $y, $c + 15, $y);
        $this->pdf->setY($y + 1.5);
    }

    private function picture(string $file, float $x, float $y, float $w, float $h): void
    {
        [$iw, $ih] = getimagesize($file);
        // Fill the frame, cutting what sticks out
        $scale = max($w / $iw, $h / $ih);
        $this->pdf->StartTransform();
        $this->pdf->RoundedRect($x, $y, $w, $h, 3, '1111', 'CNZ');
        $this->pdf->Image($file, $x + ($w - $iw * $scale) / 2, $y + ($h - $ih * $scale) / 2, $iw * $scale, $ih * $scale, 'JPG', '', '', false, 300, '', false, false, 0, false, false, false);
        $this->pdf->StopTransform();
    }

    private function width(): float
    {
        return $this->w - 2 * $this->m;
    }

    private function space(): float
    {
        return $this->h - self::BOTTOM - $this->pdf->GetY();
    }

    /** Start a new page unless this much height is left. */
    private function room(float $height): void
    {
        if ($height > $this->space() && $this->pdf->GetY() > self::TOP + 1) {
            $this->pdf->AddPage();
        }
    }

    private function lineHeight(): float
    {
        return $this->pdf->getCellHeight($this->pdf->getFontSize());
    }

    private function lastLineWidth(string $text, float $w): float
    {
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $next = $line === '' ? $word : "$line $word";
            $line = $this->pdf->GetStringWidth($next) > $w ? $word : $next;
        }

        return $this->pdf->GetStringWidth($line);
    }

    private function roman(int $n): string
    {
        $out = '';
        foreach (['x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1] as $r => $v) {
            while ($n >= $v) {
                $out .= $r;
                $n -= $v;
            }
        }

        return $out;
    }
}
