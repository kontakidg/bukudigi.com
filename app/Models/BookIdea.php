<?php

namespace App\Models;

use App\Support\BookCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A topic idea with its trend research, kept so that a paid search never has to be repeated. */
class BookIdea extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sources' => 'array', 'used_at' => 'datetime'];

    /**
     * Stores the ideas of one search and returns them with their ids.
     *
     * @param  array<int,array{title:string,idea:string,audience:string,why:string,sources:array}>  $ideas
     */
    public static function remember(array $ideas, string $type, string $language): array
    {
        return array_map(function ($i) use ($type, $language) {
            $saved = self::firstOrCreate(['fingerprint' => sha1(json_encode([$type, $language, $i['title'], $i['idea']]))], [
                'content_type' => $type,
                'language' => $language,
                'title' => Str::limit($i['title'], 490, '…'),
                'idea' => $i['idea'],
                'audience' => $i['audience'],
                'why' => $i['why'],
                'sources' => array_values(array_filter($i['sources'], fn ($s) => Str::startsWith($s['url'] ?? '', ['http://', 'https://']))),
            ]);

            return ['id' => $saved->id] + $i;
        }, $ideas);
    }

    public function type(): array
    {
        return BookCatalog::type($this->content_type);
    }
}
