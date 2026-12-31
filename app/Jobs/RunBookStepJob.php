<?php

namespace App\Jobs;

use App\Exceptions\PermanentAiException;
use App\Services\BookGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** One step of a book project. The service decides which step that is and queues the next. */
class RunBookStepJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** The queue never repeats a job by itself: BookGeneratorService::retryOrFail() decides that. */
    public int $tries = 1;

    /** Must stay below retry_after in config/queue.php. */
    public int $timeout = 1200;

    public bool $failOnTimeout = true;

    public function __construct(public int $projectId, public string $run, public int $seq, public int $retry = 0) {}

    public function handle(BookGeneratorService $books): void
    {
        ini_set('memory_limit', '768M'); // print-size pictures
        set_time_limit(0);
        try {
            $books->runStep($this->projectId, $this->run, $this->seq);
        } catch (PermanentAiException $e) {
            report($e);
            $books->fail($this->projectId, $this->run, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $books->retryOrFail($this->projectId, $this->run, $this->retry, $e->getMessage());
        }
    }

    /** Timeout or a killed worker: handle() never got to report it. */
    public function failed(?Throwable $e): void
    {
        app(BookGeneratorService::class)->retryOrFail($this->projectId, $this->run, $this->retry,
            'Langkah ini terputus sebelum selesai. Tekan Lanjutkan untuk meneruskan dari sini.');
    }
}
