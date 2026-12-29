<?php

namespace App\Jobs;

use App\Models\Article;
use App\Services\InstagramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PostArticleToInstagramJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(public int $articleId) {}

    public function handle(InstagramService $instagram): void
    {
        $article = Article::find($this->articleId);

        if (! $article || $article->status !== 'published' || $article->ig_posted_at !== null
            || ($article->published_at && $article->published_at->isFuture())) {
            return;
        }

        if ($mediaId = $instagram->postArticle($article)) {
            // Tanpa event model, supaya tidak memicu job lagi
            $article->forceFill(['ig_media_id' => $mediaId, 'ig_posted_at' => now()])->saveQuietly();
        }
    }
}
