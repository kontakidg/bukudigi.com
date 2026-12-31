<?php

namespace App\Models;

use App\Support\BookMarkup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookProjectChapter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['brief' => 'array', 'position' => 'integer', 'word_count' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (BookProjectChapter $chapter) {
            $chapter->word_count = BookMarkup::wordCount((string) $chapter->content);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(BookProject::class, 'book_project_id');
    }
}
