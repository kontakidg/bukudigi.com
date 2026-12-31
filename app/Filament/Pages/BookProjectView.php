<?php

namespace App\Filament\Pages;

use App\Filament\Resources\BookResource;
use App\Models\BookProject;
use App\Services\BookGeneratorService;
use App\Services\BookQualityService;
use App\Support\BookCatalog;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Locked;

class BookProjectView extends Page
{
    protected static ?string $slug = 'book-generator/{record}';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.book-project-view';

    #[Locked]
    public int $projectId;

    private const STEPS = [
        'research' => 'Meriset fakta dan sumber',
        'plan' => 'Menyusun judul, kerangka, dan tokoh',
        'write' => 'Menulis',
        'repair' => 'Memperbaiki temuan pemeriksaan',
        'audit' => 'Membaca ulang seluruh buku (konsistensi)',
        'originality' => 'Mencari teks & judul yang sama di web',
        'metadata' => 'Menulis sampul belakang dan teks toko',
        'cover' => 'Melukis sampul',
        'illustrate' => 'Melukis ilustrasi',
        'build' => 'Menata PDF dan EPUB',
        'check' => 'Memeriksa file jadi',
        'publish' => 'Mengirim buku ke toko',
    ];

    private const FIX_NOTE = 'AI hanya memperbaiki temuan pemeriksaan ini, lalu buku dibaca, ditata, dan diperiksa ulang. Memakai kredit Claude, dan kredit KIE bila ada gambar baru. Kalau semua lolos, buku mengikuti pilihan Draft / Terbit / Jadwal Anda.';

    public function mount(string $record): void
    {
        $this->projectId = BookProject::findOrFail($record)->id;
    }

    private function project(): BookProject
    {
        return BookProject::with(['chapters', 'book', 'author', 'penName'])->findOrFail($this->projectId);
    }

    public function getTitle(): string|Htmlable
    {
        return BookProject::find($this->projectId)?->displayTitle() ?? 'Proyek buku';
    }

    public function getBreadcrumbs(): array
    {
        return [BookGenerator::getUrl() => 'Book Generator', 'Proyek '.$this->projectId];
    }

    protected function getViewData(): array
    {
        $p = $this->project();
        $books = app(BookGeneratorService::class);
        $progress = $books->progress($p);

        return [
            'p' => $p,
            'percent' => (int) floor(100 * $progress['done'] / $progress['total']),
            'stepLabel' => $this->stepLabel($p),
            'checks' => $p->checks ?? [],
            'bookUrl' => $p->book ? BookResource::getUrl('edit', ['record' => $p->book]) : null,
        ];
    }

    private function stepLabel(BookProject $p): string
    {
        [$name, $n] = array_pad(explode(':', (string) $p->step), 2, null);
        $label = self::STEPS[$name] ?? 'Menunggu queue worker';
        if ($name === 'write' && $c = $p->chapters->firstWhere('position', (int) $n)) {
            return "Menulis {$n} dari {$p->chapters->count()}: {$c->title}";
        }

        return $n ? "{$label} ({$n})" : $label;
    }

    protected function getHeaderActions(): array
    {
        // Read again on every use: an action changes what the other buttons may do
        $when = fn (callable $test) => fn () => $test($this->project());
        $books = fn () => app(BookGeneratorService::class);

        return [
            Action::make('resume')->label('Lanjutkan')->icon('heroicon-o-play')
                ->visible($when(fn ($p) => in_array($p->status, ['failed', 'cancelled'], true) || $p->isStalled()))
                ->action(fn () => $books()->start($this->project())),

            Action::make('rebuild')->label('Periksa & susun ulang')->icon('heroicon-o-arrow-path')
                ->visible($when(fn ($p) => in_array($p->status, ['done', 'review'], true) && $p->output === null))
                ->action(fn () => $books()->start($this->project())),

            Action::make('fixAll')->label('Perbaiki semua yang gagal')->icon('heroicon-o-wrench-screwdriver')->color('warning')
                ->visible($when(fn ($p) => ! $p->isBusy() && $this->fixable($p)))->requiresConfirmation()
                ->modalDescription(self::FIX_NOTE)
                ->action(fn () => $this->fix($this->fixable($this->project()))),

            Action::make('publishing')->label('Draft / Terbit / Jadwal')->icon('heroicon-o-rocket-launch')->color('success')
                ->visible($when(fn ($p) => ! $p->isBusy() && $p->checks !== null && in_array($p->book?->status, ['draft', 'pending_review'], true)))
                ->modalDescription($when(fn ($p) => BookQualityService::blocked($p->checks)
                    ? '⚠️ Buku ini gagal di minimal satu pemeriksaan (bertanda merah). Menerbitkannya tetap keputusan Anda.'
                    : 'Terbit berarti buku langsung live, penulis diberi tahu, dan diposting ke media sosial yang tersambung.'))
                ->fillForm($when(fn ($p) => ['mode' => $p->publish_mode, 'at' => $p->publish_at]))
                ->form([
                    Forms\Components\ToggleButtons::make('mode')->hiddenLabel()->inline()->live()->required()
                        ->options(['draft' => 'Simpan sebagai draft', 'publish' => 'Terbitkan sekarang', 'schedule' => 'Jadwalkan']),
                    Forms\Components\DateTimePicker::make('at')->label('Terbit pada (WIB)')
                        ->timezone(BookGenerator::TIMEZONE)->seconds(false)->required()->after('now')->before('+2 years')
                        ->visible(fn (Forms\Get $get) => $get('mode') === 'schedule'),
                ])
                ->action(function (array $data) use ($books) {
                    $p = $this->project();
                    $p->update([
                        'publish_mode' => $data['mode'],
                        'publish_at' => $data['mode'] === 'schedule' ? Carbon::parse($data['at']) : null,
                        'status' => 'done',
                    ]);
                    $books()->release($p);
                    Notification::make()->success()->title(match ($data['mode']) {
                        'publish' => 'Buku sudah live', 'schedule' => 'Buku dijadwalkan', default => 'Disimpan sebagai draft'
                    })->send();
                }),

            Action::make('cancel')->label('Hentikan')->icon('heroicon-o-stop')->color('gray')
                ->visible($when(fn ($p) => $p->isBusy()))->requiresConfirmation()
                ->modalDescription('Bab yang sudah jadi disimpan. Bisa dilanjutkan nanti.')
                ->action(fn () => $books()->cancel($this->project())),

            Action::make('redraw')->label('Gambar ulang')->icon('heroicon-o-photo')->color('gray')
                ->visible($when(fn ($p) => ! $p->isBusy() && $p->output !== null))
                ->modalDescription('Gambar baru memakai kredit KIE. Setelahnya buku ditata dan diperiksa ulang.')
                ->form([
                    Forms\Components\Radio::make('what')->hiddenLabel()->required()->default('cover')->live()->options([
                        'cover' => 'Sampul saja', 'some' => 'Ilustrasi pilihan saya saja',
                        'missing' => 'Hanya gambar yang gagal', 'all' => 'Sampul dan semua ilustrasi',
                    ])->disableOptionWhen(fn (string $value) => $value === 'some' && ! $this->pictures($this->project())),
                    Forms\Components\CheckboxList::make('pictures')->label('Ilustrasi')->required()
                        ->helperText('Untuk mengubah isi gambar, pakai "Gambar baru" di samping bab.')
                        ->options(fn () => $this->pictures($this->project()))
                        ->visible(fn (Forms\Get $get) => $get('what') === 'some'),
                    Forms\Components\Radio::make('style')->label('Gaya sampul')->required()->default('auto')->columns(2)
                        ->options(['auto' => 'Kejutkan saya dengan gaya lain'] + BookCatalog::options(BookCatalog::COVER_STYLES))
                        ->descriptions(array_map(fn ($s) => $s['hint'], BookCatalog::COVER_STYLES))
                        ->visible(fn (Forms\Get $get) => in_array($get('what'), ['cover', 'all'], true)),
                ])
                ->action(fn (array $data) => $books()->redraw($this->project(), $data['what'], $data['style'] ?? 'auto', array_map('intval', $data['pictures'] ?? []))),

            Action::make('delete')->label('Hapus proyek')->icon('heroicon-o-trash')->color('danger')
                ->visible($when(fn ($p) => ! $p->isBusy()))->requiresConfirmation()
                ->modalDescription('Menghapus naskah dan file kerja proyek ini. Buku yang sudah masuk toko tetap ada di menu Buku.')
                ->action(function () {
                    $p = $this->project();
                    File::deleteDirectory($p->path());
                    $p->delete();
                    $this->redirect(BookGenerator::getUrl());
                }),
        ];
    }

    /** @return array<int,string> chapters that have a picture of their own */
    private function pictures(BookProject $p): array
    {
        $with = app(BookGeneratorService::class)->illustrated($p);

        return $p->chapters->whereIn('position', $with)->mapWithKeys(fn ($c) => [$c->position => "{$c->position}. {$c->title}"])->all();
    }

    /** @return string[] failed checks a fix exists for */
    private function fixable(BookProject $p): array
    {
        return array_column(array_filter($p->checks ?? [], fn ($c) => $c['level'] === 'fail' && BookQualityService::fixLabel($c)), 'key');
    }

    private function fix(array $keys): void
    {
        $p = $this->project();
        if ($p->isBusy() || ! $p->checks) {
            return; // pressed twice, or already changed in another window
        }
        app(BookGeneratorService::class)->fix($p, $keys);
        Notification::make()->title('Perbaikan dimulai')->body('Pantau di sini atau tutup halaman ini.')->success()->send();
    }

    /** The button beside one check. */
    public function fixCheckAction(): Action
    {
        return Action::make('fixCheck')->icon('heroicon-o-wrench-screwdriver')->size('sm')->color('warning')
            ->label(fn (array $arguments) => 'Perbaiki: '.($arguments['label'] ?? ''))
            ->requiresConfirmation()->modalHeading(fn (array $arguments) => $arguments['label'] ?? 'Perbaiki')
            ->modalDescription(self::FIX_NOTE)
            ->action(fn (array $arguments) => $this->fix([(string) ($arguments['key'] ?? '')]));
    }

    /** The button beside one illustration. */
    public function newPictureAction(): Action
    {
        return Action::make('newPicture')->label('Gambar baru')->link()->size('sm')
            ->modalHeading(fn (array $arguments) => 'Gambar baru untuk '.($this->pictures($this->project())[$arguments['position'] ?? 0] ?? 'bab ini'))
            ->modalDescription('Memakai kredit KIE untuk satu gambar. Buku lalu ditata dan diperiksa ulang; kalau sudah live, toko memakai file baru.')
            ->modalSubmitActionLabel('Gambar')
            ->fillForm(fn (array $arguments) => [
                'scene' => $this->project()->chapters->firstWhere('position', $arguments['position'])?->brief['illustration_prompt'] ?? '',
            ])
            ->form([
                Forms\Components\Textarea::make('scene')->label('Isi gambar (tulis dalam bahasa Inggris)')->required()->rows(5)->maxLength(1500)
                    ->helperText('Biarkan untuk versi lain dari adegan yang sama, atau tulis apa yang harus berbeda.'),
            ])
            ->action(function (array $data, array $arguments) {
                $p = $this->project();
                $position = (int) ($arguments['position'] ?? 0);
                if ($p->isBusy() || $p->output === null || ! isset($this->pictures($p)[$position])) {
                    Notification::make()->title('Tunggu sampai buku selesai, lalu coba lagi')->warning()->send();

                    return;
                }
                app(BookGeneratorService::class)->redrawIllustration($p, $position, $data['scene']);
                Notification::make()->title('Gambar baru sedang dibuat')->body('Pantau di sini atau tutup halaman ini.')->success()->send();
            });
    }

    public function editChapterAction(): Action
    {
        return Action::make('editChapter')->label('Ubah')->link()->size('sm')
            ->modalHeading(fn (array $arguments) => 'Ubah bagian '.$arguments['position'])
            ->modalDescription('Pertahankan tandanya: *miring*, **tebal**, ## subjudul, [S1] sumber, ``` untuk kotak, tabel, dan grafik. Setelah simpan, pakai "Periksa & susun ulang".')
            ->modalWidth('5xl')->modalSubmitActionLabel('Simpan')
            ->fillForm(function (array $arguments) {
                $c = $this->project()->chapters->firstWhere('position', $arguments['position']);

                return ['title' => $c?->title, 'content' => $c?->content];
            })
            ->form([
                Forms\Components\TextInput::make('title')->label('Judul')->required()->maxLength(200),
                Forms\Components\Textarea::make('content')->label('Isi')->required()->rows(22),
            ])
            ->action(function (array $data, array $arguments) {
                $p = $this->project();
                if ($p->isBusy()) {
                    Notification::make()->title('Tunggu sampai buku selesai, atau hentikan dulu')->warning()->send();

                    return;
                }
                app(BookGeneratorService::class)->editChapter($p, (int) $arguments['position'], $data['title'], $data['content']);
                Notification::make()->title('Bab tersimpan')->success()->send();
            });
    }
}
