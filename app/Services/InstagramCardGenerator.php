<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Kartu khusus Instagram 1440x1800 (4:5) dan Pin Pinterest 1000x1500 (2:3). Facebook tetap memakai OgCardGenerator (1.91:1).
 *
 * Grid profil Instagram memotong sisi kiri-kanan jadi 3:4, jadi semua isi
 * diberi jarak minimal 80px dari tepi (koordinat dasar 1080x1350).
 */
class InstagramCardGenerator
{
    private \GdImage $canvas;

    private float $scale;

    private int $w;

    private int $h;

    /**
     * @param  string|null  $imageData  isi file gambar cover
     * @param  string  $out  path di disk public
     * @param  bool  $pin  true = ukuran Pin Pinterest (2:3)
     * @return string|null path, atau null kalau cover tidak bisa dibaca
     */
    public function generate(?string $imageData, string $label, string $title, ?string $subtitle, string $cta, string $out, bool $pin = false): ?string
    {
        $cover = $imageData ? @imagecreatefromstring($imageData) : false;
        if (! $cover) {
            return null;
        }

        [$this->w, $this->h] = $pin ? [1000, 1500] : [1440, 1800];
        $this->scale = $this->w / 1080;
        $baseH = (int) round($this->h / $this->scale);

        $bold = resource_path('fonts/Nunito-ExtraBold.ttf');
        $this->canvas = imagecreatetruecolor($this->w, $this->h);
        $this->background($cover);

        $white = imagecolorallocate($this->canvas, 255, 255, 255);
        $soft = imagecolorallocate($this->canvas, 214, 217, 235);
        $gold = imagecolorallocate($this->canvas, 253, 196, 48);
        $ink = imagecolorallocate($this->canvas, 23, 18, 48);

        $this->center($label, $bold, 30, 100, $gold);

        // Judul maksimal 3 baris; ukurannya mengecil sampai muat
        foreach ([54, 48, 42, 36] as $size) {
            $lines = $this->wrap($title, $bold, $size, 900);
            if (count($lines) <= 3) {
                break;
            }
        }
        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            $lines[2] .= '…';
        }
        $lineH = (int) round($size * 1.45);
        $textH = count($lines) * $lineH + ($subtitle ? 60 : 0);

        // Cover mengisi sisa ruang antara label dan judul
        $textTop = $baseH - 170 - $textH;
        $this->cover($cover, 140, $textTop - 40);

        $y = $textTop;
        foreach ($lines as $line) {
            $y += $lineH;
            $this->center($line, $bold, $size, $y - (int) ($size * 0.25), $white);
        }
        if ($subtitle) {
            $this->center($this->wrap($subtitle, $bold, 26, 900)[0], $bold, 26, $y + 46, $soft);
        }

        $half = (int) ($this->width($cta, $bold, 30) / 2) + 50;
        $this->pill(540 - $half, $baseH - 135, 540 + $half, $baseH - 49, $gold);
        $this->center($cta, $bold, 30, $baseH - 80, $ink);

        ob_start();
        imagejpeg($this->canvas, null, 92);
        Storage::disk('public')->put($out, ob_get_clean());
        unset($this->canvas);

        return $out;
    }

    /** Isi file cover dari disk public atau URL luar. */
    public function coverData(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return @file_get_contents($path) ?: null;
        }
        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->get($path) : null;
    }

    /** Cover yang diburamkan dan digelapkan, supaya warna kartu ikut gambarnya. */
    private function background(\GdImage $cover): void
    {
        $srcW = imagesx($cover);
        $srcH = imagesy($cover);
        $cropW = (int) min($srcW, $srcH * $this->w / $this->h);
        $cropH = (int) min($srcH, $cropW * $this->h / $this->w);

        $tiny = imagecreatetruecolor(32, 40);
        imagecopyresampled($tiny, $cover, 0, 0, intdiv($srcW - $cropW, 2), intdiv($srcH - $cropH, 2), 32, 40, $cropW, $cropH);
        for ($i = 0; $i < 3; $i++) {
            imagefilter($tiny, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagecopy($this->canvas, imagescale($tiny, $this->w, $this->h, IMG_BICUBIC), 0, 0, 0, 0, $this->w, $this->h);
        imagefilledrectangle($this->canvas, 0, 0, $this->w, $this->h, imagecolorallocatealpha($this->canvas, 9, 9, 22, 30));
    }

    /** Cover utuh (tanpa crop) di tengah antara $top dan $bottom. */
    private function cover(\GdImage $cover, int $top, int $bottom): void
    {
        $srcW = imagesx($cover);
        $srcH = imagesy($cover);
        $scale = min(920 / $srcW, ($bottom - $top) / $srcH);
        $w = (int) round($srcW * $scale);
        $h = (int) round($srcH * $scale);
        $x = 540 - intdiv($w, 2);
        $y = $top + intdiv($bottom - $top - $h, 2);

        for ($i = 24; $i > 0; $i -= 3) {
            $this->box($x - $i, $y - $i + 14, $x + $w + $i, $y + $h + $i + 14, imagecolorallocatealpha($this->canvas, 0, 0, 0, 117));
        }
        imagecopyresampled($this->canvas, $cover, $this->s($x), $this->s($y), 0, 0, $this->s($w), $this->s($h), $srcW, $srcH);
    }

    private function s(int|float $v): int
    {
        return (int) round($v * $this->scale);
    }

    private function box(int $x1, int $y1, int $x2, int $y2, int $color): void
    {
        imagefilledrectangle($this->canvas, $this->s($x1), $this->s($y1), $this->s($x2), $this->s($y2), $color);
    }

    private function pill(int $x1, int $y1, int $x2, int $y2, int $color): void
    {
        $r = intdiv($y2 - $y1, 2);
        $this->box($x1 + $r, $y1, $x2 - $r, $y2, $color);
        foreach ([$x1 + $r, $x2 - $r] as $cx) {
            imagefilledellipse($this->canvas, $this->s($cx), $this->s($y1 + $r), $this->s($r * 2), $this->s($r * 2), $color);
        }
    }

    private function center(string $text, string $font, int $size, int $y, int $color): void
    {
        $x = 540 - $this->width($text, $font, $size) / 2;
        imagettftext($this->canvas, $this->s($size), 0, $this->s($x), $this->s($y), $color, $font, $text);
    }

    /** Lebar teks dalam koordinat dasar. */
    private function width(string $text, string $font, int $size): int
    {
        $box = imagettfbbox($this->s($size), 0, $font, $text);

        return (int) round(($box[2] - $box[0]) / $this->scale);
    }

    private function wrap(string $text, string $font, int $size, int $max): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $try = trim("$current $word");
            if ($current !== '' && $this->width($try, $font, $size) > $max) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $try;
            }
        }
        $lines[] = $current;

        return $lines;
    }
}
