<?php

namespace App\Services\Carousel;

use App\Models\Carousel;

/** Mengerjakan satu carousel per panggilan (dipanggil penjadwal tiap menit). */
class CarouselGenerator
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(private CarouselWriter $writer, private SlideRenderer $renderer) {}

    public function step(): ?string
    {
        // Proses yang mati di tengah jalan dikembalikan ke antrean.
        Carousel::where('status', 'writing')->where('updated_at', '<', now()->subMinutes(20))->update(['status' => 'waiting']);

        $carousel = Carousel::where('status', 'waiting')->orderBy('scheduled_at')->orderBy('id')->first();
        // Klaim dulu supaya dua proses tidak mengerjakan baris yang sama.
        if (! $carousel || ! Carousel::whereKey($carousel->id)->where('status', 'waiting')->update(['status' => 'writing', 'updated_at' => now()])) {
            return null;
        }
        $carousel->refresh();

        try {
            $carousel->fill($this->writer->write($carousel));
            $carousel->images = $this->renderer->renderAll($carousel);
        } catch (\Throwable $e) {
            report($e);
            $attempts = $carousel->attempts + 1;
            $carousel->fill([
                'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'waiting',
                'attempts' => $attempts,
                'error' => mb_strimwidth($e->getMessage(), 0, 500, '…'),
            ])->save();

            return "Carousel #$carousel->id gagal: ".$e->getMessage();
        }

        $carousel->fill(['status' => $carousel->review ? 'draft' : 'scheduled', 'attempts' => 0, 'error' => null])->save();

        return "Carousel #$carousel->id dibuat: $carousel->topic";
    }
}
