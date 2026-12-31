<?php

namespace App\Models;

use App\Support\BookCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The look of a cover that "Kejutkan saya" came up with: layout, colours, type and
 * drawing technique. A later book can wear it; its picture is always painted new.
 */
class BookCoverStyle extends Model
{
    private const PREFIX = 'saved-';

    protected $guarded = [];

    protected $casts = ['palette' => 'array'];

    /** The value a saved look has in a list of cover styles. */
    public function key(): string
    {
        return self::PREFIX.$this->id;
    }

    public static function fromChoice(?string $choice): ?self
    {
        if (! $choice || ! str_starts_with($choice, self::PREFIX)) {
            return null;
        }
        $style = self::find((int) substr($choice, strlen(self::PREFIX)));

        return $style && isset(BookCatalog::COVER_STYLES[$style->layout]) ? $style : null;
    }

    public function preview(): string
    {
        return "cover-styles/{$this->id}.jpg";
    }

    /** Saves the book's cover as a look, if it was a surprise and the picture was really painted. */
    public static function keep(BookProject $p): ?self
    {
        $images = $p->images ?? [];
        $layout = $images['style'] ?? '';
        $thumb = $p->path('thumb.jpg');
        if (($p->design['cover_style'] ?? 'auto') !== 'auto' || ($images['cover'] ?? '') !== 'kie'
            || ! isset(BookCatalog::COVER_STYLES[$layout], $p->plan['palette']) || ! is_file($thumb)) {
            return null;
        }
        try {
            $style = self::create([
                'book_project_id' => $p->id,
                'name' => Str::limit($p->displayTitle(), 60),
                'layout' => $layout,
                'font' => $p->design['font'],
                'medium' => BookCatalog::ILLUSTRATION_MEDIA[$p->design['illustration_style'] ?? 'auto']
                    ?? $images['medium'] ?? BookCatalog::COVER_STYLES[$layout]['medium'],
                'palette' => $p->plan['palette'],
            ]);
            Storage::disk('public')->put($style->preview(), file_get_contents($thumb));

            return $style;
        } catch (\Throwable $e) {
            // A bookmark is not worth stopping the book for
            Log::warning('[BookCoverStyle] Not saved', ['project' => $p->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array<string,string> value => label, newest first */
    public static function options(): array
    {
        return self::latest('id')->get()->mapWithKeys(fn ($s) => [$s->key() => "★ {$s->name}"])->all();
    }
}
