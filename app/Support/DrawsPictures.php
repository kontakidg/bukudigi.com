<?php

namespace App\Support;

use GdImage;

/** Colour arithmetic and GD drawing shared by the covers and the charts. */
trait DrawsPictures
{
    /** A valid hex colour, whatever the model wrote. */
    public static function hex(string $hex, string $fallback): string
    {
        return preg_match('/^#?([0-9a-f]{6})$/i', trim($hex), $m) ? '#'.strtolower($m[1]) : $fallback;
    }

    /** A colour in words, for picture prompts: a painter model writes a hex code into the picture. */
    public static function colourName(string $hex): string
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, self::rgb($hex));
        [$max, $min] = [max($r, $g, $b), min($r, $g, $b)];
        [$l, $d] = [($max + $min) / 2, $max - $min];
        if ($d < 0.08) {
            return match (true) {
                $l < 0.15 => 'near-black', $l < 0.4 => 'charcoal grey', $l < 0.7 => 'soft grey', $l < 0.93 => 'pale grey', default => 'off-white',
            };
        }
        $h = 60 * match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6), $g => ($b - $r) / $d + 2, default => ($r - $g) / $d + 4,
        };
        $warm = $h >= 12 && $h < 50;
        if ($warm && $l < 0.36) {
            return $l < 0.2 ? 'dark brown' : 'warm brown';
        }
        if ($warm && $l > 0.88) {
            return 'warm cream';
        }
        $hue = match (true) {
            $h < 12 => 'red', $h < 24 => 'coral orange', $h < 38 => 'orange', $h < 50 => 'golden yellow', $h < 68 => 'yellow',
            $h < 90 => 'olive green', $h < 155 => 'green', $h < 192 => 'teal', $h < 212 => 'sky blue', $h < 245 => 'blue',
            $h < 265 => 'indigo', $h < 290 => 'violet', $h < 325 => 'magenta', $h < 345 => 'rose pink', default => 'red',
        };
        $tone = match (true) {
            $l < 0.3 => 'deep', $l > 0.85 => 'very pale', $l > 0.7 => 'light', $d / (1 - abs(2 * $l - 1)) < 0.4 => 'muted', default => 'warm',
        };

        return $tone === 'warm' ? ($h < 68 || $h >= 325 ? "warm {$hue}" : "clear {$hue}") : "{$tone} {$hue}";
    }

    /** Every hex code in a text replaced by the colour's name. */
    public static function withoutCodes(string $text): string
    {
        return preg_replace_callback('/#[0-9a-f]{6}\b/i', fn ($m) => self::colourName($m[0]), $text);
    }

    /** Dark enough to be read on white, and to carry white text. */
    public static function deep(string $hex): string
    {
        for ($i = 0; $i < 20 && self::contrast($hex, '#ffffff') < 6; $i++) {
            $hex = self::mix($hex, '#000000', 0.12);
        }

        return $hex;
    }

    public static function light(string $hex): string
    {
        for ($i = 0; $i < 20 && self::luminance($hex) < 0.45; $i++) {
            $hex = self::mix($hex, '#ffffff', 0.12);
        }

        return $hex;
    }

    public static function mix(string $a, string $b, float $t): string
    {
        [$x, $y] = [self::rgb($a), self::rgb($b)];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    public static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** Scale and crop from the centre to exactly $w x $h. */
    private function fit(GdImage $src, int $w, int $h): GdImage
    {
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $scale = min($sw / $w, $sh / $h);
        [$cw, $ch] = [(int) ($w * $scale), (int) ($h * $scale)];
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $w, $h, $cw, $ch);

        return $out;
    }

    private function color(GdImage $im, string $hex): int
    {
        return imagecolorallocate($im, ...self::rgb($hex));
    }

    private function width(string $text, string $font, float $size): int
    {
        $b = imagettfbbox($size, 0, $font, $text);

        return abs($b[2] - $b[0]);
    }

    private function textAt(GdImage $im, string $text, string $font, float $size, int $cx, int $y, int $color): void
    {
        imagettftext($im, $size, 0, (int) ($cx - $this->width($text, $font, $size) / 2), $y, $color, $font, $text);
    }

    /** Largest size at which the text fits the width in at most $maxLines lines. */
    private function fitText(string $text, string $font, int $maxW, int $size, int $min, int $maxLines): array
    {
        for (; ; $size = (int) floor($size * 0.94)) {
            $lines = [];
            $line = '';
            foreach (preg_split('/\s+/u', BookMarkup::typography(trim($text))) as $word) {
                $next = $line === '' ? $word : "$line $word";
                if ($line !== '' && $this->width($next, $font, $size) > $maxW) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $next;
                }
            }
            $lines[] = $line;
            $fits = count($lines) <= $maxLines && max(array_map(fn ($l) => $this->width($l, $font, $size), $lines)) <= $maxW;
            if ($fits || $size <= $min * 0.45) {
                return [$lines, $size];
            }
        }
    }

    /** Colour laid over rows $from..$to with opacity going from $a to $b. */
    private function shade(GdImage $im, string $hex, int $from, int $to, float $a, float $b): void
    {
        [$r, $g, $bl] = self::rgb($hex);
        imagealphablending($im, true);
        for ($y = $from; $y < $to; $y++) {
            $k = ($y - $from) / max(1, $to - $from);
            $k = $k * $k * (3 - 2 * $k);
            $opacity = $a + ($b - $a) * $k;
            imagefilledrectangle($im, 0, $y, imagesx($im), $y, imagecolorallocatealpha($im, $r, $g, $bl, (int) round(127 * (1 - $opacity))));
        }
    }

    private function rounded(GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = min($r, intdiv($x2 - $x1, 2), intdiv($y2 - $y1, 2));
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$x, $y]) {
            imagefilledellipse($im, $x, $y, 2 * $r, 2 * $r, $color);
        }
    }
}
