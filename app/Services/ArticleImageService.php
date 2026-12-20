<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Orkestrasi gambar artikel: generate via KIE (Nano Banana) → resize 16:9 →
 * watermark "© <tahun> Bukudigi.com" pojok kanan bawah (GD) → simpan ke public disk.
 * Gambar asli dari KIE (tanpa crop & watermark) disimpan terpisah di
 * storage/app/private/article-originals/ (tidak bisa diakses publik).
 */
class ArticleImageService
{
    private const W = 1200;
    private const H = 675; // 16:9

    public function __construct(private KieImageService $kie) {}

    public function isActive(): bool
    {
        return $this->kie->isActive() && extension_loaded('gd');
    }

    /**
     * Generate + watermark + simpan. Return relative path (public disk) atau null.
     */
    public function generateAndStore(string $prompt, string $slug): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $binary = $this->kie->generateImage($prompt, '16:9');
        if (! $binary) {
            return null;
        }

        $src = @imagecreatefromstring($binary);
        if (! $src) {
            return null;
        }

        // Nama file sama untuk gambar asli & cover, supaya gampang dipasangkan
        $name = Str::random(8).'-'.$slug;

        // Simpan gambar asli persis seperti dari KIE
        $ext = image_type_to_extension(getimagesizefromstring($binary)[2] ?? IMAGETYPE_JPEG, false);
        Storage::disk('local')->put('article-originals/'.$name.'.'.$ext, $binary);

        // Resize/crop ke 1200x675 (cover)
        $canvas = $this->coverResize($src, self::W, self::H);
        imagedestroy($src);

        // Watermark
        $this->drawWatermark($canvas);

        // Simpan ke public disk
        $rel = 'article-covers/'.$name.'.jpg';
        $abs = Storage::disk('public')->path($rel);
        @mkdir(dirname($abs), 0775, true);

        imagejpeg($canvas, $abs, 88);
        imagedestroy($canvas);

        return $rel;
    }

    /**
     * Builder prompt gambar sesuai gaya yang dipilih admin.
     */
    public function imagePrompt(string $title, string $topic, string $style): string
    {
        $subject = "Blog header image for an Indonesian article titled \"{$title}\" about {$topic}.";

        $styleDesc = match ($style) {
            'foto'      => 'realistic editorial photography, natural lighting, high detail, professional, 16:9 landscape',
            'minimalis' => 'flat minimalist vector design, clean composition, indigo and violet brand palette, soft shapes, plenty of negative space, 16:9 landscape',
            default     => 'modern colorful digital illustration, friendly and warm, editorial style, clean composition, 16:9 landscape', // ilustrasi
        };

        return "{$subject} Style: {$styleDesc}. "
            . "Do NOT include any text, letters, words, watermark, or logo in the image. "
            . "Focus on a clear, appealing visual concept relevant to the topic.";
    }

    /**
     * Resize gambar ke target dgn mode "cover" (crop center).
     */
    private function coverResize($src, int $tw, int $th)
    {
        $sw = imagesx($src);
        $sh = imagesy($src);

        $scale = max($tw / $sw, $th / $sh);
        $nw = (int) ceil($sw * $scale);
        $nh = (int) ceil($sh * $scale);

        $dstX = (int) (($tw - $nw) / 2);
        $dstY = (int) (($th - $nh) / 2);

        $canvas = imagecreatetruecolor($tw, $th);
        imagecopyresampled($canvas, $src, $dstX, $dstY, 0, 0, $nw, $nh, $sw, $sh);

        return $canvas;
    }

    /**
     * Watermark "© <tahun> Bukudigi.com" pojok kanan bawah: teks saja, tanpa latar.
     * Warna teks mengikuti terang/gelap area di belakangnya supaya tetap terbaca.
     */
    private function drawWatermark($canvas): void
    {
        $text = '© '.date('Y').' Bukudigi.com';
        $font = $this->fontPath();
        $margin = 24;
        $fontSize = 18;

        if ($font) {
            $box = imagettfbbox($fontSize, 0, $font, $text);
            $textW = abs($box[2] - $box[0]);
            $textH = abs($box[7] - $box[1]);
        } else {
            // Fallback built-in font (tanpa TTF)
            $textW = imagefontwidth(5) * strlen($text);
            $textH = imagefontheight(5);
        }

        $x = self::W - $textW - $margin;
        $y = self::H - $margin; // baseline

        $rgb = $this->isLightArea($canvas, $x, $y - $textH, $textW, $textH) ? 40 : 255;
        $color = imagecolorallocate($canvas, $rgb, $rgb, $rgb);

        if ($font) {
            imagettftext($canvas, $fontSize, 0, $x, $y, $color, $font, $text);
        } else {
            imagestring($canvas, 5, $x, $y - $textH, $text, $color);
        }
    }

    private function isLightArea($canvas, int $x, int $y, int $w, int $h): bool
    {
        // Perkecil area ke 1 pixel = warna rata-rata
        $px = imagecreatetruecolor(1, 1);
        imagecopyresampled($px, $canvas, 0, 0, $x, $y, 1, 1, $w, $h);
        $c = imagecolorat($px, 0, 0);
        imagedestroy($px);

        return (0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255)) > 165;
    }

    /**
     * Cari TTF font (sama dgn pola OgCardGenerator).
     */
    private function fontPath(): ?string
    {
        $candidates = [
            storage_path('app/fonts/Inter-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            'C:/Windows/Fonts/arialbd.ttf',
        ];
        foreach ($candidates as $f) {
            if (is_file($f)) {
                return $f;
            }
        }
        return null;
    }
}
