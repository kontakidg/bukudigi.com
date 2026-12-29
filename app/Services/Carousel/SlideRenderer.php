<?php

namespace App\Services\Carousel;

use App\Models\Carousel;
use Illuminate\Support\Facades\Storage;

/** Menyusun slide 1080x1350 (4:5): latar pastel + panel putih + teks Nunito tebal. */
class SlideRenderer
{
    private const HANDLE = '@bukudigi';

    private \GdImage $img;

    private array $palette;

    private string $font;

    public function __construct(private PastelBackground $background)
    {
        $this->font = resource_path('fonts/Nunito-ExtraBold.ttf');
    }

    /** Gambar ulang semua slide ke disk publik. @return list<string> path */
    public function renderAll(Carousel $carousel): array
    {
        $disk = Storage::disk('public');
        $disk->deleteDirectory($carousel->directory());

        $slides = $carousel->slides ?? [];
        // Nama file ikut isi, supaya browser dan Meta tidak memakai gambar lama.
        $version = substr(md5(json_encode([$slides, $carousel->style, $carousel->palette, $carousel->seed])), 0, 8);
        $paths = [];
        foreach ($slides as $i => $slide) {
            $path = $carousel->directory()."/$version-".($i + 1).'.jpg';
            $disk->put($path, $this->render($carousel, $slide, $i + 1, count($slides)));
            $paths[] = $path;
        }

        return $paths;
    }

    public function render(Carousel $carousel, array $slide, int $number, int $total): string
    {
        $this->img = $this->background->render($carousel->style, $carousel->palette, $carousel->seed + $number * 101);
        $this->palette = PastelBackground::PALETTES[$carousel->palette] ?? PastelBackground::PALETTES['lavender'];

        match ($slide['type'] ?? 'content') {
            'cover' => $this->cover($carousel, $slide),
            'closing' => $this->closing($slide),
            default => $this->content($slide, $number - 1),
        };
        $this->footer($number, $total);

        ob_start();
        imagejpeg($this->img, null, 90);
        unset($this->img);

        return ob_get_clean();
    }

    /** Satu gambar 4:5 berisi judul, untuk artikel yang tidak punya cover. */
    public function titleCard(string $title, int $seed): string
    {
        $styles = array_keys(PastelBackground::STYLES);
        $palettes = array_keys(PastelBackground::PALETTES);
        $palette = $palettes[$seed % count($palettes)];
        $this->img = $this->background->render($styles[$seed % count($styles)], $palette, $seed);
        $this->palette = PastelBackground::PALETTES[$palette];

        $this->panel(80, 250, 920, 800);
        $this->pill('ARTIKEL BARU', 320);
        $block = $this->fit($this->clean($title), 800, 500, 70, 34);
        $this->write($block, 430 + intdiv(max(0, 560 - $block['height']), 2), $this->ink(), true);
        $this->pill('bukudigi.com/blog', 1100);

        ob_start();
        imagejpeg($this->img, null, 90);
        unset($this->img);

        return ob_get_clean();
    }

    private function cover(Carousel $carousel, array $slide): void
    {
        $this->panel(80, 250, 920, 800);
        $this->pill(mb_strtoupper(Carousel::PILLARS[$carousel->pillar] ?? 'Tips'), 320);
        $title = $this->fit($this->clean($slide['title'] ?? ''), 800, 400, 74, 36);
        $sub = $this->fit($this->clean($slide['body'] ?? ''), 760, 130, 32, 20);
        $y = 430 + (int) max(0, (540 - $title['height'] - $sub['height'] - 40) / 2);
        $y = $this->write($title, $y, $this->ink(), true);
        $this->write($sub, $y + 40, $this->accent(), true);
        $this->pill('GESER  »', 1100);
    }

    private function content(array $slide, int $step): void
    {
        $this->panel(70, 130, 940, 1080);
        imagefilledellipse($this->img, 180, 240, 110, 110, $this->accent());
        $label = (string) $step;
        $this->text($label, 46, 180 - intdiv($this->width($label, 46), 2), 263, $this->white());

        $title = $this->fit($this->clean($slide['title'] ?? ''), 820, 250, 52, 28);
        $y = $this->write($title, 340, $this->ink());

        $prompt = $this->clean($slide['prompt'] ?? '');
        $body = $this->clean($slide['body'] ?? '');
        $bottom = 1160;
        if ($prompt === '') {
            $this->write($this->fit($body, 820, $bottom - $y - 50, 44, 20), $y + 50, $this->ink());

            return;
        }

        if ($body !== '') {
            $y = $this->write($this->fit($body, 820, 190, 30, 20), $y + 36, $this->ink());
        }
        // Kotak prompt siap salin.
        $top = $y + 40;
        $this->rounded(110, $top, 860, $bottom - $top, 30, $this->color(0));
        $this->text('PROMPT (salin)', 22, 150, $top + 55, $this->accent());
        $this->write($this->fit($prompt, 780, $bottom - $top - 110, 32, 17), $top + 85, $this->ink(), false, 150);
    }

    private function closing(array $slide): void
    {
        $this->panel(80, 260, 920, 800);
        $title = $this->fit($this->clean($slide['title'] ?? 'Semoga bermanfaat!'), 800, 230, 62, 34);
        $y = $this->write($title, 340, $this->ink(), true);
        $body = $this->fit($this->clean($slide['body'] ?? ''), 760, 130, 32, 20);
        $this->write($body, $y + 30, $this->ink(), true);

        foreach (['Simpan postingan ini', 'Kirim ke teman yang butuh', 'Follow '.self::HANDLE] as $i => $line) {
            $top = 760 + $i * 92;
            $this->rounded(190, $top, 700, 76, 38, $i === 2 ? $this->accent() : $this->color(0));
            $this->text($line, 30, 540 - intdiv($this->width($line, 30), 2), $top + 50, $i === 2 ? $this->white() : $this->ink());
        }
    }

    private function footer(int $number, int $total): void
    {
        $label = self::HANDLE."  ·  $number/$total";
        $w = $this->width($label, 22) + 60;
        $this->rounded(540 - intdiv($w, 2), 1248, $w, 58, 29, $this->white(12));
        $this->text($label, 22, 540 - intdiv($w, 2) + 30, 1288, $this->ink());
    }

    private function panel(int $x, int $y, int $w, int $h): void
    {
        $this->rounded($x, $y + 14, $w, $h, 56, $this->color(4, 116)); // bayangan tipis
        $this->rounded($x, $y, $w, $h, 56, $this->white(8));
    }

    private function pill(string $label, int $y): void
    {
        $w = $this->width($label, 24) + 72;
        $this->rounded(540 - intdiv($w, 2), $y, $w, 64, 32, $this->accent());
        $this->text($label, 24, 540 - intdiv($w, 2) + 36, $y + 43, $this->white());
    }

    /** Persegi membulat sebagai satu poligon, supaya warna tembus pandang tidak menumpuk. */
    private function rounded(int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = (int) min($r, $w / 2, $h / 2);
        $p = [];
        foreach ([[$x + $w - $r, $y + $r, 270], [$x + $w - $r, $y + $h - $r, 0], [$x + $r, $y + $h - $r, 90], [$x + $r, $y + $r, 180]] as [$cx, $cy, $from]) {
            for ($a = $from; $a <= $from + 90; $a += 6) {
                array_push($p, (int) round($cx + cos(deg2rad($a)) * $r), (int) round($cy + sin(deg2rad($a)) * $r));
            }
        }
        imagefilledpolygon($this->img, $p, $color);
    }

    /** Perkecil huruf sampai teks muat di kotak. @return array{lines: list<string>, size: int, line: int, height: int} */
    private function fit(string $text, int $maxWidth, int $maxHeight, int $size, int $min): array
    {
        for (; ; $size -= 2) {
            $lines = $text === '' ? [] : $this->wrap($text, $size, $maxWidth);
            $line = (int) round($size * 1.75);
            if (count($lines) * $line <= $maxHeight || $size <= $min) {
                break;
            }
        }
        $max = max(0, intdiv($maxHeight, $line));
        if (count($lines) > $max) {
            $lines = array_slice($lines, 0, $max);
            if ($lines) {
                $lines[$max - 1] = rtrim($lines[$max - 1], ' .,').'…';
            }
        }

        return ['lines' => $lines, 'size' => $size, 'line' => $line, 'height' => count($lines) * $line];
    }

    /** @return int posisi y sesudah teks */
    private function write(array $block, int $y, int $color, bool $center = false, int $x = 130): int
    {
        foreach ($block['lines'] as $line) {
            $left = $center ? 540 - intdiv($this->width($line, $block['size']), 2) : $x;
            $this->text($line, $block['size'], $left, $y + (int) round($block['size'] * 1.25), $color);
            $y += $block['line'];
        }

        return $y;
    }

    private function wrap(string $text, int $size, int $max): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $current = '';
            foreach (preg_split('/\s+/', trim($paragraph)) as $word) {
                $try = trim("$current $word");
                if ($current !== '' && $this->width($try, $size) > $max) {
                    $lines[] = $current;
                    $current = $word;
                } else {
                    $current = $try;
                }
            }
            $lines[] = $current;
        }

        return $lines;
    }

    /** Huruf Nunito tidak punya emoji; buang supaya tidak jadi kotak kosong. */
    private function clean(string $text): string
    {
        $text = str_replace(['→', '⇒'], '»', $text);
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', $text);

        return trim(preg_replace("/[ \t]+/", ' ', (string) $text));
    }

    private function text(string $text, int $size, int $x, int $y, int $color): void
    {
        imagettftext($this->img, $size, 0, $x, $y, $color, $this->font, $text);
    }

    private function width(string $text, int $size): int
    {
        $box = imagettfbbox($size, 0, $this->font, $text);

        return $box[2] - $box[0];
    }

    private function color(int $index, int $alpha = 0): int
    {
        [$r, $g, $b] = sscanf($this->palette[$index], '#%02x%02x%02x');

        return imagecolorallocatealpha($this->img, $r, $g, $b, $alpha);
    }

    private function ink(): int
    {
        return $this->color(4);
    }

    private function accent(): int
    {
        return $this->color(5);
    }

    private function white(int $alpha = 0): int
    {
        return imagecolorallocatealpha($this->img, 255, 255, 255, $alpha);
    }
}
