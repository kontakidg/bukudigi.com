<?php

namespace App\Services;

use App\Support\BookCatalog;
use App\Support\BookMarkup;
use App\Support\DrawsPictures;
use GdImage;

/** Sets title, subtitle and author on a cover picture. Every style in BookCatalog::COVER_STYLES has its own layout here. */
class BookCoverDesigner
{
    use DrawsPictures;

    private GdImage $im;

    private GdImage $art;

    private int $w;

    private int $h;

    private array $t;

    private array $c;

    /** @var array{body:string,bold:string,italic:string,heading:string} font files */
    private array $f;

    /**
     * @param  array{title:string,subtitle:string,author:string,emphasis:string}  $text
     * @param  array  $font  an entry of BookCatalog::FONTS: the fonts used inside the book
     */
    public function compose(string $style, GdImage $art, int $w, int $h, array $palette, array $text, array $font): GdImage
    {
        [$this->art, $this->w, $this->h] = [$art, $w, $h];
        $this->t = array_map(fn ($s) => BookMarkup::typography(trim($s)), $text);
        $bold = BookCatalog::fontFile($font['body'].'-b');
        $italic = BookCatalog::fontFile($font['body'].'-i');
        $this->f = ['bold' => $bold, 'italic' => is_file($italic) ? $italic : $bold, 'heading' => BookCatalog::fontFile($font['heading'])];
        $primary = self::deep($palette['primary']);
        $this->c = [
            'primary' => $primary, 'night' => self::mix($primary, '#000000', 0.55),
            'accent' => $palette['accent'], 'glow' => self::light($palette['accent']),
            // A yellow made dark turns olive; then a lighter tone of the main colour is the better accent on paper
            'ember' => self::luminance($palette['accent']) > 0.45 ? self::mix($primary, '#ffffff', 0.22) : self::deep($palette['accent']),
            'paper' => self::mix(self::light($palette['paper']), '#ffffff', 0.35), 'white' => '#ffffff',
        ];
        $this->im = imagecreatetruecolor($w, $h);
        imagealphablending($this->im, true);
        $this->{$style}();

        return $this->im;
    }

    // ── Layouts ─────────────────────────────────────────────────────────

    /** Colour field with the title as large as it will go, picture below. */
    private function bigtype(): void
    {
        $back = $this->c['accent'];
        $ink = self::contrast($this->c['night'], $back) >= 4.5 ? $this->c['night'] : '#ffffff';
        if (self::contrast($ink, $back) < 4.5) {
            $back = $this->c['ember'];
        }
        $this->fill($back);
        $this->bar(0.07, 0.052, 0.93, 0.055, $ink);
        $this->tracked($this->t['author'], 0.07, 0.085, 0.020, $ink);
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.84, 0.075, 0.033, 3);
        $title = $this->measure(mb_strtoupper($this->t['title']), $this->display('lato-b'), 0.87, 0.44 - $sub['height'] / $this->h, 0.26, 5, 1.24);
        $y = $this->write($title, 0.065, $this->y(0.115), $ink, 'left', $this->readable(['#ffffff', $this->c['night'], $this->c['primary']], $back, $ink));
        $y = $this->write($sub, 0.07, $y + $this->y(0.012), $ink);
        $top = max($this->y(0.40), $y + $this->y(0.035));
        $this->put($this->fit($this->art, $this->w, $this->h - $top), 0, $top);
    }

    /** Arched window in a dark wall. */
    private function arch(): void
    {
        $this->fill($this->c['primary']);
        [$x1, $x2, $top, $bottom] = [0.12, 0.88, 0.385, 0.905];
        $this->archShape($x1 - 0.028, $x2 + 0.028, $top - 0.019, $bottom + 0.019, null, $this->c['glow']);
        $this->archShape($x1 - 0.020, $x2 + 0.020, $top - 0.0135, $bottom + 0.0135, null, $this->c['primary']);
        $this->archShape($x1, $x2, $top, $bottom, $this->art);
        $this->heading($this->display(), 0.045, 0.335, $this->c['paper'], $this->c['glow'], 0.115);
        $this->tracked($this->t['author'], 0.5, 0.960, 0.021, $this->c['paper'], true);
    }

    /** Every line of the title on its own torn strip. */
    private function collage(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $m = $this->measure($this->t['title'], $this->display('dmserif'), 0.78, 0.36, 0.125, 5, 1.7);
        $y = $this->y(0.055);
        foreach ($m['lines'] as $i => $line) {
            $dark = $i % 2 === 1;
            $y += $this->strip($line, $m['font'], $m['size'], [0.44, 0.56, 0.48, 0.53, 0.46][$i % 5], $y,
                [-2.2, 1.6, -1.2, 2.0, -1.6][$i % 5], $dark ? $this->c['primary'] : $this->c['paper'], $dark ? '#ffffff' : $this->c['night'], $i);
        }
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.74, 0.09, 0.034, 2, 1.7);
        $y += $this->y(0.008);
        foreach ($sub['lines'] as $i => $line) {
            $y += $this->strip($line, $sub['font'], $sub['size'], 0.5, $y, 0.8 - $i * 1.4, $this->c['ember'], '#ffffff', 7 + $i);
        }
        $this->strip($this->t['author'], $this->f['bold'], $this->fitOne($this->t['author'], $this->f['bold'], 0.7, 0.036), 0.5, $this->y(0.905), -0.9, $this->c['paper'], $this->c['night'], 11);
    }

    /** Large round picture running off the page. */
    private function circle(): void
    {
        $this->fill($this->c['paper']);
        $this->disc(0.60, 0.325, 1.06, $this->c['glow']);
        $this->disc(0.66, 0.300, 1.02, null, $this->art);
        $this->disc(0.17, 0.560, 0.17, $this->c['accent']);
        $this->disc(0.285, 0.612, 0.05, $this->c['primary']);
        $author = $this->y(0.945);
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.82, 0.075, 0.032, 3);
        $title = $this->measure($this->t['title'], $this->display(), 0.86, 0.225 - $sub['height'] / $this->h * 0.6, 0.135, 4);
        $y = $author - $this->y(0.045) - $sub['height'] - $title['height'] - $this->y(0.012);
        $y = $this->write($title, 0.07, $y, $this->c['primary'], 'left', $this->c['ember']);
        $this->write($sub, 0.072, $y + $this->y(0.012), $this->c['night']);
        $this->tracked($this->t['author'], 0.072, 0.955, 0.021, $this->c['primary']);
    }

    /** Full picture, title low and wide like a film poster. */
    private function cinematic(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.84, 0.08, 0.034, 3);
        $title = $this->measure(mb_strtoupper($this->t['title']), $this->display('dmserif'), 0.86, 0.30, 0.150, 4, 1.28);
        $y = $this->y(0.905) - $sub['height'] - $title['height'] - $this->y(0.018);
        $this->shade($this->im, $this->c['night'], (int) max(0, $y - $this->y(0.17)), $y + (int) ($title['height'] * 0.4), 0, 0.86);
        $this->shade($this->im, $this->c['night'], $y + (int) ($title['height'] * 0.4), $this->h, 0.86, 0.97);
        imagefilledrectangle($this->im, $this->x(0.07), $y - $this->y(0.022), $this->x(0.21), $y - $this->y(0.018), $this->color($this->im, $this->c['glow']));
        $y = $this->write($title, 0.07, $y, '#ffffff', 'left', $this->c['glow']);
        $this->write($sub, 0.072, $y + $this->y(0.014), '#ffffff');
        $this->tracked($this->t['author'], 0.072, 0.958, 0.022, $this->c['glow']);
    }

    /** Stacked paper sheets with the title on the top one. */
    private function papercut(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        [$cx, $cy] = [$this->x(0.5), $this->y(0.40)];
        foreach ([[0.90, 0.56, 'primary', 0.35], [0.83, 0.52, 'accent', 0.35], [0.76, 0.48, 'paper', 0]] as [$dx, $dy, $name, $pale]) {
            [$ew, $eh] = [$this->x($dx), $this->y($dy)];
            for ($i = 10; $i > 0; $i--) {
                $s = (int) ($this->w * 0.0032 * $i);
                imagefilledellipse($this->im, $cx, $cy + (int) ($this->w * 0.010), $ew + $s, $eh + $s, imagecolorallocatealpha($this->im, 0, 0, 0, 119));
            }
            imagefilledellipse($this->im, $cx, $cy, $ew, $eh, $this->color($this->im, self::mix($this->c[$name], '#ffffff', $pale)));
        }
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.50, 0.095, 0.029, 4);
        $title = $this->measure($this->t['title'], $this->display(), 0.62, 0.31 - $sub['height'] / $this->h, 0.115, 5);
        $y = $this->write($title, 0.5, $cy - (int) (($title['height'] + $sub['height'] + $this->y(0.016)) / 2), $this->c['primary'], 'center', $this->c['ember']);
        $this->write($sub, 0.5, $y + $this->y(0.016), $this->c['night'], 'center');
        $this->pill($this->t['author'], 0.925, $this->c['paper'], $this->c['primary']);
    }

    /** Picture above, slanted colour field below. */
    private function split(): void
    {
        $this->fill($this->c['primary']);
        $this->put($this->fit($this->art, $this->w, $this->y(0.66)), 0, 0);
        $this->slant(0.440, 0.600, $this->c['glow']);
        $this->slant(0.462, 0.622, $this->c['primary']);
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.84, 0.075, 0.033, 3);
        $title = $this->measure($this->t['title'], $this->display('lato-b'), 0.86, 0.265 - $sub['height'] / $this->h * 0.7, 0.145, 4, 1.26);
        $y = $this->y(0.905) - $sub['height'] - $title['height'] - $this->y(0.014);
        $y = $this->write($title, 0.07, $y, '#ffffff', 'left', $this->c['glow']);
        $this->write($sub, 0.072, $y + $this->y(0.014), '#ffffff');
        $this->tracked($this->t['author'], 0.072, 0.955, 0.022, $this->c['glow']);
    }

    /** Printed poster with a wide paper margin. */
    private function poster(): void
    {
        $this->fill($this->c['paper']);
        $this->put($this->fit($this->art, $this->x(0.86), $this->y(0.525)), $this->x(0.07), $this->y(0.375));
        foreach (['primary', 'accent', 'glow'] as $i => $name) {
            $this->bar(0.07, 0.346 + 0.008 * $i, 0.93, 0.352 + 0.008 * $i, $this->c[$name]);
        }
        $this->heading($this->display('lato-b'), 0.045, 0.325, $this->c['primary'], $this->c['ember'], 0.125, true);
        $this->bar(0.07, 0.900, 0.93, 0.965, $this->c['primary']);
        $this->tracked($this->t['author'], 0.5, 0.9395, 0.024, $this->c['paper'], true);
    }

    /** Title that lights up the dark. */
    private function night(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $this->shade($this->im, $this->c['night'], $this->y(0.84), $this->h, 0, 0.90);
        $title = $this->measure($this->t['title'], $this->display('dmserif'), 0.84, 0.27, 0.150, 4);
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.76, 0.08, 0.036, 3);
        $y = $this->y(0.07);
        $end = $y + $title['height'] + $sub['height'] + $this->y(0.03);
        $this->shade($this->im, $this->c['night'], 0, $end, 0.95, 0.74);
        $this->shade($this->im, $this->c['night'], $end, $end + $this->y(0.20), 0.74, 0);
        $this->glow($title, $y);
        $y = $this->write($title, 0.5, $y, '#ffffff', 'center');
        $this->write($sub, 0.5, $y + $this->y(0.026), self::mix($this->c['glow'], '#ffffff', 0.45), 'center');
        $this->tracked($this->t['author'], 0.5, 0.950, 0.023, '#ffffff', true);
    }

    /** Cloth-bound gift edition: a framed label on a pattern. */
    private function classic(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $frame = [[0.115, 0.215, 0.885, 0.745, 'primary'], [0.130, 0.225, 0.870, 0.735, 'glow'], [0.136, 0.229, 0.864, 0.731, 'primary'], [0.152, 0.240, 0.848, 0.720, 'glow'], [0.155, 0.242, 0.845, 0.718, 'primary']];
        foreach ($frame as [$x1, $y1, $x2, $y2, $name]) {
            $this->bar($x1, $y1, $x2, $y2, $this->c[$name]);
        }
        foreach ([[0.155, 0.242], [0.845, 0.242], [0.155, 0.718], [0.845, 0.718]] as [$x, $y]) {
            $this->diamond($x, $y, 0.026, $this->c['glow']);
        }
        $author = $this->measure($this->t['author'], $this->f['bold'], 0.56, 0.04, 0.034, 1);
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.56, 0.095, 0.033, 4);
        $title = $this->measure($this->t['title'], $this->display('cinzel'), 0.60, 0.33 - $sub['height'] / $this->h, 0.105, 5, 1.42);
        $y = $this->y(0.447) - (int) (($title['height'] + $sub['height']) / 2);
        $y = $this->write($title, 0.5, $y, $this->c['paper'], 'center', $this->c['glow']);
        $this->write($sub, 0.5, $y + $this->y(0.016), $this->c['paper'], 'center');
        $this->bar(0.40, 0.6535, 0.60, 0.655, $this->c['glow']);
        $this->diamond(0.5, 0.6543, 0.012, $this->c['glow']);
        $this->write($author, 0.5, $this->y(0.672), $this->c['glow'], 'center');
    }

    /** Letters that jump, each in its own colour. */
    private function playful(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $font = str_contains($this->f['heading'], 'sniglet') ? $this->f['heading'] : BookCatalog::fontFile('chewy');
        $m = $this->measure($this->t['title'], $font, 0.78, 0.30, 0.155, 4, 1.46);
        $colors = ['#ffffff', '#ffe26a', $this->c['glow'], self::light(self::mix($this->c['primary'], '#ffffff', 0.55))];
        $y = $this->y(0.045);
        $letters = [];
        $n = 0;
        foreach ($m['lines'] as $k => $line) {
            $gap = $m['size'] * 0.07;
            $x = $this->w / 2 - ($this->width($line, $font, $m['size']) + $gap * (mb_strlen($line) - 1)) / 2;
            foreach (mb_str_split($line) as $i => $ch) {
                if ($ch !== ' ') {
                    $at = $x + $i * $gap + $this->width(mb_substr($line, 0, $i).'|', $font, $m['size']) - $this->width('|', $font, $m['size']);
                    $letters[] = [$ch, (int) $at, (int) ($y + $m['size'] + $k * $m['step'] + sin($n * 1.9) * $m['size'] * 0.09), sin($n * 2.7) * 7, $colors[$n % 4]];
                    $n++;
                }
            }
        }
        $edge = $this->color($this->im, $this->c['night']);
        foreach ([1.0, 0.55] as $ring) {
            foreach ($letters as [$ch, $x, $base, $angle]) {
                for ($a = 0; $a < 20; $a++) {
                    $r = $m['size'] * 0.105 * $ring;
                    imagettftext($this->im, $m['size'], $angle, (int) ($x + cos($a * M_PI / 10) * $r), (int) ($base + sin($a * M_PI / 10) * $r + $r * 0.35), $edge, $font, $ch);
                }
            }
        }
        foreach ($letters as [$ch, $x, $base, $angle, $color]) {
            imagettftext($this->im, $m['size'], $angle, $x, $base, $this->color($this->im, $color), $font, $ch);
        }
        if ($this->t['subtitle'] !== '') {
            $this->pill($this->t['subtitle'], ($y + $m['height']) / $this->h + 0.048, $this->c['paper'], $this->c['primary']);
        }
        $this->pill($this->t['author'], 0.935, $this->c['paper'], $this->c['primary']);
    }

    /** Tall, narrow title over a drained picture: the look of bestselling thrillers. */
    private function thriller(): void
    {
        $picture = $this->fit($this->art, $this->w, $this->h);
        imagefilter($picture, IMG_FILTER_GRAYSCALE);
        $this->put($picture, 0, 0);
        $this->shade($this->im, $this->c['night'], 0, $this->h, 0.45, 0.45);
        $this->shade($this->im, '#000000', 0, $this->y(0.70), 0.75, 0);
        $this->shade($this->im, '#000000', $this->y(0.80), $this->h, 0, 0.85);

        // Set wide on a layer of its own, then squeezed: every letter grows tall
        $squeeze = 0.62;
        $title = $this->measure(mb_strtoupper($this->t['title']), $this->display('lato-b'), 0.86 / $squeeze, 0.46, 0.30, 4, 1.16);
        $layer = imagecreatetruecolor((int) ($this->w * 0.90 / $squeeze), $title['height'] + $this->y(0.02));
        imagealphablending($layer, false);
        imagefill($layer, 0, 0, imagecolorallocatealpha($layer, 0, 0, 0, 127));
        imagealphablending($layer, true);
        imagesavealpha($layer, true);
        $page = $this->im;
        $this->im = $layer;
        $this->write($title, 0, 0, '#ffffff', 'left', $this->c['glow']);
        $this->im = $page;
        $top = $this->y(0.07);
        imagecopyresampled($this->im, $layer, $this->x(0.07), $top, 0, 0, (int) (imagesx($layer) * $squeeze), imagesy($layer), imagesx($layer), imagesy($layer));

        $y = $top + $title['height'] + $this->y(0.022);
        imagefilledrectangle($this->im, $this->x(0.07), $y, $this->x(0.19), $y + $this->y(0.005), $this->color($this->im, $this->c['glow']));
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.62, 0.11, 0.034, 4);
        $this->write($sub, 0.072, $y + $this->y(0.022), '#ffffff');
        $this->tracked($this->t['author'], 0.072, 0.950, 0.028, $this->c['glow']);
    }

    /** Candy-coloured field, chunky title, cartoon scene below. */
    private function romcom(): void
    {
        $back = self::mix($this->c['glow'], '#ffffff', 0.45);
        $this->fill($back);
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.78, 0.075, 0.034, 3);
        $title = $this->measure($this->t['title'], $this->display('dmserif'), 0.86, 0.31 - $sub['height'] / $this->h * 0.5, 0.170, 4, 1.18);
        $y = $this->write($title, 0.5, $this->y(0.050), $this->c['primary'], 'center', $this->readable([$this->c['ember'], $this->c['accent']], $back, $this->c['primary']));
        $y = $this->write($sub, 0.5, $y + $this->y(0.018), $this->c['night'], 'center');
        $top = max($this->y(0.38), $y + $this->y(0.015));
        $this->put($this->fit($this->art, $this->w, $this->h - $top), 0, $top);
        $this->shade($this->im, $back, $top, $top + $this->y(0.09), 1, 0);
        $this->pill($this->t['author'], 0.938, $this->c['primary'], '#ffffff');
    }

    /** Dark picture inside a double gold frame. */
    private function gilded(): void
    {
        $gold = '#e3bd63';
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $this->shade($this->im, $this->c['night'], 0, $this->y(0.62), 0.97, 0);
        $this->shade($this->im, $this->c['night'], $this->y(0.66), $this->h, 0, 0.95);
        foreach ([[0.045, 0.030, 0.006], [0.068, 0.046, 0.002]] as [$x, $y, $thick]) {
            $this->bar($x, $y, 1 - $x, $y + $thick * 0.67, $gold);
            $this->bar($x, 1 - $y - $thick * 0.67, 1 - $x, 1 - $y, $gold);
            $this->bar($x, $y, $x + $thick, 1 - $y, $gold);
            $this->bar(1 - $x - $thick, $y, 1 - $x, 1 - $y, $gold);
        }
        foreach ([[0.068, 0.046], [0.932, 0.046], [0.068, 0.954], [0.932, 0.954]] as [$x, $y]) {
            $this->diamond($x, $y, 0.030, $gold);
        }
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.70, 0.08, 0.034, 3);
        $title = $this->measure($this->t['title'], $this->display('cinzel'), 0.76, 0.27, 0.125, 4, 1.30);
        $y = $this->write($title, 0.5, $this->y(0.085), $gold, 'center', '#fff1c4');
        $y += $this->y(0.022);
        $this->bar(0.36, $y / $this->h, 0.64, $y / $this->h + 0.002, $gold);
        $this->diamond(0.5, $y / $this->h + 0.001, 0.014, $gold);
        $this->write($sub, 0.5, $y + $this->y(0.018), '#ffffff', 'center');
        $this->tracked($this->t['author'], 0.5, 0.920, 0.025, $gold, true);
    }

    /** One small object in a great deal of room; the page takes the picture's own background colour. */
    private function minimal(): void
    {
        $side = $this->x(0.82);
        $picture = $this->fit($this->art, $side, $side);
        $sum = [0, 0, 0];
        foreach ([[4, 4], [$side - 5, 4], [4, $side - 5], [$side - 5, $side - 5]] as [$x, $y]) {
            $c = imagecolorsforindex($picture, imagecolorat($picture, $x, $y));
            $sum = [$sum[0] + $c['red'], $sum[1] + $c['green'], $sum[2] + $c['blue']];
        }
        $back = sprintf('#%02x%02x%02x', ...array_map(fn ($v) => intdiv($v, 4), $sum));
        $ink = self::contrast($this->c['night'], $back) >= self::contrast('#ffffff', $back) ? $this->c['night'] : '#ffffff';
        $this->fill($back);

        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.80, 0.075, 0.032, 3);
        $title = $this->measure($this->t['title'], $this->display('lato-b'), 0.84, 0.25, 0.130, 4, 1.22);
        $y = $this->write($title, 0.5, $this->y(0.075), $ink, 'center', $this->readable([$this->c['primary'], $this->c['ember'], $this->c['glow']], $back, $ink));
        $y = $this->write($sub, 0.5, $y + $this->y(0.022), $ink, 'center');

        $top = max($y + $this->y(0.015), $this->y(0.905) - $side);
        $side = min($side, $this->y(0.905) - $top);
        $picture = $this->fit($picture, $side, $side);
        // Edges melt into the page, so no box shows around the object
        $fade = (int) ($side * 0.16);
        [$r, $g, $b] = self::rgb($back);
        for ($i = 0; $i < $fade; $i++) {
            $veil = imagecolorallocatealpha($picture, $r, $g, $b, (int) (127 * $i / $fade));
            imagerectangle($picture, $i, $i, $side - 1 - $i, $side - 1 - $i, $veil);
        }
        $this->put($picture, intdiv($this->w - $side, 2), $top);
        $this->tracked($this->t['author'], 0.5, 0.950, 0.023, $ink, true);
    }

    /** Huge title, every line struck with a highlighter. */
    private function marker(): void
    {
        $back = $this->c['glow'];
        $this->fill($back);
        $ink = $this->c['night'];
        $title = $this->measure(mb_strtoupper($this->t['title']), $this->display('lato-b'), 0.82, 0.46, 0.200, 5, 1.34);
        $top = $this->y(0.060);
        foreach ($title['lines'] as $i => $line) {
            $base = (int) ($top + $title['size'] + $i * $title['step']);
            [$x1, $x2] = [$this->x(0.055), $this->x(0.095) + $this->width($line, $title['font'], $title['size'])];
            [$up, $down, $tilt] = [(int) ($title['size'] * 1.10), (int) ($title['size'] * 0.14), (int) ($title['size'] * 0.05) * ($i % 2 ? 1 : -1)];
            imagefilledpolygon($this->im, [$x1, $base - $up + $tilt, $x2, $base - $up - $tilt, $x2, $base + $down - $tilt, $x1, $base + $down + $tilt],
                $this->color($this->im, $i % 2 ? '#ffffff' : self::mix($this->c['primary'], '#ffffff', 0.72)));
        }
        $y = $this->write($title, 0.075, $top, $ink, 'left', $this->readable([$this->c['primary'], $this->c['ember']], '#ffffff', $ink));
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.84, 0.075, 0.034, 3);
        $y = $this->write($sub, 0.075, $y + $this->y(0.028), $ink);
        $from = max($this->y(0.56), $y + $this->y(0.030));
        $this->put($this->fit($this->art, $this->x(0.85), $this->y(0.895) - $from), $this->x(0.075), $from);
        $this->tracked($this->t['author'], 0.075, 0.950, 0.026, $ink);
    }

    /** Full picture with a solid band across the middle. */
    private function band(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.78, 0.07, 0.033, 3);
        $title = $this->measure($this->t['title'], $this->display('dmserif'), 0.84, 0.23, 0.140, 4, 1.20);
        $inside = $title['height'] + $sub['height'] + $this->y(0.022);
        [$top, $bottom] = [$this->y(0.50) - intdiv($inside, 2) - $this->y(0.045), $this->y(0.50) + intdiv($inside, 2) + $this->y(0.045)];
        imagefilledrectangle($this->im, 0, $top, $this->w, $bottom, $this->color($this->im, $this->c['paper']));
        foreach ([$top + $this->y(0.012), $bottom - $this->y(0.015)] as $line) {
            imagefilledrectangle($this->im, $this->x(0.07), $line, $this->x(0.93), $line + $this->y(0.003), $this->color($this->im, $this->c['ember']));
        }
        $y = $this->write($title, 0.5, $top + $this->y(0.045), $this->c['primary'], 'center', $this->c['ember']);
        $this->write($sub, 0.5, $y + $this->y(0.022), $this->c['night'], 'center');
        $this->shade($this->im, $this->c['night'], $this->y(0.82), $this->h, 0, 0.92);
        $this->tracked($this->t['author'], 0.5, 0.950, 0.028, '#ffffff', true);
    }

    /** A face close up, the title huge across the bottom. */
    private function portrait(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $sub = $this->measure($this->t['subtitle'], $this->f['italic'], 0.80, 0.075, 0.034, 3);
        $title = $this->measure($this->t['title'], $this->display('dmserif'), 0.90, 0.32, 0.200, 4, 1.10);
        $y = $this->y(0.940) - $sub['height'] - $title['height'] - $this->y(0.022);
        $this->shade($this->im, $this->c['night'], (int) max(0, $y - $this->y(0.18)), $y + $this->y(0.05), 0, 0.82);
        $this->shade($this->im, $this->c['night'], $y + $this->y(0.05), $this->h, 0.82, 0.97);
        $this->shade($this->im, $this->c['night'], 0, $this->y(0.14), 0.80, 0);
        $y = $this->write($title, 0.5, $y, '#ffffff', 'center', $this->c['glow']);
        $this->write($sub, 0.5, $y + $this->y(0.022), self::mix($this->c['glow'], '#ffffff', 0.45), 'center');
        $this->tracked($this->t['author'], 0.5, 0.060, 0.028, '#ffffff', true);
    }

    /** Cheerful scene, the title on a hanging signboard. */
    private function cozy(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $board = $this->c['primary'];
        $yellow = '#ffdf6b';
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.70, 0.07, 0.031, 3);
        $title = $this->measure(mb_strtoupper($this->t['title']), $this->display('dmserif'), 0.74, 0.24, 0.125, 4, 1.22);
        $gap = $sub['lines'] ? $this->y(0.018) : 0;
        [$top, $pad] = [$this->y(0.065), $this->y(0.030)];
        $bottom = $top + $title['height'] + $sub['height'] + $gap + 2 * $pad;
        foreach ([0.22, 0.78] as $x) {
            imagefilledrectangle($this->im, $this->x($x), 0, $this->x($x + 0.008), $top, $this->color($this->im, $this->c['night']));
        }
        $this->rounded($this->im, $this->x(0.065), $top, $this->x(0.935), $bottom, $this->x(0.05), $this->color($this->im, $yellow));
        $this->rounded($this->im, $this->x(0.078), $top + $this->x(0.013), $this->x(0.922), $bottom - $this->x(0.013), $this->x(0.04), $this->color($this->im, $board));
        $y = $this->write($title, 0.5, $top + $pad, $yellow, 'center', '#ffffff');
        $this->write($sub, 0.5, $y + $gap, '#ffffff', 'center');
        $this->pill($this->t['author'], 0.930, $yellow, $this->c['night']);
    }

    /** One big character, the title arching over its head. */
    private function hero(): void
    {
        $this->put($this->fit($this->art, $this->w, $this->h), 0, 0);
        $this->shade($this->im, $this->c['night'], 0, $this->y(0.45), 0.55, 0);
        $font = str_contains($this->f['heading'], 'sniglet') ? $this->f['heading'] : BookCatalog::fontFile('chewy');
        $m = $this->measure($this->t['title'], $font, 0.82, 0.28, 0.170, 3, 1.20);
        $y = $this->y(0.055);
        $letters = [];
        foreach ($m['lines'] as $k => $line) {
            $width = $this->width($line, $font, $m['size']);
            foreach (mb_str_split($line) as $i => $ch) {
                if ($ch === ' ') {
                    continue;
                }
                $before = $this->width(mb_substr($line, 0, $i).'|', $font, $m['size']) - $this->width('|', $font, $m['size']);
                // -1 at the left end of the line, 1 at the right: the ends hang lower and lean out
                $side = $width ? 2 * ($before + $this->width($ch, $font, $m['size']) / 2) / $width - 1 : 0;
                $letters[] = [$ch, (int) ($this->w / 2 - $width / 2 + $before), (int) ($y + $m['size'] + $k * $m['step'] + $side * $side * $m['size'] * 0.32), -$side * 9];
            }
        }
        foreach ([[$this->c['night'], 0.11], ['#ffffff', 0]] as [$color, $edge]) {
            foreach ($letters as [$ch, $x, $base, $angle]) {
                for ($a = 0; $a < ($edge ? 20 : 1); $a++) {
                    $r = $m['size'] * $edge;
                    imagettftext($this->im, $m['size'], $angle, (int) ($x + cos($a * M_PI / 10) * $r), (int) ($base + sin($a * M_PI / 10) * $r), $this->color($this->im, $color), $font, $ch);
                }
            }
        }
        // A long subtitle wraps inside its own label instead of shrinking to one thin line
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.74, 0.09, 0.036, 3, 1.3);
        if ($sub['lines']) {
            $top = $y + $m['height'] + $this->y(0.055);
            $half = (int) (max(array_map(fn ($l) => $this->width($l, $sub['font'], $sub['size']), $sub['lines'])) / 2) + $this->x(0.035);
            $this->rounded($this->im, $this->x(0.5) - $half, $top, $this->x(0.5) + $half, $top + $sub['height'] + $this->y(0.022), $this->x(0.035), $this->color($this->im, $this->c['glow']));
            $this->write($sub, 0.5, $top + $this->y(0.011), $this->c['night'], 'center');
        }
        $this->pill($this->t['author'], 0.935, $this->c['paper'], $this->c['primary']);
    }

    /** Solid blocks of colour: title above, picture and a single mark below. */
    private function blocks(): void
    {
        $this->fill($this->c['primary']);
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.84, 0.075, 0.032, 3);
        $title = $this->measure($this->t['title'], $this->display('lato-b'), 0.86, 0.34 - $sub['height'] / $this->h * 0.5, 0.165, 4, 1.20);
        $y = $this->write($title, 0.07, $this->y(0.065), '#ffffff', 'left', $this->c['glow']);
        $y = $this->write($sub, 0.072, $y + $this->y(0.022), '#ffffff');
        $top = max($this->y(0.47), $y + $this->y(0.035));
        $this->put($this->fit($this->art, $this->x(0.68), $this->y(0.90) - $top), 0, $top);
        imagefilledrectangle($this->im, $this->x(0.68), $top, $this->w, $this->y(0.90), $this->color($this->im, $this->c['accent']));
        $middle = intdiv($top + $this->y(0.90), 2);
        imagefilledellipse($this->im, $this->x(0.84), $middle, $this->x(0.20), $this->x(0.20), $this->color($this->im, $this->c['paper']));
        imagefilledrectangle($this->im, 0, $this->y(0.90), $this->w, $this->h, $this->color($this->im, $this->c['paper']));
        $this->tracked($this->t['author'], 0.07, 0.962, 0.026, $this->c['primary']);
    }

    // ── Type ────────────────────────────────────────────────────────────

    /** The style's own title face; without one, the face of the chapter headings. */
    private function display(?string $name = null): string
    {
        return $name ? BookCatalog::fontFile($name) : $this->f['heading'];
    }

    /** Centred title and subtitle between two heights. */
    private function heading(string $font, float $from, float $to, string $color, string $hot, float $size, bool $upper = false): void
    {
        $sub = $this->measure($this->t['subtitle'], $this->f['bold'], 0.78, 0.075, 0.031, 3);
        $gap = $sub['lines'] ? $this->y(0.016) : 0;
        $title = $this->measure($upper ? mb_strtoupper($this->t['title']) : $this->t['title'], $font, 0.84, $to - $from - ($sub['height'] + $gap) / $this->h, $size, 4);
        $y = $this->y($from) + (int) (($this->y($to - $from) - $title['height'] - $sub['height'] - $gap) / 2);
        $y = $this->write($title, 0.5, $y, $color, 'center', $hot);
        $this->write($sub, 0.5, $y + $gap, $color, 'center');
    }

    /** Largest setting of a text in a box. Widths are shares of the page width, $maxH of its height. */
    private function measure(string $text, string $font, float $maxW, float $maxH, float $size, int $maxLines, float $leading = 1.36): array
    {
        if ($text === '') {
            return ['lines' => [], 'size' => 0, 'font' => $font, 'step' => 0, 'height' => 0];
        }
        $room = $this->x($maxW);
        $size = (int) ($this->w * $size);
        do {
            [$lines, $size] = $this->fitText($text, $font, $room, $size, 1, $maxLines);
            $height = (int) ($size * 1.25 + (count($lines) - 1) * $size * $leading);
        } while ($height > $this->y($maxH) && $size > $this->w * 0.016 && ($size = (int) floor($size * 0.95)));

        // The narrowest box with as many lines leaves no single word behind
        for ($w = $room; $w > $room * 0.4; $w -= max(1, (int) ($room * 0.02))) {
            [$even, $same] = $this->fitText($text, $font, $w, $size, $size * 3, count($lines));
            if ($same !== $size || count($even) !== count($lines) || max(array_map(fn ($l) => $this->width($l, $font, $size), $even)) > $w) {
                break;
            }
            $lines = $even;
        }

        return ['lines' => $lines, 'size' => $size, 'font' => $font, 'step' => $size * $leading, 'height' => $height];
    }

    /** Draws a measured text from $y down and returns where it ends. The stressed words get the second colour. */
    private function write(array $m, float $x, int $y, string $color, string $align = 'left', ?string $hot = null): int
    {
        $plain = fn ($s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $stress = $hot ? array_filter(array_map($plain, preg_split('/\s+/u', $this->t['emphasis']))) : [];
        foreach ($m['lines'] as $i => $line) {
            $left = $align === 'center' ? $this->x($x) - $this->width($line, $m['font'], $m['size']) / 2 : $this->x($x);
            $done = '';
            foreach (explode(' ', $line) as $word) {
                $at = $done === '' ? 0 : $this->width($done.'|', $m['font'], $m['size']) - $this->width('|', $m['font'], $m['size']);
                imagettftext($this->im, $m['size'], 0, (int) ($left + $at), (int) ($y + $m['size'] + $i * $m['step']),
                    $this->color($this->im, in_array($plain($word), $stress, true) ? $hot : $color), $m['font'], $word);
                $done .= $word.' ';
            }
        }

        return $y + $m['height'];
    }

    /** The first of these colours, other than the text's own, that can be read on $back. */
    private function readable(array $colors, string $back, string $own): ?string
    {
        foreach ($colors as $c) {
            if ($c !== $own && self::contrast($c, $back) >= 2.8 && self::contrast($c, $own) >= 1.5) {
                return $c;
            }
        }

        return null;
    }

    /** Small spaced capitals. $y is the baseline. */
    private function tracked(string $text, float $x, float $y, float $size, string $color, bool $center = false): void
    {
        $chars = mb_str_split(mb_strtoupper($text));
        for ($size = $this->w * $size; ; $size *= 0.94) {
            $widths = array_map(fn ($c) => $this->width($c === ' ' ? 'i' : $c, $this->f['bold'], $size) + $size * 0.26, $chars);
            if (array_sum($widths) <= $this->w * 0.84) {
                break;
            }
        }
        $at = $this->x($x) - ($center ? array_sum($widths) / 2 : 0);
        foreach ($chars as $i => $c) {
            imagettftext($this->im, $size, 0, (int) $at, $this->y($y), $this->color($this->im, $color), $this->f['bold'], $c);
            $at += $widths[$i];
        }
    }

    private function fitOne(string $text, string $font, float $maxW, float $size): int
    {
        return $this->fitText($text, $font, $this->x($maxW), (int) ($this->w * $size), 1, 1)[1];
    }

    private function pill(string $text, float $y, string $back, string $ink): void
    {
        $size = $this->fitOne($text, $this->f['bold'], 0.76, 0.034);
        $half = (int) ($this->width($text, $this->f['bold'], $size) / 2 + $size * 1.3);
        [$cx, $cy] = [$this->x(0.5), $this->y($y)];
        $this->rounded($this->im, $cx - $half, $cy - (int) ($size * 1.25), $cx + $half, $cy + (int) ($size * 1.25), (int) ($size * 1.25), $this->color($this->im, $back));
        $this->textAt($this->im, $text, $this->f['bold'], $size, $cx, $cy + (int) ($size * 0.48), $this->color($this->im, $ink));
    }

    /** One torn strip of paper with a line of text; returns the height it takes. */
    private function strip(string $text, string $font, int $size, float $cx, int $y, float $angle, string $back, string $ink, int $seed): int
    {
        [$w, $h] = [$this->width($text, $font, $size) + (int) ($size * 1.3), (int) ($size * 1.75)];
        $pad = (int) ($size * 0.3);
        mt_srand($seed * 97 + mb_strlen($text));
        $edge = [];
        $n = 46;
        for ($i = 0; $i <= $n; $i++) {
            array_push($edge, $pad + (int) ($w * $i / $n), $pad + mt_rand(0, (int) ($size * 0.10)));
        }
        for ($i = $n; $i >= 0; $i--) {
            array_push($edge, $pad + (int) ($w * $i / $n), $pad + $h - mt_rand(0, (int) ($size * 0.10)));
        }
        mt_srand();
        $shadow = $edge;
        foreach ([[true, '#000000', $shadow], [false, $back, $edge]] as [$isShadow, $color, $points]) {
            $s = imagecreatetruecolor($w + 2 * $pad, $h + 2 * $pad);
            imagealphablending($s, false);
            $clear = imagecolorallocatealpha($s, 0, 0, 0, 127);
            imagefill($s, 0, 0, $clear);
            imagefilledpolygon($s, $points, $isShadow ? imagecolorallocatealpha($s, 0, 0, 0, 84) : $this->color($s, $color));
            if (! $isShadow) {
                imagealphablending($s, true);
                $this->textAt($s, $text, $font, $size, $pad + intdiv($w, 2), $pad + (int) ($h / 2 + $size * 0.47), $this->color($s, $ink));
            }
            $s = imagerotate($s, $angle, $clear);
            $move = $isShadow ? (int) ($size * 0.09) : 0;
            imagecopy($this->im, $s, max((int) ($this->w * 0.01), min($this->x($cx) - intdiv(imagesx($s), 2), $this->w - imagesx($s) - (int) ($this->w * 0.01))) + $move, $y - $pad + $move, 0, 0, imagesx($s), imagesy($s));
        }

        return (int) ($h * 1.02);
    }

    /** Soft light behind a centred title. */
    private function glow(array $m, int $y): void
    {
        $k = 8;
        [$w, $h] = [intdiv($this->w, $k), intdiv($this->h, $k)];
        $s = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($s, 255, 255, 255);
        foreach ($m['lines'] as $i => $line) {
            $this->textAt($s, $line, $m['font'], $m['size'] / $k, intdiv($w, 2), (int) (($y + $m['size'] + $i * $m['step']) / $k), $white);
        }
        for ($i = 0; $i < 14; $i++) {
            imagefilter($s, IMG_FILTER_GAUSSIAN_BLUR);
        }
        [$r, $g, $b] = self::rgb($this->c['glow']);
        $light = imagecreatetruecolor($w, $h);
        imagealphablending($light, false);
        for ($i = 0; $i < $h; $i++) {
            for ($j = 0; $j < $w; $j++) {
                $a = min(1, (imagecolorat($s, $j, $i) & 255) / 255 * 1.5) * 0.72;
                imagesetpixel($light, $j, $i, imagecolorallocatealpha($light, $r, $g, $b, (int) (127 * (1 - $a))));
            }
        }
        imagecopyresampled($this->im, $light, 0, 0, 0, 0, $this->w, $this->h, $w, $h);
    }

    // ── Shapes ──────────────────────────────────────────────────────────

    private function x(float $share): int
    {
        return (int) round($this->w * $share);
    }

    private function y(float $share): int
    {
        return (int) round($this->h * $share);
    }

    private function fill(string $hex): void
    {
        imagefill($this->im, 0, 0, $this->color($this->im, $hex));
    }

    private function put(GdImage $picture, int $x, int $y): void
    {
        imagecopy($this->im, $picture, $x, $y, 0, 0, imagesx($picture), imagesy($picture));
    }

    private function bar(float $x1, float $y1, float $x2, float $y2, string $hex): void
    {
        imagefilledrectangle($this->im, $this->x($x1), $this->y($y1), $this->x($x2), $this->y($y2), $this->color($this->im, $hex));
    }

    private function diamond(float $x, float $y, float $r, string $hex): void
    {
        [$x, $y, $r] = [$this->x($x), $this->y($y), $this->x($r)];
        imagefilledpolygon($this->im, [$x, $y - $r, $x + $r, $y, $x, $y + $r, $x - $r, $y], $this->color($this->im, $hex));
    }

    private function slant(float $left, float $right, string $hex): void
    {
        imagefilledpolygon($this->im, [0, $this->y($left), $this->w, $this->y($right), $this->w, $this->h, 0, $this->h], $this->color($this->im, $hex));
    }

    /** Circle in one colour or filled with a picture. */
    private function disc(float $cx, float $cy, float $d, ?string $hex, ?GdImage $picture = null): void
    {
        // Sized for a book page: on a wider cover, such as the shop's 3:4, it would grow into the title
        [$cx, $cy, $r] = [$this->x($cx), $this->y($cy), (int) ($this->w * min(1, $this->h / $this->w / 1.5) * $d / 2)];
        if (! $picture) {
            imagefilledellipse($this->im, $cx, $cy, 2 * $r, 2 * $r, $this->color($this->im, $hex));

            return;
        }
        $picture = $this->fit($picture, 2 * $r, 2 * $r);
        for ($i = 0; $i < 2 * $r; $i++) {
            $half = (int) sqrt(max(0, $r * $r - ($i - $r) ** 2));
            imagecopy($this->im, $picture, $cx - $half, $cy - $r + $i, $r - $half, $i, 2 * $half, 1);
        }
    }

    /** Window with a round top, in one colour or filled with a picture. */
    private function archShape(float $x1, float $x2, float $top, float $bottom, ?GdImage $picture, ?string $hex = null): void
    {
        [$x1, $x2, $top, $bottom] = [$this->x($x1), $this->x($x2), $this->y($top), $this->y($bottom)];
        $r = intdiv($x2 - $x1, 2);
        $picture = $picture ? $this->fit($picture, 2 * $r, $bottom - $top) : null;
        for ($i = 0; $i < $bottom - $top; $i++) {
            $half = $i >= $r ? $r : (int) sqrt($r * $r - ($r - $i) ** 2);
            $picture
                ? imagecopy($this->im, $picture, $x1 + $r - $half, $top + $i, $r - $half, $i, 2 * $half, 1)
                : imagefilledrectangle($this->im, $x1 + $r - $half, $top + $i, $x1 + $r + $half, $top + $i, $this->color($this->im, $hex));
        }
    }
}
