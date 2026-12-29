<?php

namespace App\Services\Carousel;

use App\Models\Carousel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Membuat baris jadwal: satu per carousel, dengan tanggal, pilar bergiliran, dan latar yang berbeda. */
class CarouselPlanner
{
    public const MAX_COUNT = 30;

    /** @return list<CarbonImmutable> jadwal tayang */
    public static function slots(int $count, int $everyDays, string $startDate, string $time): array
    {
        $first = CarbonImmutable::parse($startDate)->setTimeFromTimeString($time);
        // Jam yang sudah lewat digeser ke hari berikutnya.
        while ($first->lt(now()->addMinutes(15))) {
            $first = $first->addDay();
        }

        return array_map(fn ($i) => $first->addDays($i * max(1, $everyDays)), range(0, max(1, $count) - 1));
    }

    /** @param  list<array{pillar: string, topic: string}>  $picked  topik pilihan admin; sisanya dipilih AI */
    public function plan(int $count, int $everyDays, string $startDate, string $time, int $slideCount, array $picked, array $platforms, bool $review, string $pillar = 'campur'): int
    {
        $count = max(1, min(self::MAX_COUNT, $count));

        return DB::transaction(function () use ($count, $everyDays, $startDate, $time, $slideCount, $picked, $platforms, $review, $pillar) {
            $pillars = array_keys(Carousel::PILLARS);
            $offset = (int) Carousel::max('id');

            foreach (self::slots($count, $everyDays, $startDate, $time) as $i => $slot) {
                $choice = $picked[$i] ?? null;
                Carousel::create([
                    'pillar' => $choice['pillar'] ?? ($pillar === 'campur' ? $pillars[($offset + $i) % count($pillars)] : $pillar),
                    'topic' => $choice['topic'] ?? null,
                    'slide_count' => max(4, min(10, $slideCount)),
                    'style' => $this->leastRecent('style', array_keys(PastelBackground::STYLES)),
                    'palette' => $this->leastRecent('palette', array_keys(PastelBackground::PALETTES)),
                    'seed' => random_int(1, 1_000_000_000),
                    'platforms' => array_values($platforms),
                    'review' => $review,
                    'scheduled_at' => $slot,
                    'status' => 'waiting',
                ]);
            }

            return $count;
        });
    }

    /** Pilihan yang paling lama tidak dipakai, supaya tiap carousel terlihat berbeda. */
    public function leastRecent(string $column, array $options): string
    {
        $last = Carousel::orderBy('id')->pluck('id', $column); // nilai => id pemakaian terakhir
        shuffle($options);
        usort($options, fn ($a, $b) => ($last[$a] ?? 0) <=> ($last[$b] ?? 0));

        return $options[0];
    }
}
