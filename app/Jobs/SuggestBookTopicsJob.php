<?php

namespace App\Jobs;

use App\Models\BookIdea;
use App\Services\BookWriterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Trend research takes a minute or two, too long for a page request. The page polls the cache key. */
class SuggestBookTopicsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $key, public string $type, public string $language, public string $hint = '') {}

    public function handle(BookWriterService $writer): void
    {
        try {
            $result = ['ideas' => $writer->topicIdeas($this->type, $this->language, $this->hint)];
            // Saved here and not by the page, so that nothing is lost when the page is closed meanwhile
            $result['ideas'] = rescue(fn () => BookIdea::remember($result['ideas'], $this->type, $this->language), $result['ideas']);
        } catch (Throwable $e) {
            report($e);
            $result = ['error' => $e->getMessage()];
        }
        Cache::put($this->key, $result, now()->addHour());
    }

    public function failed(?Throwable $e): void
    {
        Cache::put($this->key, ['error' => 'Pencarian terputus. Coba lagi.'], now()->addHour());
    }
}
