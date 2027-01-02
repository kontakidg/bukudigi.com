<?php

namespace App\Jobs;

use App\Models\Article;
use App\Services\ThreadsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PostArticleToThreadsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(public int $articleId) {}

    public function handle(ThreadsService $threads): void
    {
        $article = Article::find($this->articleId);

        if (! $article || $article->status !== 'published' || $article->threads_posted_at !== null
            || ($article->published_at && $article->published_at->isFuture())) {
            return;
        }

        if ($mediaId = $threads->postArticle($article)) {
            // Tanpa event model, supaya tidak memicu job lagi
            $article->forceFill(['threads_media_id' => $mediaId, 'threads_posted_at' => now()])->saveQuietly();
        }
    }
}
