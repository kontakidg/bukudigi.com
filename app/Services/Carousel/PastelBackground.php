<?php

namespace App\Services\Carousel;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Latar vektor pastel yang digambar sendiri dengan GD (tanpa layanan gambar AI).
 * Satu carousel memakai satu gaya + satu palet; posisi bentuk diacak per slide dari seed.
 * Bentuk ditaruh di tepi supaya bagian tengah tetap tenang untuk teks.
 */
class PastelBackground
{
    /** nama => [latar, warna 1, warna 2, warna 3, tinta (teks), aksen tua (label)] */
    public const PALETTES = [
        'lavender' => ['#F3EEFF', '#CDBDFF', '#FFD3E2', '#BFE3FF', '#2B2156', '#6D4AFF'],
        'peach' => ['#FFF1E8', '#FFC9A9', '#FFE29A', '#FFB7B7', '#4A2316', '#C2501F'],
        'mint' => ['#EAF9F1', '#B4E8CF', '#D6F0A8', '#A9DEE0', '#123D33', '#13795B'],
        'sky' => ['#EBF5FF', '#B5D8FF', '#C9C4FF', '#B8EDE4', '#13315C', '#2462C4'],
        'rose' => ['#FFEFF4', '#FFC2D4', '#E9C7F5', '#FFDDBE', '#4D1730', '#C02D66'],
        'butter' => ['#FFF9E3', '#FFE58A', '#FFCBA4', '#CDE9A6', '#43350B', '#9A6B00'],
        'sage' => ['#F0F5EA', '#C6DBB4', '#F1D9B5', '#B7D5CC', '#24361F', '#4D7A3A'],
        'coral' => ['#FFF0EC', '#FFB8A8', '#FFD7A0', '#F7C1DC', '#4A1D17', '#C63F2B'],
        'aqua' => ['#E8FAFA', '#AEE6E8', '#BFD8FF', '#D9F2B4', '#0E3A42', '#0E7C86'],
        'lilac' => ['#FAEEFC', '#E5BEEF', '#C4C8FF', '#FFC9DD', '#3B1747', '#8A34A8'],
        'sand' => ['#FBF4EA', '#EBD2B0', '#D7DFB9', '#F4C4B0', '#3F2D19', '#9A5B22'],
        'periwinkle' => ['#EEF0FF', '#BCC5FF', '#FFD6EC', '#C5F0DA', '#1D2452', '#4353C9'],
    ];

    public const STYLES = [
        'blob' => 'Gumpalan organik',
        'gelombang' => 'Gelombang',
        'bukit' => 'Bukit & awan',
        'memphis' => 'Memphis',
        'lingkaran' => 'Lingkaran',
        'daun' => 'Dedaunan',
        'kotak' => 'Kotak miring',
        'sinar' => 'Sinar matahari',
        'titik' => 'Titik & kapsul',
        'bintang' => 'Bintang & bulan',
        'bunga' => 'Bunga',
        'sarang' => 'Segi enam',
    ];

    private const SCALE = 2;

    private \GdImage $img;

    private Randomizer $rng;

    private int $w;

    private int $h;

    private array $colors;

    public function render(string $style, string $palette, int $seed, int $width = 1080, int $height = 1350): \GdImage
    {
        $this->w = $width * self::SCALE;
        $this->h = $height * self::SCALE;
        $this->rng = new Randomizer(new Mt19937($seed));
        $this->colors = self::PALETTES[$palette] ?? self::PALETTES['lavender'];
        $this->img = imagecreatetruecolor($this->w, $this->h);
        imagealphablending($this->img, true);
        imagefill($this->img, 0, 0, $this->color(0));

        $method = 'style'.ucfirst(isset(self::STYLES[$style]) ? $style : 'blob');
        $this->{$method}();

        // Digambar 2x lalu diperkecil supaya tepi bentuk halus.
        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $this->img, 0, 0, 0, 0, $width, $height, $this->w, $this->h);
        unset($this->img);

        return $out;
    }

    private function styleBlob(): void
    {
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as $i => [$x, $y]) {
            $this->blob($x, $y, $this->float(.20, .34), 1 + $i % 3);
        }
        $this->scatterDots(14);
    }

    private function styleGelombang(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->wave(.80 + $i * .045, $this->float(.018, .035), $this->color($i), false);
        }
        foreach ([3, 1] as $i => $c) {
            $this->wave(.15 - $i * .05, $this->float(.012, .028), $this->color($c, 30), true);
        }
        $this->scatterDots(10);
    }

    private function styleBukit(): void
    {
        $this->circle($this->float(.7, .88), $this->float(.08, .14), .11, $this->color(2));
        for ($i = 0; $i < 4; $i++) {
            $x = $this->float(.05, .95);
            $y = $this->float(.04, .2);
            foreach ([[-.06, .012, .045], [0, -.01, .065], [.065, .012, .045]] as [$dx, $dy, $r]) {
                $this->circle($x + $dx, $y + $dy, $r, imagecolorallocate($this->img, 255, 255, 255));
            }
        }
        foreach ([1, 3, 2] as $i => $c) {
            $this->wave(.82 + $i * .055, $this->float(.03, .055), $this->color($c), false);
        }
    }

    private function styleMemphis(): void
    {
        foreach ($this->edgePoints(26) as $i => [$x, $y]) {
            $c = $this->color(1 + $i % 3);
            $size = $this->float(.03, .075);
            match ($i % 5) {
                0 => $this->circle($x, $y, $size, $c),
                1 => $this->ring($x, $y, $size, $size * .28, $c),
                2 => $this->polygon($x, $y, $size * 1.2, 3, $this->float(0, 360), $c),
                3 => $this->zigzag($x, $y, $size, $c),
                default => $this->plus($x, $y, $size, $this->float(0, 90), $c),
            };
        }
    }

    private function styleLingkaran(): void
    {
        foreach ([[0, 0], [1, 1], [1, .08], [0, .92]] as $i => [$x, $y]) {
            $r = $this->float(.14, .34);
            $this->circle($x, $y, $r, $this->color(1 + $i % 3, 25));
            $this->ring($x, $y, $r + .05, .012, $this->color(1 + ($i + 1) % 3));
        }
        $this->scatterDots(22);
    }

    private function styleDaun(): void
    {
        foreach ([[0, 0, 40], [1, 0, 140], [0, 1, -40], [1, 1, 220]] as $i => [$x, $y, $angle]) {
            for ($n = 0; $n < 6; $n++) {
                $a = $angle + ($n - 2.5) * 24 + $this->float(-8, 8);
                $len = $this->float(.14, .3);
                $this->leaf($x, $y, $len, $len * .2, $a, $this->color(1 + ($i + $n) % 3, 15));
            }
        }
        $this->scatterDots(12);
    }

    private function styleKotak(): void
    {
        foreach ($this->edgePoints(16) as $i => [$x, $y]) {
            $this->polygon($x, $y, $this->float(.06, .17), 4, $this->float(0, 90), $this->color(1 + $i % 3, 35));
        }
        $this->scatterDots(12);
    }

    private function styleSinar(): void
    {
        $cx = $this->rng->getInt(0, 1);
        $rays = $this->rng->getInt(12, 18);
        $step = 360 / $rays;
        for ($i = 0; $i < $rays; $i++) {
            $a = $i * $step + $this->float(-2, 2);
            $p = [$cx * $this->w, 0];
            foreach ([$a, $a + $step / 2] as $deg) {
                array_push($p, $cx * $this->w + cos(deg2rad($deg)) * $this->h * 1.6, sin(deg2rad($deg)) * $this->h * 1.6);
            }
            imagefilledpolygon($this->img, array_map('intval', $p), $this->color(1, 80));
        }
        $this->circle($cx, 0, .22, $this->color(2));
        $this->wave(.9, .025, $this->color(3), false);
        $this->wave(.945, .02, $this->color(1), false);
    }

    private function styleTitik(): void
    {
        $gap = $this->w / 18;
        foreach ([[0, 0], [1, 1]] as [$ox, $oy]) {
            for ($x = 1; $x <= 7; $x++) {
                for ($y = 1; $y <= 6; $y++) {
                    $px = $ox ? $this->w - $x * $gap : $x * $gap;
                    $py = $oy ? $this->h - $y * $gap : $y * $gap;
                    imagefilledellipse($this->img, (int) $px, (int) $py, (int) ($gap * .22), (int) ($gap * .22), $this->color(1));
                }
            }
        }
        foreach ([[1, .06], [0, .9], [.95, .72], [.04, .24]] as $i => [$x, $y]) {
            $this->capsule($x, $y, $this->float(.16, .32), .06, $this->float(-35, 35), $this->color(1 + ($i + 1) % 3, 15));
        }
    }

    private function styleBintang(): void
    {
        $x = $this->float(.78, .9);
        $this->circle($x, .09, .085, $this->color(2));
        $this->circle($x - .04, .075, .075, $this->color(0));
        foreach ($this->edgePoints(30) as $i => [$px, $py]) {
            $this->star($px, $py, $this->float(.012, .042), $i % 4 ? 4 : 5, $this->float(-15, 15), $this->color(1 + $i % 3));
        }
        $this->wave(.93, .02, $this->color(1, 30), false);
    }

    private function styleBunga(): void
    {
        foreach ($this->edgePoints(13) as $i => [$x, $y]) {
            $r = $this->float(.035, .085);
            $petals = $this->rng->getInt(5, 8);
            $turn = $this->float(0, 72);
            for ($p = 0; $p < $petals; $p++) {
                $this->leaf($x, $y, $r * 1.5, $r * .42, $turn + $p * 360 / $petals, $this->color(1 + $i % 3, 20));
            }
            $this->circle($x, $y, $r * .42, $this->color(1 + ($i + 1) % 3));
        }
    }

    private function styleSarang(): void
    {
        $r = $this->w * .075;
        for ($row = 0, $y = 0.0; $y < $this->h + $r; $row++, $y += $r * 1.5) {
            for ($x = ($row % 2) * $r * .866; $x < $this->w + $r; $x += $r * 1.732) {
                // Hanya di tepi, supaya tengahnya bersih.
                $edge = max(abs($x / $this->w - .5), abs($y / $this->h - .5)) * 2;
                if ($edge > .72 && $this->rng->getInt(0, 100) < ($edge - .6) * 170) {
                    $this->polygon($x / $this->w, $y / $this->h, $r * .9 / $this->w, 6, 30, $this->color($this->rng->getInt(1, 3), 20));
                }
            }
        }
    }

    // ---- bentuk dasar: posisi dalam pecahan lebar/tinggi, ukuran dalam pecahan lebar ----

    private function circle(float $x, float $y, float $r, int $color): void
    {
        imagefilledellipse($this->img, (int) ($x * $this->w), (int) ($y * $this->h), (int) ($r * 2 * $this->w), (int) ($r * 2 * $this->w), $color);
    }

    private function ring(float $x, float $y, float $r, float $thick, int $color): void
    {
        $prev = null;
        for ($a = 0; $a <= 360; $a += 6) {
            $pt = [];
            foreach ([$r, $r - $thick] as $rr) {
                $pt[] = [(int) ($x * $this->w + cos(deg2rad($a)) * $rr * $this->w), (int) ($y * $this->h + sin(deg2rad($a)) * $rr * $this->w)];
            }
            if ($prev) {
                imagefilledpolygon($this->img, [...$prev[0], ...$pt[0], ...$pt[1], ...$prev[1]], $color);
            }
            $prev = $pt;
        }
    }

    private function polygon(float $x, float $y, float $r, int $sides, float $turn, int $color): void
    {
        $p = [];
        for ($i = 0; $i < $sides; $i++) {
            $a = deg2rad($turn + $i * 360 / $sides);
            array_push($p, (int) ($x * $this->w + cos($a) * $r * $this->w), (int) ($y * $this->h + sin($a) * $r * $this->w));
        }
        imagefilledpolygon($this->img, $p, $color);
    }

    private function star(float $x, float $y, float $r, int $points, float $turn, int $color): void
    {
        $p = [];
        for ($i = 0; $i < $points * 2; $i++) {
            $a = deg2rad($turn - 90 + $i * 180 / $points);
            $rr = ($i % 2 ? $r * .42 : $r) * $this->w;
            array_push($p, (int) ($x * $this->w + cos($a) * $rr), (int) ($y * $this->h + sin($a) * $rr));
        }
        imagefilledpolygon($this->img, $p, $color);
    }

    private function blob(float $x, float $y, float $r, int $c): void
    {
        $f1 = $this->float(0, 6.28);
        $f2 = $this->float(0, 6.28);
        $p = [];
        for ($a = 0; $a < 360; $a += 4) {
            $t = deg2rad($a);
            $rr = $r * $this->w * (1 + .16 * sin(2 * $t + $f1) + .1 * sin(3 * $t + $f2));
            array_push($p, (int) ($x * $this->w + cos($t) * $rr), (int) ($y * $this->h + sin($t) * $rr));
        }
        imagefilledpolygon($this->img, $p, $this->color($c, 15));
    }

    /** Daun/kelopak: pangkal di (x,y), memanjang ke arah sudut. */
    private function leaf(float $x, float $y, float $len, float $wide, float $angle, int $color): void
    {
        $a = deg2rad($angle);
        $pts = [];
        foreach ([1, -1] as $side) {
            for ($i = 0; $i <= 20; $i++) {
                $t = $side > 0 ? $i / 20 : 1 - $i / 20;
                $along = $t * $len * $this->w;
                $across = sin(M_PI * $t) * $wide * $this->w * $side;
                array_push($pts, (int) ($x * $this->w + cos($a) * $along - sin($a) * $across), (int) ($y * $this->h + sin($a) * $along + cos($a) * $across));
            }
        }
        imagefilledpolygon($this->img, $pts, $color);
    }

    private function capsule(float $x, float $y, float $len, float $thick, float $angle, int $color): void
    {
        $a = deg2rad($angle);
        $r = $thick / 2;
        $p = [];
        foreach ([[1, -90], [-1, 90]] as [$end, $from]) {
            for ($d = $from; $d <= $from + 180; $d += 10) {
                $t = $a + deg2rad($d);
                array_push($p,
                    (int) ($x * $this->w + (cos($a) * $end * $len / 2 + cos($t) * $r) * $this->w),
                    (int) ($y * $this->h + (sin($a) * $end * $len / 2 + sin($t) * $r) * $this->w));
            }
        }
        imagefilledpolygon($this->img, $p, $color);
    }

    private function zigzag(float $x, float $y, float $size, int $color): void
    {
        $step = $size * .55;
        for ($i = 0; $i < 4; $i++) {
            $this->capsule($x + $i * $step * .8, $y, $step * 1.2, .011, $i % 2 ? -45 : 45, $color);
        }
    }

    private function plus(float $x, float $y, float $size, float $turn, int $color): void
    {
        $this->capsule($x, $y, $size, .014, $turn, $color);
        $this->capsule($x, $y, $size, .014, $turn + 90, $color);
    }

    private function wave(float $level, float $amp, int $color, bool $fromTop): void
    {
        $phase = $this->float(0, 6.28);
        $freq = $this->float(1.1, 2.1);
        $p = [0, $fromTop ? 0 : $this->h];
        for ($i = 0; $i <= 60; $i++) {
            $t = $i / 60;
            array_push($p, (int) ($t * $this->w), (int) (($level + $amp * sin($phase + $t * $freq * 6.28)) * $this->h));
        }
        array_push($p, $this->w, $fromTop ? 0 : $this->h);
        imagefilledpolygon($this->img, $p, $color);
    }

    private function scatterDots(int $n): void
    {
        foreach ($this->edgePoints($n) as $i => [$x, $y]) {
            $this->circle($x, $y, $this->float(.006, .018), $this->color(1 + $i % 3));
        }
    }

    /** Titik acak yang tersebar di sekeliling bingkai. @return list<array{float, float}> */
    private function edgePoints(int $n): array
    {
        $points = [];
        for ($i = 0; $i < $n; $i++) {
            $t = ($i + $this->float(.1, .9)) / $n * 4;
            $along = fmod($t, 1);
            $depth = $this->float(.015, .12);
            $points[] = match ((int) $t) {
                0 => [$along, $depth],
                1 => [1 - $depth, $along],
                2 => [1 - $along, 1 - $depth],
                default => [$depth, 1 - $along],
            };
        }

        return $points;
    }

    private function color(int $index, int $alpha = 0): int
    {
        [$r, $g, $b] = sscanf($this->colors[$index], '#%02x%02x%02x');

        return imagecolorallocatealpha($this->img, $r, $g, $b, $alpha);
    }

    private function float(float $min, float $max): float
    {
        return $min + ($max - $min) * $this->rng->getInt(0, 1000000) / 1000000;
    }
}
