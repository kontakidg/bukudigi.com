<?php

namespace App\Filament\Support;

use App\Models\Carousel;
use App\Services\Carousel\CarouselPlanner;
use App\Services\Carousel\PastelBackground;
use App\Services\Carousel\SlideRenderer;
use Filament\Forms;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Illuminate\Support\Collection;

class CarouselBulkActions
{
    /** Menggambar ulang itu berat; dibatasi supaya permintaannya tidak habis waktu. */
    public const MAX_REDRAW = 10;

    public static function make(): array
    {
        return [
            self::action('setujuiSemua', 'Setujui', 'heroicon-o-check')->color('success')
                ->action(fn (Collection $records) => self::apply($records, ['draft'], fn () => ['status' => 'scheduled'],
                    'carousel disetujui', 'bukan berstatus "Perlu disetujui".')),
            BulkActionGroup::make([
                self::action('kirimSegera', 'Kirim secepatnya', 'heroicon-o-paper-airplane')->requiresConfirmation()
                    ->modalDescription('Carousel masuk antrean kirim sekarang dan dikirim satu per satu, mengikuti jarak dan batas harian Instagram. Untuk yang berstatus Gagal, cek dulu di Facebook/Instagram apakah sudah tayang.')
                    ->action(fn (Collection $records) => self::apply($records->filter(fn (Carousel $c) => (bool) $c->images), ['draft', 'scheduled', 'failed'],
                        fn () => ['status' => 'scheduled', 'scheduled_at' => now(), 'attempts' => 0, 'error' => null],
                        'carousel masuk antrean kirim', 'gambarnya belum ada, sedang diproses, atau sudah terkirim.', $records->count())),
                self::action('tahan', 'Tahan (perlu disetujui lagi)', 'heroicon-o-pause')
                    ->action(fn (Collection $records) => self::apply($records, ['scheduled'], fn () => ['status' => 'draft'],
                        'carousel ditahan', 'bukan berstatus "Terjadwal".')),
                self::action('aturJadwal', 'Atur ulang jadwal', 'heroicon-o-calendar-days')
                    ->form([
                        Forms\Components\DatePicker::make('start_date')->label('Mulai tanggal')->minDate(today())->default(fn () => now()->addDay()->toDateString())->required(),
                        Forms\Components\TimePicker::make('time')->label('Jam (WIB)')->seconds(false)->default('19:00')->required(),
                        Forms\Components\TextInput::make('every_days')->label('Posting tiap berapa hari')->numeric()->integer()->minValue(1)->maxValue(30)->default(1)->suffix('hari')->required()
                            ->helperText('Urutannya mengikuti jadwal yang sekarang.'),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $open = $records->whereIn('status', ['waiting', 'draft', 'scheduled'])->sortBy([['scheduled_at', 'asc'], ['id', 'asc']])->values();
                        $slots = CarouselPlanner::slots($open->count(), (int) $data['every_days'], $data['start_date'], $data['time']);
                        $bySlot = $open->mapWithKeys(fn (Carousel $c, int $i) => [$c->id => $slots[$i]]);
                        self::apply($open, ['waiting', 'draft', 'scheduled'], fn (Carousel $c) => ['scheduled_at' => $bySlot[$c->id]],
                            'carousel dijadwalkan ulang', 'sudah terkirim, gagal, atau sedang diproses.', $records->count());
                    }),
                self::action('geserJadwal', 'Geser jadwal', 'heroicon-o-arrows-right-left')
                    ->form([
                        Forms\Components\TextInput::make('days')->label('Geser berapa hari')->numeric()->integer()->minValue(-60)->maxValue(60)->default(1)->suffix('hari')->required()
                            ->helperText('Angka minus memajukan jadwal. Jadwal yang jatuh di waktu yang sudah lewat tidak digeser.'),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $movable = $records->filter(fn (Carousel $c) => $c->scheduled_at?->copy()->addDays((int) $data['days'])->isFuture());
                        self::apply($movable, ['waiting', 'draft', 'scheduled'], fn (Carousel $c) => ['scheduled_at' => $c->scheduled_at->copy()->addDays((int) $data['days'])],
                            'jadwal digeser', 'sudah terkirim, sedang diproses, atau jadwalnya jadi lewat.', $records->count());
                    }),
                self::action('platform', 'Ubah tujuan posting', 'heroicon-o-share')
                    ->form([Forms\Components\CheckboxList::make('platforms')->label('Posting ke')
                        ->options(['instagram' => 'Instagram', 'facebook' => 'Facebook'])->default(['instagram', 'facebook'])->required()])
                    ->action(fn (Collection $records, array $data) => self::apply($records, ['waiting', 'draft', 'scheduled', 'failed'],
                        fn () => ['platforms' => json_encode(array_values(array_unique($data['platforms'])))],
                        'tujuan posting diubah', 'sudah terkirim atau sedang diproses.')),
                self::action('latarMassal', 'Ganti latar', 'heroicon-o-swatch')->requiresConfirmation()
                    ->modalDescription('Gaya dan warna latar diganti, teksnya tetap. Paling banyak '.self::MAX_REDRAW.' carousel sekali jalan.')
                    ->action(fn (Collection $records) => self::redraw($records)),
                self::action('ulangMassal', 'Buat ulang isi', 'heroicon-o-arrow-path')->requiresConfirmation()
                    ->modalDescription('Teks dan gambarnya ditulis ulang oleh Claude (memakai saldo API). Teks yang sekarang hilang.')
                    ->action(fn (Collection $records) => self::apply($records->filter(fn (Carousel $c) => ! $c->results), ['draft', 'scheduled', 'failed'],
                        fn () => ['status' => 'waiting', 'attempts' => 0, 'error' => null],
                        'carousel dibuat ulang', 'sudah terkirim (walau ke satu platform) atau sedang diproses.', $records->count())),
                self::action('hapusMassal', 'Hapus', 'heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->modalDescription('Carousel dan gambarnya dihapus permanen dari sini. Postingan yang sudah tayang di Facebook/Instagram tidak ikut terhapus.')
                    ->action(function (Collection $records) {
                        $free = $records->whereNotIn('status', ['writing', 'posting']);
                        $free->each->delete();
                        TableTools::report('carousel dihapus', $free->count(), $records->count(), 'sedang dibuat atau dikirim.');
                    }),
            ])->label('Aksi lainnya'),
        ];
    }

    private static function action(string $name, string $label, string $icon): BulkAction
    {
        return BulkAction::make($name)->label($label)->icon($icon)->modalSubmitActionLabel('Terapkan')->deselectRecordsAfterCompletion();
    }

    /** Status diperiksa lagi di database: pengirim otomatis bisa mengambil carousel di saat yang sama. */
    private static function apply(Collection $records, array $statuses, \Closure $values, string $done, string $why, ?int $total = null): void
    {
        $count = 0;
        foreach ($records as $record) {
            $count += Carousel::whereKey($record->id)->whereIn('status', $statuses)->update($values($record));
        }
        TableTools::report($done, $count, $total ?? $records->count(), $why);
    }

    private static function redraw(Collection $records): void
    {
        set_time_limit(300);
        $planner = app(CarouselPlanner::class);
        $count = 0;
        $open = $records->filter(fn (Carousel $c) => $c->images && ! $c->results && in_array($c->status, ['draft', 'scheduled', 'failed'], true));
        foreach ($open->take(self::MAX_REDRAW) as $record) {
            $record->style = $planner->leastRecent('style', array_values(array_diff(array_keys(PastelBackground::STYLES), [$record->style])));
            $record->palette = $planner->leastRecent('palette', array_values(array_diff(array_keys(PastelBackground::PALETTES), [$record->palette])));
            $record->seed = random_int(1, 1_000_000_000);
            $record->images = app(SlideRenderer::class)->renderAll($record);
            $record->save();
            $count++;
        }
        TableTools::report('latar diganti', $count, $records->count(), 'belum ada gambar, sudah terkirim, atau melebihi '.self::MAX_REDRAW.' sekali jalan.');
    }
}
