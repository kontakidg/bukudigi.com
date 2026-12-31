<?php

namespace App\Services;

use App\Models\BookCoverStyle;
use App\Models\BookProject;
use App\Models\Setting;
use App\Support\BookCatalog;
use App\Support\DrawsPictures;
use GdImage;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pictures for a book. KIE paints; this class crops to the page size at print
 * resolution, sets the title on the cover with the book's own fonts, and draws charts.
 */
class BookArtService
{
    use DrawsPictures;

    private const DPI = 300;

    /** The cover picture as it was painted, before any words were set on it. */
    private const RAW = 'cover-art.jpg';

    public function __construct(
        private KieImageService $kie,
        private BookHistoryService $history,
        private BookWriterService $writer,
        private BookCoverDesigner $covers,
    ) {}

    // ── KIE ─────────────────────────────────────────────────────────────

    /** Front and back cover. Returns false if KIE gave no picture and the plain designed cover was used. */
    public function makeCover(BookProject $p): bool
    {
        // Only the words changed: the picture that was paid for stays
        if (isset($p->images['cover']) && is_file($p->path(self::RAW))) {
            $this->setCover($p, $this->open(file_get_contents($p->path(self::RAW))));

            return $p->images['cover'] === 'kie';
        }

        $style = $this->history->coverStyle($p);
        $saved = BookCoverStyle::fromChoice($p->design['cover_style'] ?? null);
        $this->wear($p, $saved);
        $medium = $saved->medium ?? BookCatalog::COVER_STYLES[$style]['medium'];
        $concept = $this->writer->coverConcept($p, $style, $medium);
        $this->remember($p, ['style' => $style, 'medium' => $medium, 'cover_font' => $saved->font ?? $p->design['font'],
            'concept' => $concept['idea'], 'emphasis' => $concept['emphasis']]);

        $painted = $this->drawCover($p);
        // The picture itself is compared too: a new idea can still give a familiar cover
        if ($painted && $this->history->coverTwin($p)) {
            $painted = $this->drawCover($p, ' Make it look nothing like a common cover on this topic: an unexpected viewpoint, an off-centre composition and another time of day.');
        }
        BookCoverStyle::keep($p);

        return $painted;
    }

    /** A saved look brings its colours to the whole book; any other choice gives the book's own back. */
    private function wear(BookProject $p, ?BookCoverStyle $saved): void
    {
        $plan = $p->plan;
        $own = $plan['own_palette'] ?? $plan['palette'];
        unset($plan['own_palette']);
        if ($saved) {
            $plan['own_palette'] = $own;
        }
        $plan['palette'] = $saved->palette ?? $own;
        $p->update(['plan' => $plan]);
    }

    private function drawCover(BookProject $p, string $extra = ''): bool
    {
        $style = BookCatalog::COVER_STYLES[$p->images['style']];
        $result = $this->paint($p, "Book cover artwork. {$p->images['concept']}{$extra} Composition: {$style['compose']}", $style['ratio']);
        if ($result) {
            $art = $this->open($result['bytes']);
            $this->remember($p, ['reference' => $result['url']]);
        } else {
            [$w, $h] = $this->coverSize($p);
            $art = $this->plainArt($p, $w, $h);
        }
        $this->save($art, $p->path(self::RAW), 92);
        $this->setCover($p, $art);
        $this->remember($p, ['cover' => $result ? 'kie' : 'plain']);

        return (bool) $result;
    }

    private function setCover(BookProject $p, GdImage $art): void
    {
        [$w, $h] = $this->coverSize($p);
        $this->save($this->backdrop($p, $this->fit($art, $w, $h)), $p->path('back.jpg'), 86);
        $cover = $this->compose($p, $art, $w, $h);
        $this->save($cover, $p->path('cover.jpg'), 92);
        $this->save($this->fit($cover, 360, (int) round(360 * $h / $w)), $p->path('thumb.jpg'), 84);
        $this->remember($p, ['text' => $p->coverText()]);
    }

    /**
     * The cover for the shop, which shows covers at 3:4. A book page is taller, so cropping
     * the print cover would cut off the title and the author: it is laid out again instead.
     */
    public function shopCover(BookProject $p): string
    {
        $raw = $p->path(self::RAW);
        if (is_file($raw)) {
            $im = imagescale($this->compose($p, $this->open(file_get_contents($raw)), 1500, 2000), 1000);
        } else {
            $im = imagescale($this->open(file_get_contents($p->path('cover.jpg'))), 1000);
        }
        ob_start();
        imagejpeg($im, null, 85);

        return ob_get_clean();
    }

    private function compose(BookProject $p, GdImage $art, int $w, int $h): GdImage
    {
        return $this->covers->compose($p->images['style'], $this->withoutSideBars($art), $w, $h, $p->plan['palette'], [
            'title' => $p->displayTitle(), 'subtitle' => $p->subtitle(), 'author' => $p->authorName(), 'emphasis' => $p->images['emphasis'] ?? '',
        ], BookCatalog::FONTS[$p->images['cover_font'] ?? $p->design['font']]);
    }

    /** The image service sometimes paints white bars down both sides; they are cut off. */
    private function withoutSideBars(GdImage $art): GdImage
    {
        [$w, $h] = [imagesx($art), imagesy($art)];
        $white = function (int $x) use ($art, $h) {
            for ($y = 0; $y < $h; $y += 8) {
                $c = imagecolorsforindex($art, imagecolorat($art, $x, $y));
                if (min($c['red'], $c['green'], $c['blue']) < 244) {
                    return false;
                }
            }

            return true;
        };
        $limit = (int) ($w * 0.15);
        for ($left = 0; $left < $limit && $white($left); $left++);
        for ($right = 0; $right < $limit && $white($w - 1 - $right); $right++);
        // One light side can be part of the picture; two bars with a clear edge are a frame
        if (min($left, $right) < $w * 0.02 || max($left, $right) >= $limit) {
            return $art;
        }

        return imagecrop($art, ['x' => $left + 2, 'y' => 0, 'width' => $w - $left - $right - 4, 'height' => $h]);
    }

    /** @return array{int,int} */
    private function coverSize(BookProject $p): array
    {
        $t = BookCatalog::TRIMS[$p->design['trim']];

        return [(int) round($t['w'] / 25.4 * self::DPI), (int) round($t['h'] / 25.4 * self::DPI)];
    }

    public function makeIllustration(BookProject $p, int $position, string $prompt): bool
    {
        // The cover art goes along as reference, so people and style look the same on every page
        $reference = $p->images['reference'] ?? null;
        $text = 'Illustration inside a book, one scene that fills the whole picture from edge to edge. '.$prompt;
        foreach ($p->plan['characters'] as $c) {
            if (mb_stripos($prompt, $c['name']) !== false) {
                $text .= " {$c['name']}: {$c['details']}.";
            }
        }
        $result = $this->paint($p, $text, '4:3', $reference ? [$reference] : []);
        if (! $result) {
            return false;
        }
        $this->save($this->fit($this->open($result['bytes']), 2000, 1500), $p->path("art-{$position}.jpg"), 88);

        return true;
    }

    private function paint(BookProject $p, string $prompt, string $ratio, array $references = []): ?array
    {
        // The pictures inside follow the cover, so the book is one piece
        $style = BookCatalog::ILLUSTRATION_MEDIA[$p->design['illustration_style']]
            ?? $p->images['medium'] ?? BookCatalog::COVER_STYLES[$p->images['style'] ?? '']['medium'] ?? $p->plan['visual_style'];
        $c = $p->plan['palette'];
        $prompt .= " Style: {$style}. Colours built around {$c['primary']} and {$c['accent']}."
            .($p->isKids() ? ' Warm, gentle, safe for young children.' : '')
            .($references ? ' Keep the same art style and the same character looks as the reference picture, but a new scene and composition.' : '')
            .' Original design, no existing characters or brands. No text, letters, numbers, colour samples, logo, watermark, frame or border.';
        $prompt = self::withoutCodes($prompt);

        $model = (string) Setting::get('book_image_model');
        $model = isset(BookCatalog::IMAGE_MODELS[$model]) ? $model : array_key_first(BookCatalog::IMAGE_MODELS);

        for ($try = 0; $try < 2; $try++) {
            $result = $this->kie->generate($prompt, $ratio, $model, $references, 270);
            if ($result && @getimagesizefromstring($result['bytes'])) {
                $usage = $p->usage ?? [];
                $usage['images'] = ($usage['images'] ?? 0) + 1;
                $p->update(['usage' => $usage]);

                return $result;
            }
            $references = []; // an expired reference address must not cost us the picture
        }
        Log::warning('[BookArt] KIE returned no image', ['project' => $p->id]);

        return null;
    }

    private function remember(BookProject $p, array $values): void
    {
        $p->update(['images' => $values + ($p->images ?? [])]);
    }

    // ── Backgrounds ─────────────────────────────────────────────────────

    /** Back cover: the same art, blurred and tinted, so front, inside and back belong together. */
    private function backdrop(BookProject $p, GdImage $art): GdImage
    {
        [$w, $h] = [imagesx($art), imagesy($art)];
        $small = $this->fit($art, 60, (int) round(60 * $h / $w));
        for ($i = 0; $i < 6; $i++) {
            imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imageflip($small, IMG_FLIP_HORIZONTAL);
        $back = imagecreatetruecolor((int) ($w / 2), (int) ($h / 2));
        imagecopyresampled($back, $small, 0, 0, 0, 0, imagesx($back), imagesy($back), imagesx($small), imagesy($small));
        $this->shade($back, self::mix(self::deep($p->plan['palette']['primary']), '#000000', 0.25), 0, imagesy($back), 0.80, 0.90);

        return $back;
    }

    /** Used when KIE is unavailable: rings in the book's colours, placed differently for every book. */
    private function plainArt(BookProject $p, int $w, int $h): GdImage
    {
        $im = imagecreatetruecolor($w, $h);
        $primary = self::deep($p->plan['palette']['primary']);
        for ($y = 0; $y < $h; $y++) {
            imageline($im, 0, $y, $w, $y, $this->color($im, self::mix($primary, $p->plan['palette']['accent'], 0.55 * $y / $h)));
        }
        [$r, $g, $b] = self::rgb(self::light($p->plan['palette']['accent']));
        $ring = imagecolorallocatealpha($im, $r, $g, $b, 112);
        $seed = crc32('cover'.$p->id);
        [$x, $y] = [(int) ($w * (0.1 + 0.8 * ($seed % 97) / 96)), (int) ($h * (0.5 + 0.3 * ($seed % 89) / 88))];
        $step = (int) ($w * (0.09 + 0.09 * ($seed % 83) / 82));
        for ($d = (int) ($w * 1.3); $d > $w * 0.1; $d -= $step) {
            imagefilledellipse($im, $x, $y, $d, $d, $ring);
        }

        return $im;
    }

    // ── Charts ──────────────────────────────────────────────────────────

    /** Draws at double size and scales down, which gives GD smooth edges. Returns [file, width/height]. */
    public function chart(BookProject $p, array $chart, string $file): array
    {
        $s = 2;
        $w = 1500 * $s;
        $font = BookCatalog::FONTS[$p->design['font']]['body'];
        [$regular, $bold] = [BookCatalog::fontFile($font), BookCatalog::fontFile($font.'-b')];
        $colors = self::chartColors($p->plan['palette'], count($chart['items']));

        $h = match ($chart['chart']) {
            'pie' => max(720, 180 + 96 * count($chart['items'])) * $s,
            'bar' => (70 + 118 * count($chart['items'])) * $s,
            default => 820 * $s,
        };
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imageantialias($im, false);

        match ($chart['chart']) {
            'pie' => $this->pie($im, $chart, $colors, $regular, $bold, $s),
            'bar' => $this->bars($im, $chart, $colors, $regular, $bold, $s),
            default => $this->line($im, $chart, $colors, $regular, $bold, $s),
        };

        $out = imagecreatetruecolor($w / $s, $h / $s);
        imagecopyresampled($out, $im, 0, 0, 0, 0, $w / $s, $h / $s, $w, $h);
        imagepng($out, $file, 8);

        return [$file, $w / $h];
    }

    private function pie(GdImage $im, array $chart, array $colors, string $regular, string $bold, int $s): void
    {
        [$w, $h] = [imagesx($im), imagesy($im)];
        $white = imagecolorallocate($im, 255, 255, 255);
        $ink = imagecolorallocate($im, 38, 38, 46);
        $total = array_sum(array_column($chart['items'], 'value'));
        $top = array_search(max(array_column($chart['items'], 'value')), array_column($chart['items'], 'value'), true);

        $d = 600 * $s;
        [$cx, $cy] = [360 * $s, (int) ($h / 2)];
        $angle = -90.0;
        $labels = [];
        foreach ($chart['items'] as $i => $item) {
            $sweep = 360 * $item['value'] / $total;
            $mid = deg2rad($angle + $sweep / 2);
            // The largest part steps out of the ring
            $out = $i === $top && $sweep < 330 ? 20 * $s : 0;
            [$x, $y] = [$cx + (int) (cos($mid) * $out), $cy + (int) (sin($mid) * $out)];
            $this->slice($im, $x, $y, $d / 2, $angle, $angle + $sweep, $this->color($im, $colors[$i]), $white, $sweep < 359 ? 4 * $s : 0);
            if ($sweep >= 20) {
                $labels[] = [$x + cos($mid) * $d * 0.375, $y + sin($mid) * $d * 0.375, $item['value'] / $total, $colors[$i]];
            }
            $angle += $sweep;
        }
        // Hole with a pale ring, holding the largest share
        imagefilledellipse($im, $cx, $cy, (int) ($d * 0.54), (int) ($d * 0.54), $this->color($im, self::mix($colors[$top], '#ffffff', 0.86)));
        imagefilledellipse($im, $cx, $cy, (int) ($d * 0.49), (int) ($d * 0.49), $white);
        $share = round(100 * $chart['items'][$top]['value'] / $total).'%';
        $this->textAt($im, $share, $bold, 62 * $s, $cx, $cy + 8 * $s, $this->color($im, self::deep($colors[$top])));
        [$name] = $this->fitText($chart['items'][$top]['label'], $regular, (int) ($d * 0.36), 22 * $s, 22 * $s, 2);
        foreach (array_slice($name, 0, 2) as $k => $l) {
            $this->textAt($im, $l, $regular, 22 * $s, $cx, $cy + (62 + 32 * $k) * $s, $ink);
        }
        foreach ($labels as [$x, $y, $part, $color]) {
            $this->textAt($im, round(100 * $part).'%', $bold, 25 * $s, (int) $x, (int) $y + 10 * $s, self::luminance($color) > 0.36 ? $ink : $white);
        }

        // Legend: colour, name, value
        $step = 96 * $s;
        $y = (int) ($h / 2 - $step * count($chart['items']) / 2);
        $x = 760 * $s;
        foreach ($chart['items'] as $i => $item) {
            $this->rounded($im, $x, $y + 22 * $s, $x + 50 * $s, $y + 72 * $s, 13 * $s, $this->color($im, $colors[$i]));
            $value = $this->number($item['value'], $chart['unit']);
            $vw = $this->width($value, $bold, 30 * $s);
            [$lines, $size] = $this->fitText($item['label'], $regular, $w - $x - 110 * $s - $vw, 29 * $s, 22 * $s, 2);
            $ty = $y + (int) (47 * $s + $size * 0.42 - (count($lines) - 1) * $size * 0.66);
            foreach ($lines as $k => $l) {
                imagettftext($im, $size, 0, $x + 74 * $s, (int) ($ty + $k * $size * 1.32), $ink, $regular, $l);
            }
            imagettftext($im, 30 * $s, 0, $w - $vw - 14 * $s, $y + 60 * $s, $ink, $bold, $value);
            if ($i < count($chart['items']) - 1) {
                imagefilledrectangle($im, $x, $y + $step - $s, $w - 14 * $s, $y + $step, $this->color($im, '#e4e4ea'));
            }
            $y += $step;
        }
    }

    private function bars(GdImage $im, array $chart, array $colors, string $regular, string $bold, int $s): void
    {
        $w = imagesx($im);
        $ink = imagecolorallocate($im, 38, 38, 46);
        $max = max(array_column($chart['items'], 'value'));
        $room = max(array_map(fn ($i) => $this->width($this->number($i['value'], $chart['unit']), $bold, 30 * $s), $chart['items'])) + 40 * $s;
        $y = 30 * $s;
        foreach ($chart['items'] as $item) {
            [$lines, $size] = $this->fitText($item['label'], $regular, $w - 20 * $s, 28 * $s, 20 * $s, 1);
            imagettftext($im, $size, 0, 4 * $s, $y + 34 * $s, $ink, $regular, $lines[0]);
            $full = $w - $room;
            $this->rounded($im, 0, $y + 50 * $s, $full, $y + 88 * $s, 19 * $s, $this->color($im, self::mix($colors[0], '#ffffff', 0.88)));
            $len = max(38 * $s, (int) ($full * $item['value'] / $max));
            $this->rounded($im, 0, $y + 50 * $s, $len, $y + 88 * $s, 19 * $s, $this->color($im, $item['value'] == $max ? $colors[1] : $colors[0]));
            imagettftext($im, 30 * $s, 0, $full + 22 * $s, $y + 81 * $s, $ink, $bold, $this->number($item['value'], $chart['unit']));
            $y += 118 * $s;
        }
    }

    private function line(GdImage $im, array $chart, array $colors, string $regular, string $bold, int $s): void
    {
        [$w, $h] = [imagesx($im), imagesy($im)];
        $ink = imagecolorallocate($im, 38, 38, 46);
        $grid = $this->color($im, '#e4e4ea');
        $n = count($chart['items']);
        $max = max(array_column($chart['items'], 'value')) * 1.12;
        [$left, $right, $top, $bottom] = [90 * $s, $w - 90 * $s, 90 * $s, $h - 110 * $s];
        for ($i = 0; $i <= 4; $i++) {
            $y = (int) ($bottom - ($bottom - $top) * $i / 4);
            imagefilledrectangle($im, 0, $y, $w, $y + 2 * $s, $grid);
        }
        $pts = [];
        foreach ($chart['items'] as $i => $item) {
            $pts[] = [(int) ($left + ($right - $left) * $i / max(1, $n - 1)), (int) ($bottom - ($bottom - $top) * $item['value'] / $max)];
        }
        $area = array_merge([$pts[0][0], $bottom], ...$pts);
        imagefilledpolygon($im, array_merge($area, [end($pts)[0], $bottom]), $this->color($im, self::mix($colors[0], '#ffffff', 0.85)));
        $stroke = $this->color($im, $colors[0]);
        for ($i = 1; $i < $n; $i++) {
            $this->thick($im, $pts[$i - 1], $pts[$i], 9 * $s, $stroke);
        }
        // Names share the axis: skip some when they would run into each other
        $cell = ($right - $left) / max(1, $n - 1);
        $widest = max(array_map(fn ($i) => $this->width($i['label'], $regular, 24 * $s), $chart['items']));
        $every = (int) max(1, ceil(($widest + 24 * $s) / $cell));
        foreach ($pts as $i => [$x, $y]) {
            imagefilledellipse($im, $x, $y, 30 * $s, 30 * $s, $this->color($im, $colors[1]));
            imagefilledellipse($im, $x, $y, 14 * $s, 14 * $s, imagecolorallocate($im, 255, 255, 255));
            if ($i % $every === 0) {
                foreach ([[$this->number($chart['items'][$i]['value'], $chart['unit']), $bold, 26, $y - 34 * $s], [$chart['items'][$i]['label'], $regular, 24, $bottom + 60 * $s]] as [$t, $f, $z, $ty]) {
                    $half = $this->width($t, $f, $z * $s) / 2;
                    $this->textAt($im, $t, $f, $z * $s, (int) min(max($x, $half + 4), $w - $half - 4), $ty, $ink);
                }
            }
        }
    }

    // ── Colour ──────────────────────────────────────────────────────────

    /** @return string[] distinct colours led by the book's own two */
    public static function chartColors(array $palette, int $n): array
    {
        $primary = self::deep($palette['primary']);
        $accent = self::contrast($palette['accent'], '#ffffff') < 1.6 ? self::mix($palette['accent'], '#000000', 0.25) : $palette['accent'];
        $all = [$primary, $accent, self::mix($primary, '#ffffff', 0.45), self::mix($accent, '#000000', 0.38),
            self::mix($primary, $accent, 0.5), self::mix($accent, '#ffffff', 0.5), self::mix($primary, '#ffffff', 0.7)];
        while (count($all) < $n) {
            $all[] = $all[count($all) - 7];
        }

        return array_slice($all, 0, max(2, $n));
    }

    // ── GD helpers ──────────────────────────────────────────────────────

    private function open(string $bytes): GdImage
    {
        return @imagecreatefromstring($bytes) ?: throw new RuntimeException('Layanan gambar mengirim file yang bukan gambar.');
    }

    private function save(GdImage $im, string $file, int $quality): void
    {
        imageresolution($im, self::DPI, self::DPI);
        imagejpeg($im, $file, $quality);
    }

    private function number(float $v, string $unit): string
    {
        $n = rtrim(rtrim(number_format($v, abs($v) < 100 ? 1 : 0, '.', ','), '0'), '.');
        $n = abs($v) >= 100 ? number_format($v, 0, '.', ',') : $n;

        return match (true) {
            $unit === '' => $n,
            $unit === '%' => $n.'%',
            in_array($unit, ['$', '€', '£', 'Rp', 'US$'], true) => $unit.$n,
            mb_strlen($unit) <= 8 => "$n $unit",
            default => $n,
        };
    }

    private function slice(GdImage $im, int $cx, int $cy, float $r, float $a, float $b, int $color, int $gap, int $gapWidth): void
    {
        $points = [$cx, $cy];
        $steps = max(2, (int) ceil(($b - $a) * 2));
        for ($i = 0; $i <= $steps; $i++) {
            $t = deg2rad($a + ($b - $a) * $i / $steps);
            array_push($points, (int) round($cx + cos($t) * $r), (int) round($cy + sin($t) * $r));
        }
        imagefilledpolygon($im, $points, $color);
        if ($gapWidth) {
            foreach ([$a, $b] as $edge) {
                $t = deg2rad($edge);
                $this->thick($im, [$cx, $cy], [(int) ($cx + cos($t) * ($r + 2)), (int) ($cy + sin($t) * ($r + 2))], $gapWidth, $gap);
            }
        }
    }

    private function thick(GdImage $im, array $p, array $q, int $width, int $color): void
    {
        $len = max(1, hypot($q[0] - $p[0], $q[1] - $p[1]));
        $dx = ($q[1] - $p[1]) / $len * $width / 2;
        $dy = ($p[0] - $q[0]) / $len * $width / 2;
        imagefilledpolygon($im, array_map('intval', [$p[0] + $dx, $p[1] + $dy, $q[0] + $dx, $q[1] + $dy, $q[0] - $dx, $q[1] - $dy, $p[0] - $dx, $p[1] - $dy]), $color);
        imagefilledellipse($im, (int) $q[0], (int) $q[1], $width, $width, $color);
    }

}
