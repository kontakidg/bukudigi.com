<?php

namespace App\Filament\Pages;

use App\Filament\Support\CarouselBulkActions;
use App\Filament\Support\TableTools;
use App\Models\Carousel;
use App\Services\Carousel\CarouselPlanner;
use App\Services\Carousel\CarouselPublisher;
use App\Services\Carousel\PastelBackground;
use App\Services\Carousel\SlideRenderer;
use App\Services\Carousel\TopicIdeas;
use App\Services\AnthropicService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Storage;

class CarouselGenerator extends Page implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Blog';

    protected static ?string $navigationLabel = 'Generator Carousel';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Generator Carousel';

    protected static ?string $slug = 'generator-carousel';

    protected static string $view = 'filament.pages.carousel-generator';

    public ?array $data = [];

    /** Saran topik yang sedang ditampilkan: pilar => topik. */
    public array $ideas = [];

    public function mount(): void
    {
        $this->ideas = TopicIdeas::BUILT_IN;
        $this->form->fill([
            'count' => 7, 'every_days' => 2, 'start_date' => now()->addDay()->toDateString(), 'time' => '19:00',
            'slide_count' => 7, 'pillar' => 'campur', 'picked' => [], 'topics' => '',
            'platforms' => array_keys(Carousel::PLATFORMS), 'review' => true,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Jadwal')->columns(4)->schema([
                Forms\Components\TextInput::make('count')->label('Jumlah carousel')->numeric()->integer()->minValue(1)->maxValue(CarouselPlanner::MAX_COUNT)->required()->live(onBlur: true),
                Forms\Components\TextInput::make('every_days')->label('Posting tiap berapa hari')->numeric()->integer()->minValue(1)->maxValue(30)->suffix('hari')->required()->live(onBlur: true),
                Forms\Components\DatePicker::make('start_date')->label('Mulai tanggal')->minDate(today())->required()->live(),
                Forms\Components\TimePicker::make('time')->label('Jam (WIB)')->seconds(false)->required()->live(onBlur: true),
                Forms\Components\Placeholder::make('preview')->label('Rencana tayang')->columnSpanFull()->content(fn (Get $get) => $this->planText($get)),
            ]),
            Forms\Components\Section::make('Isi')
                ->description('Claude menulis isinya, latar vektor pastel digambar sendiri oleh server (tanpa biaya gambar AI). Gaya dan warna tiap carousel dibuat berbeda.')
                ->columns(2)->schema([
                    Forms\Components\Select::make('pillar')->label('Jenis konten')->required()
                        ->options(['campur' => 'Campuran bergiliran (disarankan)'] + Carousel::PILLARS),
                    Forms\Components\Select::make('slide_count')->label('Slide per carousel')->required()
                        ->options(array_combine(range(5, 10), range(5, 10))),
                    Forms\Components\CheckboxList::make('picked')->label('Saran topik (centang yang dipakai)')->options(fn () => $this->ideaOptions())->columns(2)->columnSpanFull(),
                    Forms\Components\Textarea::make('topics')->label('Topik sendiri (opsional, satu per baris)')->rows(3)->maxLength(2000)->columnSpanFull()
                        ->helperText('Bila topik yang dipilih lebih sedikit dari jumlah carousel, sisanya dipilih AI.'),
                    Forms\Components\CheckboxList::make('platforms')->label('Posting ke')->options(Carousel::PLATFORMS)->required()->columns(3),
                    Forms\Components\Toggle::make('review')->label('Saya periksa dulu sebelum diposting')->helperText('Carousel menunggu tombol Setujui.'),
                ]),
        ]);
    }

    private function planText(Get $get): string
    {
        try {
            $slots = CarouselPlanner::slots(min((int) $get('count'), CarouselPlanner::MAX_COUNT), (int) $get('every_days'), (string) $get('start_date'), (string) $get('time'));
        } catch (\Throwable) {
            return '—';
        }
        $text = count($slots).' carousel: '.$slots[0]->translatedFormat('d M Y H:i');

        return count($slots) > 1 ? $text.' sampai '.end($slots)->translatedFormat('d M Y H:i') : $text;
    }

    private function ideaOptions(): array
    {
        $options = [];
        foreach ($this->ideas as $pillar => $topics) {
            foreach ($topics as $topic) {
                $options["$pillar|$topic"] = Carousel::PILLARS[$pillar].': '.$topic;
            }
        }

        return $options;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('social')->label('Sambungan FB & IG')->icon('heroicon-o-share')->color('gray')->url(SiteSettings::getUrl()),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('generate')->label('Buat carousel')->icon('heroicon-o-sparkles')->submit('generate'),
            Action::make('suggest')->label('Saran topik dari AI')->icon('heroicon-o-light-bulb')->color('gray')->action('suggest'),
        ];
    }

    public function suggest(): void
    {
        set_time_limit(180);
        try {
            $this->ideas = app(TopicIdeas::class)->suggest();
            $this->data['picked'] = [];
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Saran AI gagal')->body($e->getMessage())->danger()->send();
        }
    }

    public function generate(): void
    {
        $state = $this->form->getState();
        if (! app(AnthropicService::class)->isActive()) {
            Notification::make()->title('API key Anthropic belum diisi')->body('Isi di Site Settings.')->danger()->send();

            return;
        }

        $picked = [];
        foreach ($state['picked'] ?? [] as $key) {
            [$pillar, $topic] = explode('|', $key, 2);
            $picked[] = compact('pillar', 'topic');
        }
        foreach (preg_split('/\R/', (string) ($state['topics'] ?? '')) as $line) {
            if (trim($line) !== '') {
                $pillar = $state['pillar'] === 'campur' ? 'baca' : $state['pillar'];
                $picked[] = ['pillar' => $pillar, 'topic' => mb_substr(trim($line), 0, 200)];
            }
        }

        $count = app(CarouselPlanner::class)->plan(
            max((int) $state['count'], count($picked)), (int) $state['every_days'], $state['start_date'], $state['time'],
            (int) $state['slide_count'], $picked, $state['platforms'], (bool) $state['review'], $state['pillar'],
        );
        $this->data['picked'] = [];
        $this->data['topics'] = '';

        Notification::make()->title("$count carousel masuk antrean")->body('Dibuat satu per satu, ±1 menit tiap carousel. Halaman ini boleh ditutup.')->success()->send();
    }

    public function notice(): ?string
    {
        $publisher = app(CarouselPublisher::class);
        if (! collect(array_keys(Carousel::PLATFORMS))->contains(fn ($p) => $publisher->connected($p))) {
            return '⚠️ Instagram, Facebook, dan Threads belum tersambung. Carousel tetap dibuat, tetapi tidak dikirim. Cek Site Settings.';
        }
        $left = Carousel::whereIn('status', ['waiting', 'writing'])->count();

        return $left ? "✍️ $left carousel sedang dan menunggu dibuat." : null;
    }

    private function slidesHtml(Carousel $carousel): HtmlString
    {
        $images = collect($carousel->images ?? [])->map(function (string $path) {
            $url = e(Storage::disk('public')->url($path));

            return "<a href=\"$url\" target=\"_blank\"><img src=\"$url\" loading=\"lazy\" style=\"width:14rem;flex:none;border-radius:.75rem\"></a>";
        })->implode('');

        return new HtmlString("<div style=\"display:flex;gap:.75rem;overflow-x:auto;padding-bottom:.5rem\">$images</div>"
            .'<p style="white-space:pre-line;margin-top:1rem">'.e($carousel->caption).'</p>');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Carousel::query())
            ->heading('Jadwal carousel')
            ->defaultSort('scheduled_at')
            ->poll('15s')
            ->columns([
                Tables\Columns\ImageColumn::make('cover')->label('')->height(75)->width(60)
                    ->state(fn (Carousel $r) => $r->images[0] ?? null)->disk('public'),
                Tables\Columns\TextColumn::make('topic')->label('Topik')->wrap()->searchable()->placeholder('(dipilih AI)')->extraAttributes(['style' => 'min-width:15rem'])
                    ->description(fn (Carousel $r) => Carousel::PILLARS[$r->pillar].' · '.(PastelBackground::STYLES[$r->style] ?? $r->style).' · '.$r->palette),
                Tables\Columns\TextColumn::make('scheduled_at')->label('Jadwal')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => Carousel::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['posted' => 'success', 'failed' => 'danger', 'posting' => 'warning', 'writing' => 'warning', 'draft' => 'warning'][$state] ?? 'info')
                    ->description(fn (Carousel $r) => $r->error ? mb_strimwidth($r->error, 0, 80, '…') : null),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Carousel::STATUSES)->multiple(),
                Tables\Filters\SelectFilter::make('pillar')->label('Jenis konten')->options(Carousel::PILLARS)->multiple(),
                Tables\Filters\SelectFilter::make('tujuan')->label('Tujuan posting')->options(Carousel::PLATFORMS)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $p) => $q->whereJsonContains('platforms', $p))),
                Tables\Filters\SelectFilter::make('terkirim')->label('Terkirim ke')
                    ->options([
                        'instagram' => 'Sudah di Instagram', 'facebook' => 'Sudah di Facebook', 'threads' => 'Sudah di Threads',
                        'belum-instagram' => 'Belum di Instagram', 'belum-facebook' => 'Belum di Facebook', 'belum-threads' => 'Belum di Threads',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'instagram', 'facebook', 'threads' => $query->whereNotNull('results->'.$data['value']),
                        'belum-instagram' => $query->whereNull('results->instagram'),
                        'belum-threads' => $query->whereNull('results->threads'),
                        'belum-facebook' => $query->whereNull('results->facebook'),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('style')->label('Gaya latar')->options(PastelBackground::STYLES)->multiple(),
                Tables\Filters\SelectFilter::make('palette')->label('Warna')->multiple()
                    ->options(array_combine(array_keys(PastelBackground::PALETTES), array_map('ucfirst', array_keys(PastelBackground::PALETTES)))),
                TableTools::dateRange('scheduled_at', 'Jadwal'),
            ])
            ->filtersFormColumns(2)->filtersFormWidth('2xl')
            ->actions([
                Tables\Actions\Action::make('lihat')->icon('heroicon-o-eye')->color('gray')
                    ->visible(fn (Carousel $r) => (bool) $r->images)
                    ->modalHeading(fn (Carousel $r) => $r->topic)->modalWidth('5xl')
                    ->modalContent(fn (Carousel $r) => $this->slidesHtml($r))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Tables\Actions\Action::make('setujui')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Carousel $r) => $r->status === 'draft')
                    ->action(fn (Carousel $record) => $record->update(['status' => 'scheduled'])),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('ubah')->label('Ubah teks & jadwal')->icon('heroicon-o-pencil-square')
                        ->visible(fn (Carousel $r) => in_array($r->status, ['draft', 'scheduled', 'failed'], true))
                        ->fillForm(fn (Carousel $r) => ['scheduled_at' => $r->scheduled_at, 'caption' => $r->caption, 'slides' => $r->slides])
                        ->form([
                            Forms\Components\DateTimePicker::make('scheduled_at')->label('Jadwal')->seconds(false)->required(),
                            Forms\Components\Textarea::make('caption')->rows(6)->required()->maxLength(2200),
                            Forms\Components\Repeater::make('slides')->label('Slide')->addable(false)->deletable(false)->reorderable(false)->collapsed()
                                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                                ->schema([
                                    Forms\Components\Hidden::make('type'),
                                    Forms\Components\TextInput::make('title')->label('Judul'),
                                    Forms\Components\Textarea::make('body')->label('Isi')->rows(3),
                                    Forms\Components\Textarea::make('prompt')->label('Prompt')->rows(3)->visible(fn (Get $get) => $get('type') === 'content'),
                                ]),
                        ])
                        ->action(function (Carousel $record, array $data) {
                            $record->fill($data + ['error' => null, 'attempts' => 0]);
                            $record->images = app(SlideRenderer::class)->renderAll($record);
                            $record->save();
                        }),
                    Tables\Actions\Action::make('latar')->label('Ganti latar')->icon('heroicon-o-swatch')
                        ->visible(fn (Carousel $r) => (bool) $r->images && in_array($r->status, ['draft', 'scheduled', 'failed'], true) && ! $r->results)
                        ->action(function (Carousel $record) {
                            $planner = app(CarouselPlanner::class);
                            $record->style = $planner->leastRecent('style', array_values(array_diff(array_keys(PastelBackground::STYLES), [$record->style])));
                            $record->palette = $planner->leastRecent('palette', array_values(array_diff(array_keys(PastelBackground::PALETTES), [$record->palette])));
                            $record->seed = random_int(1, 1_000_000_000);
                            $record->images = app(SlideRenderer::class)->renderAll($record);
                            $record->save();
                        }),
                    Tables\Actions\Action::make('kirim')->label('Kirim sekarang')->icon('heroicon-o-paper-airplane')->requiresConfirmation()
                        ->visible(fn (Carousel $r) => (bool) $r->images && in_array($r->status, ['draft', 'scheduled', 'failed'], true))
                        ->action(function (Carousel $record) {
                            set_time_limit(300);
                            $ok = app(CarouselPublisher::class)->publish($record);
                            $record->refresh();
                            Notification::make()->title($ok ? 'Terkirim' : 'Tidak terkirim')->body($ok ? null : $record->error)->{$ok ? 'success' : 'danger'}()->send();
                        }),
                    Tables\Actions\Action::make('ulang')->label('Buat ulang isi')->icon('heroicon-o-arrow-path')->requiresConfirmation()
                        ->visible(fn (Carousel $r) => in_array($r->status, ['draft', 'scheduled', 'failed'], true) && ! $r->results)
                        ->action(fn (Carousel $record) => $record->update(['status' => 'waiting', 'attempts' => 0, 'error' => null])),
                    Tables\Actions\DeleteAction::make()->label('Hapus')->visible(fn (Carousel $r) => ! in_array($r->status, ['writing', 'posting'], true)),
                ]),
            ])
            ->bulkActions(CarouselBulkActions::make());
    }
}
