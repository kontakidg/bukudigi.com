<?php

namespace App\Models;

use App\Support\BookCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One book being made by the Book Generator: the admin's choices, the state of
 * the pipeline, and everything the pipeline has produced so far.
 */
class BookProject extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'design' => 'array',
            'research' => 'array',
            'plan' => 'array',
            'audit' => 'array',
            'repair' => 'array',
            'originality' => 'array',
            'metadata' => 'array',
            'images' => 'array',
            'output' => 'array',
            'checks' => 'array',
            'usage' => 'array',
            'price' => 'integer',
            'publish_at' => 'datetime',
        ];
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(BookProjectChapter::class)->orderBy('position');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    public function penName(): BelongsTo
    {
        return $this->belongsTo(PenName::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function type(): array
    {
        return BookCatalog::type($this->content_type);
    }

    public function isKids(): bool
    {
        return $this->content_type === 'kids_story';
    }

    public function isFiction(): bool
    {
        return $this->main_category === 'fiction';
    }

    public function isBusy(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }

    /** No step has reported back for longer than any step may take. */
    public function isStalled(): bool
    {
        return $this->isBusy() && $this->updated_at->lt(now()->subMinutes(25));
    }

    /** The title without its subtitle. */
    public function displayTitle(): string
    {
        return $this->titleAndSubtitle()[0];
    }

    public function subtitle(): string
    {
        return $this->titleAndSubtitle()[1];
    }

    /** "Title: Subtitle", as shops list a book. */
    public function fullTitle(): string
    {
        [$title, $subtitle] = $this->titleAndSubtitle();

        return $subtitle === '' ? $title : "{$title}: {$subtitle}";
    }

    /** A title often arrives as "Title: Subtitle". Taken apart here, so nothing is ever printed twice. */
    private function titleAndSubtitle(): array
    {
        $title = trim($this->title ?: ($this->plan['title'] ?? 'Buku tanpa judul'));
        $subtitle = trim($this->plan['subtitle'] ?? '');
        if (preg_match('/^(.{2,}?)\s*(?::\s|\s[–—-]\s)\s*(.{3,})$/us', $title, $m)) {
            return [$m[1], $m[2]];
        }

        return [$title, mb_strtolower($subtitle) === mb_strtolower($title) ? '' : $subtitle];
    }

    /** The words on the cover. When they change, the cover is set again. */
    public function coverText(): string
    {
        return implode('|', [$this->displayTitle(), $this->subtitle(), $this->authorName()]);
    }

    public function authorName(): string
    {
        return $this->penName?->name ?? $this->author?->display_name ?? 'Anonim';
    }

    public function label(string $key): string
    {
        return BookCatalog::label($this->language, $key);
    }

    /** Local working folder. Finished files are copied to the shop's own storage. */
    public function path(string $file = ''): string
    {
        $dir = config('filesystems.book_projects', storage_path('app/book-projects')).'/'.$this->id; // tests use their own folder
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $file === '' ? $dir : $dir.'/'.$file;
    }

    public function filePath(string $key): ?string
    {
        $name = $this->output[$key] ?? null;
        $path = $name ? $this->path($name) : null;

        return $path && is_file($path) ? $path : null;
    }

    public function wordCount(): int
    {
        return (int) $this->chapters->sum('word_count');
    }
}
