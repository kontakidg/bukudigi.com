<?php

namespace App\Services\Carousel;

use App\Models\Carousel;
use App\Services\FacebookPageService;
use App\Services\InstagramService;
use App\Services\ThreadsService;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CarouselPublisher
{
    public function __construct(private InstagramService $instagram, private FacebookPageService $facebook, private ThreadsService $threads) {}

    public function connected(string $platform): bool
    {
        return match ($platform) {
            'instagram' => $this->instagram->enabled(),
            'threads' => $this->threads->enabled(),
            default => $this->facebook->isActive(),
        };
    }

    /** Kirim paling banyak satu carousel yang jatuh tempo. */
    public function publishDue(): int
    {
        // Proses yang mati di tengah pengiriman: jangan diulang otomatis, bisa jadi sudah tayang.
        Carousel::where('status', 'posting')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'failed', 'error' => 'Pengiriman terhenti. Cek di media sosial sebelum mengirim ulang.']);

        // Antrean yang menumpuk tetap diberi jarak.
        if (Carousel::where('posted_at', '>', now()->subMinutes(25))->exists()) {
            return 0;
        }

        // Yang belum punya tujuan tersambung menunggu, tidak dianggap gagal.
        $carousel = Carousel::where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->orderBy('id')->get()
            ->first(fn (Carousel $c) => collect($c->platforms)->contains(fn ($p) => $this->connected($p)));

        return $carousel && $this->publish($carousel) ? 1 : 0;
    }

    /** Hanya mengirim ke platform yang belum berhasil, jadi pengulangan tidak membuat postingan ganda. */
    public function publish(Carousel $carousel): bool
    {
        // Klaim barisnya dulu supaya tidak terkirim dua kali (tombol admin vs jadwal).
        $claimed = Carousel::whereKey($carousel->id)->whereIn('status', ['scheduled', 'draft', 'failed'])
            ->update(['status' => 'posting', 'updated_at' => now()]);
        if (! $claimed) {
            return false;
        }
        $carousel->refresh();

        try {
            $urls = array_map(fn ($p) => url(Storage::disk('public')->url($p)), $carousel->images ?? []);
            if (count($urls) < 2) {
                throw new RuntimeException('Gambar carousel belum ada.');
            }
            $targets = array_filter($carousel->platforms, fn ($p) => $this->connected($p));
            if (! $targets) {
                throw new RuntimeException('Tujuan posting belum tersambung atau tombolnya mati di Site Settings.');
            }
            $results = $carousel->results ?? [];
            foreach ($targets as $platform) {
                if (isset($results[$platform])) {
                    continue;
                }
                $results[$platform] = match ($platform) {
                    'instagram' => $this->instagram->postCarousel($urls, $carousel->caption),
                    'threads' => $this->threads->postCarousel($urls, $carousel->caption),
                    default => $this->facebook->postAlbum($urls, $carousel->caption),
                };
                $carousel->update(['results' => $results]);
            }
        } catch (\Throwable $e) {
            report($e);
            $attempts = $carousel->attempts + 1;
            $retry = $attempts < 3 && ! $e instanceof UncertainPost;
            $carousel->update([
                'attempts' => $attempts,
                'status' => $retry ? 'scheduled' : 'failed',
                'scheduled_at' => $retry ? now()->addMinutes(30 * $attempts) : $carousel->scheduled_at,
                'error' => mb_strimwidth($e->getMessage(), 0, 500, '…'),
            ]);

            return false;
        }

        $carousel->update(['status' => 'posted', 'posted_at' => now(), 'error' => null]);

        return true;
    }
}
