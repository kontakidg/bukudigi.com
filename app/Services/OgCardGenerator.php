<?php

namespace App\Services;

use App\Models\Book;
use Illuminate\Support\Facades\Storage;

/**
 * Generate Open Graph card per buku (2400x1260 JPEG, rasio 1.91:1).
 *
 * Dirender 2x ukuran standar supaya tetap tajam setelah dikompres ulang Facebook.
 * Latar = cover yang diburamkan & digelapkan, sehingga warna kartu ikut bukunya.
 * Tidak memakai emoji: GD tidak bisa merender emoji (jadi karakter rusak).
 *
 * Output: public disk og-cards/{slug}-{versi}.jpg — nama berubah tiap generate
 * ulang supaya Facebook/WhatsApp tidak memakai gambar lama dari cache.
 */
class OgCardGenerator
{
    public const W = 2400;
    public const H = 1260;

    private const COVER_X = 130;
    private const COVER_MAX_W = 820;
    private const COVER_MAX_H = 1080;

    public function generate(Book $book): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagettftext')) {
            return null;
        }

        $bold = $this->fontPath(true);
        if (! $bold) {
            return null;
        }
        $regular = $this->fontPath(false) ?? $bold;

        $canvas = imagecreatetruecolor(self::W, self::H);
        imagealphablending($canvas, true);

        $cover = $this->loadCover($book);
        $this->drawBackground($canvas, $cover);
        $textX = $this->drawCover($canvas, $cover);
        $this->drawText($canvas, $book, $textX, $bold, $regular);

        $outRel = 'og-cards/'.$book->slug.'-'.time().'.jpg';
        $outAbs = Storage::disk('public')->path($outRel);
        @mkdir(dirname($outAbs), 0775, true);

        imageinterlace($canvas, true);
        $ok = imagejpeg($canvas, $outAbs, 92);
        imagedestroy($canvas);
        if ($cover) {
            imagedestroy($cover);
        }

        if (! $ok) {
            return null;
        }

        // Buang kartu lama buku ini
        if ($book->og_card_path && $book->og_card_path !== $outRel) {
            Storage::disk('public')->delete($book->og_card_path);
        }

        return $outRel;
    }

    private function loadCover(Book $book): ?\GdImage
    {
        $path = $book->cover_path;
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $data = @file_get_contents($path);
        } else {
            $local = Storage::disk('public')->path($path);
            $data = is_file($local) ? file_get_contents($local) : false;
        }

        return $data ? (@imagecreatefromstring($data) ?: null) : null;
    }

    private function drawBackground($canvas, ?\GdImage $cover): void
    {
        if ($cover) {
            // Kecilkan drastis lalu besarkan lagi = blur murah & halus
            $tiny = imagecreatetruecolor(48, 26);
            $srcW = imagesx($cover);
            $srcH = imagesy($cover);
            $cropH = (int) min($srcH, $srcW * 26 / 48);
            imagecopyresampled($tiny, $cover, 0, 0, 0, (int) (($srcH - $cropH) / 2), 48, 26, $srcW, $cropH);
            for ($i = 0; $i < 3; $i++) {
                imagefilter($tiny, IMG_FILTER_GAUSSIAN_BLUR);
            }
            imagesetinterpolation($tiny, IMG_BICUBIC);
            $big = imagescale($tiny, self::W, self::H, IMG_BICUBIC);
            imagecopy($canvas, $big, 0, 0, 0, 0, self::W, self::H);
            imagedestroy($big);
            imagedestroy($tiny);
        } else {
            imagefilledrectangle($canvas, 0, 0, self::W, self::H, imagecolorallocate($canvas, 49, 46, 129));
        }

        // Gelapkan, makin gelap ke kanan supaya teks putih kontras
        for ($x = 0; $x < self::W; $x++) {
            $opacity = 0.60 + 0.26 * min(1, $x / (self::W * 0.6));
            $shade = imagecolorallocatealpha($canvas, 9, 9, 22, (int) round(127 * (1 - $opacity)));
            imageline($canvas, $x, 0, $x, self::H, $shade);
        }
    }

    /** Gambar cover utuh (tanpa crop) + bayangan. Return posisi x awal teks. */
    private function drawCover($canvas, ?\GdImage $cover): int
    {
        if (! $cover) {
            return 180;
        }

        $srcW = imagesx($cover);
        $srcH = imagesy($cover);
        $scale = min(self::COVER_MAX_W / $srcW, self::COVER_MAX_H / $srcH);
        $w = (int) round($srcW * $scale);
        $h = (int) round($srcH * $scale);
        $x = self::COVER_X;
        $y = (int) ((self::H - $h) / 2);

        for ($i = 36; $i > 0; $i -= 3) {
            $shadow = imagecolorallocatealpha($canvas, 0, 0, 0, 115);
            imagefilledrectangle($canvas, $x - $i + 18, $y - $i + 24, $x + $w + $i + 18, $y + $h + $i + 24, $shadow);
        }

        imagecopyresampled($canvas, $cover, $x, $y, 0, 0, $w, $h, $srcW, $srcH);

        // Cover yang diperbesar ditajamkan sedikit
        if ($scale > 1) {
            $part = imagecrop($canvas, ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]);
            imageconvolution($part, [[0, -1, 0], [-1, 12, -1], [0, -1, 0]], 8, 0);
            imagecopy($canvas, $part, $x, $y, 0, 0, $w, $h);
            imagedestroy($part);
        }

        $edge = imagecolorallocatealpha($canvas, 255, 255, 255, 80);
        imagerectangle($canvas, $x, $y, $x + $w - 1, $y + $h - 1, $edge);

        return $x + $w + 120;
    }

    private function drawText($canvas, Book $book, int $x, string $bold, string $regular): void
    {
        $maxW = self::W - $x - 110;
        $white = imagecolorallocate($canvas, 255, 255, 255);
        $soft = imagecolorallocate($canvas, 209, 213, 232);
        $gold = imagecolorallocate($canvas, 253, 196, 48);
        $ink = imagecolorallocate($canvas, 23, 18, 48);

        // Judul: ukuran terbesar yang muat dalam 3 baris
        foreach ([128, 112, 98, 84, 72] as $size) {
            $lines = $this->wrapText($book->title, $bold, $size, $maxW);
            $fits = count($lines) <= 3
                && max(array_map(fn ($l) => $this->textWidth($l, $bold, $size), $lines)) <= $maxW;
            if ($fits) {
                break;
            }
        }
        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            $lines[2] .= '…';
        }
        $lineH = (int) round($size * 1.45);

        // Tinggi seluruh blok, supaya bisa ditengahkan vertikal
        $blockH = 70 + 80 + count($lines) * $lineH + 40 + 70 + 90 + 140;
        $y = (int) ((self::H - $blockH) / 2);

        // Label
        imagefilledrectangle($canvas, $x, $y + 26, $x + 70, $y + 38, $gold);
        imagettftext($canvas, 40, 0, $x + 100, $y + 54, $gold, $bold, 'BUKU BARU');
        $y += 70 + 80;

        foreach ($lines as $line) {
            $y += $lineH;
            imagettftext($canvas, $size, 0, $x, $y - (int) ($size * 0.3), $white, $bold, $line);
        }

        $y += 40 + 70;
        $author = $this->fitText('oleh '.$book->displayAuthor(), $regular, 52, $maxW);
        imagettftext($canvas, 52, 0, $x, $y, $soft, $regular, $author);

        // Tombol ajakan
        $y += 90;
        $cta = 'Baca 5 Halaman Gratis';
        $btnW = $this->textWidth($cta, $bold, 46) + 140;
        $this->drawPill($canvas, $x, $y, $x + $btnW, $y + 140, $gold);
        imagettftext($canvas, 46, 0, $x + 70, $y + 94, $ink, $bold, $cta);

        // Brand
        $brand = 'bukudigi.com';
        $brandX = self::W - $this->textWidth($brand, $bold, 40) - 110;
        imagettftext($canvas, 40, 0, $brandX, self::H - 60, $white, $bold, $brand);
    }

    private function drawPill($canvas, int $x1, int $y1, int $x2, int $y2, int $color): void
    {
        $r = (int) (($y2 - $y1) / 2);
        imagefilledrectangle($canvas, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledellipse($canvas, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($canvas, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
    }

    private function textWidth(string $text, string $font, int $size): int
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return $box[2] - $box[0];
    }

    private function fitText(string $text, string $font, int $size, int $maxWidth): string
    {
        if ($this->textWidth($text, $font, $size) <= $maxWidth) {
            return $text;
        }
        while ($text !== '' && $this->textWidth($text.'…', $font, $size) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'…';
    }

    private function wrapText(string $text, string $font, int $fontSize, int $maxWidth): array
    {
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $test = $current === '' ? $word : $current.' '.$word;
            if ($this->textWidth($test, $font, $fontSize) > $maxWidth && $current !== '') {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $test;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function fontPath(bool $bold): ?string
    {
        $candidates = $bold ? [
            storage_path('app/fonts/Inter-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            'C:/Windows/Fonts/arialbd.ttf',  // XAMPP lokal
        ] : [
            storage_path('app/fonts/Inter-Regular.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            'C:/Windows/Fonts/arial.ttf',
        ];
        foreach ($candidates as $f) {
            if (is_file($f)) {
                return $f;
            }
        }

        return null;
    }
}
