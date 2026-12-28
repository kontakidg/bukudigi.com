<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BookResource\Pages;
use App\Jobs\GeneratePreviewJob;
use App\Mail\BookApprovedMail;
use App\Mail\BookFeedbackMail;
use App\Mail\BookRejectedMail;
use App\Models\Book;
use App\Models\ModerationLog;
use App\Services\BookCuration;
use App\Services\ContentScanner;
use App\Services\FonnteWhatsApp;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BookResource extends Resource
{
    protected static ?string $model = Book::class;
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationGroup = 'Katalog';
    protected static ?string $navigationLabel = 'Buku';
    protected static ?string $pluralModelLabel = 'Buku';
    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $count = Book::where('status', 'pending_review')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Kurasi')
                ->schema([
                    Forms\Components\Placeholder::make('curation')->hiddenLabel()
                        ->content(fn (Book $record): HtmlString => new HtmlString(BookCuration::summaryHtml($record))),
                ])
                ->collapsible()
                ->visible(fn (?Book $record): bool => $record !== null),

            Forms\Components\Section::make('Informasi Buku')
                ->schema([
                    Forms\Components\TextInput::make('title')->label('Judul')->required()->maxLength(255)->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, $set) => $set('slug', \Illuminate\Support\Str::slug($state).'-'.\Illuminate\Support\Str::random(6))),
                    Forms\Components\TextInput::make('slug')->required()->maxLength(255)->unique(ignoreRecord: true),
                    Forms\Components\Select::make('author_id')->label('Author Account')
                        ->relationship('author', 'display_name')->searchable()->preload()->required()
                        ->live()
                        ->afterStateUpdated(fn ($set) => $set('pen_name_id', null)),
                    Forms\Components\Select::make('pen_name_id')->label('Pen Name (publish sebagai)')
                        ->options(fn ($get) => $get('author_id')
                            ? \App\Models\PenName::where('author_id', $get('author_id'))->pluck('name', 'id')
                            : []
                        )->searchable()->preload()
                        ->helperText('Nama yang tampil sebagai penulis di publik. Kosong = default pen name.'),
                    Forms\Components\Select::make('category_id')->label('Kategori')
                        ->relationship('category', 'name')->searchable()->preload(),
                    Forms\Components\Select::make('tags')->label('Tag')
                        ->relationship('tags', 'name')->multiple()->preload()->searchable(),
                    Forms\Components\Textarea::make('description')->label('Deskripsi')->required()->rows(5)->columnSpanFull(),
                    Forms\Components\Textarea::make('table_of_contents')->label('Daftar Isi')->rows(5)->columnSpanFull(),
                ])->columns(2),

            Forms\Components\Section::make('File & Harga')
                ->schema([
                    Forms\Components\TextInput::make('cover_path')->label('Cover URL/path')->required()->columnSpanFull()
                        ->helperText('URL https://... atau path R2 relatif'),
                    Forms\Components\TextInput::make('pdf_master_path')->label('PDF master path')->required()->columnSpanFull()
                        ->helperText('Path file PDF di R2 private bucket'),
                    Forms\Components\TextInput::make('epub_master_path')->label('EPUB master path (opsional)')->columnSpanFull()
                        ->helperText('Path file .epub di local/private storage. Kosongkan kalau buku ini hanya tersedia dalam format PDF.'),
                    Forms\Components\TextInput::make('price')->label('Harga (IDR)')->required()->numeric()
                        ->prefix('Rp')->minValue(15000)->maxValue(500000),
                    Forms\Components\TextInput::make('page_count')->label('Jumlah Halaman')->numeric(),
                    Forms\Components\TextInput::make('file_size_bytes')->label('Ukuran File (bytes)')->numeric(),
                ])->columns(2),

            Forms\Components\Section::make('Status & Moderasi')
                ->schema([
                    Forms\Components\Select::make('status')->required()->options([
                        'draft' => 'Draft',
                        'pending_review' => 'Menunggu Review',
                        'active' => 'Aktif (Live)',
                        'rejected' => 'Ditolak',
                        'archived' => 'Archived',
                    ]),
                    Forms\Components\Toggle::make('ai_disclosure')->label('Disclosure: Penulis pakai AI?'),
                    Forms\Components\Textarea::make('rejection_reason')->label('Alasan Penolakan')->rows(2)->columnSpanFull(),
                    Forms\Components\DateTimePicker::make('submitted_at')->label('Disubmit pada'),
                    Forms\Components\DateTimePicker::make('approved_at')->label('Disetujui pada'),
                ])->columns(2)->collapsed(),

            Forms\Components\Section::make('Statistik (read-only)')
                ->schema([
                    Forms\Components\TextInput::make('sales_count')->label('Terjual')->numeric()->disabled(),
                    Forms\Components\TextInput::make('total_revenue')->label('Total Revenue')->numeric()->disabled()->prefix('Rp'),
                ])->columns(2)->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Default hanya kolom penting supaya tidak scroll horizontal; sisanya
            // bisa dinyalakan lewat tombol "kolom" di kanan atas tabel.
            ->columns([
                Tables\Columns\ImageColumn::make('cover_path')->label('Cover')->size(48)->toggleable(),
                Tables\Columns\TextColumn::make('title')->label('Judul')->sortable()->weight('semibold')->wrap()
                    ->description(fn (Book $r): string => $r->penName?->name ?? $r->author?->display_name ?? '—')
                    // Pen name & author ikut dicari walau kolomnya disembunyikan
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->where('title', 'like', "%{$search}%")
                        ->orWhereHas('penName', fn (Builder $p) => $p->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('author', fn (Builder $p) => $p->where('display_name', 'like', "%{$search}%")))),
                Tables\Columns\TextColumn::make('penName.name')->label('Pen Name')
                    ->placeholder('— default —')->wrap()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('author.display_name')->label('Author Account')->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('category.name')->label('Kategori')->badge()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('price')->label('Harga')->sortable()->toggleable()
                    ->formatStateUsing(fn ($state): string => 'Rp '.number_format((float) $state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('status')->badge()->toggleable()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Draft',
                        'pending_review' => 'Review',
                        'active' => 'Aktif',
                        'rejected' => 'Ditolak',
                        'archived' => 'Arsip',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'pending_review' => 'warning',
                        'rejected' => 'danger',
                        'archived' => 'gray',
                        default => 'secondary',
                    }),
                Tables\Columns\TextColumn::make('curation')->label('Skor')->badge()->toggleable()
                    ->state(fn (Book $r): int => BookCuration::evaluate($r)['score'])
                    ->color(fn (Book $r): string => BookCuration::evaluate($r)['color'])
                    ->tooltip(function (Book $r): string {
                        $c = BookCuration::evaluate($r);
                        $notes = [...$c['issues'], ...$c['warnings']];

                        return $c['label'].($notes ? ': '.implode('; ', $notes) : '');
                    }),
                Tables\Columns\TextColumn::make('sales_count')->label('Terjual')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('approved_at')->label('Disetujui')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Dibuat')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['penName', 'author.user', 'category']))
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options([
                    'draft' => 'Draft', 'pending_review' => 'Pending Review',
                    'active' => 'Active', 'rejected' => 'Rejected', 'archived' => 'Archived',
                ]),
                SelectFilter::make('category_id')->label('Kategori')->relationship('category', 'name'),
            ])
            ->actions([
                // Approve cepat (tombol langsung kelihatan kalau status pending/draft)
                Tables\Actions\Action::make('approve')->label('Approve')
                    ->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
                    ->button()->size('sm')
                    ->modalDescription(fn (Book $r): HtmlString => new HtmlString(BookCuration::summaryHtml($r)))
                    ->visible(fn (Book $r): bool => in_array($r->status, ['pending_review', 'draft']))
                    ->action(fn (Book $r) => static::approveBook($r, notify: true)),

                Tables\Actions\Action::make('feedback')->label('Email perbaikan ke penulis')
                    ->icon('heroicon-o-envelope')->color('warning')
                    ->iconButton()->tooltip('Email perbaikan ke penulis')
                    ->visible(fn (Book $r): bool => $r->status !== 'archived'
                        && filled($r->author?->user?->email)
                        && BookCuration::evaluate($r)['belowMinimum'])
                    ->modalHeading('Kirim poin perbaikan ke penulis')
                    ->modalDescription(function (Book $r): string {
                        $sent = $r->ai_moderation_result['feedback_sent_at'] ?? null;

                        return 'Ke: '.$r->author->user->email
                            .($sent ? ' · terakhir dikirim '.\Illuminate\Support\Carbon::parse($sent)->translatedFormat('j M Y H:i') : '');
                    })
                    ->modalSubmitActionLabel('Kirim email')
                    ->fillForm(fn (Book $r): array => ['points' => implode("\n", BookCuration::evaluate($r)['fixes'])])
                    ->form([
                        Forms\Components\Textarea::make('points')->label('Poin perbaikan (satu baris satu poin)')
                            ->required()->rows(7),
                    ])
                    ->action(function (Book $r, array $data): void {
                        $points = array_values(array_filter(array_map('trim', explode("\n", $data['points']))));

                        try {
                            Mail::to($r->author->user->email)->queue(new BookFeedbackMail($r, $points));
                        } catch (\Throwable $e) {
                            Log::warning('BookFeedbackMail queue failed: '.$e->getMessage());
                            Notification::make()->title('Email gagal dikirim')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        $r->forceFill(['ai_moderation_result' => array_merge($r->ai_moderation_result ?? [], [
                            'feedback_sent_at' => now()->toIso8601String(),
                        ])])->saveQuietly();

                        Notification::make()->title('Email perbaikan dikirim ke penulis')->success()->send();
                    }),

                // Sisanya masuk dropdown 3-dot biar ga makan lebar tabel
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('reject')->label('Reject')
                        ->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (Book $r): bool => $r->status !== 'rejected')
                        ->form([
                            Forms\Components\Textarea::make('reason')->label('Alasan')->required()->rows(3),
                        ])
                        ->action(function (Book $r, array $data): void {
                            $r->update(['status' => 'rejected', 'rejection_reason' => $data['reason']]);

                            ModerationLog::create([
                                'book_id' => $r->id,
                                'provider' => 'admin',
                                'decision' => 'reject',
                                'admin_id' => auth()->id(),
                                'reason' => $data['reason'],
                            ]);

                            $author = $r->author?->user;
                            if ($author?->phone) {
                                app(FonnteWhatsApp::class)->send(
                                    $author->phone,
                                    "Halo {$author->name},\n\nBuku \"{$r->title}\" belum bisa kami publikasikan.\n\nAlasan: {$data['reason']}\n\nKamu bisa edit & submit ulang dari dashboard penulis."
                                );
                            }

                            if ($author?->email) {
                                try {
                                    Mail::to($author->email)->queue(new BookRejectedMail($r, $data['reason']));
                                } catch (\Throwable $e) {
                                    Log::warning('BookRejectedMail queue failed: '.$e->getMessage());
                                }
                            }

                            Notification::make()->title('Buku ditolak & author dinotifikasi')->warning()->send();
                        }),
                    Tables\Actions\EditAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Bulk approve — ceklis beberapa buku, approve sekaligus
                    Tables\Actions\BulkAction::make('bulk_approve')
                        ->label('Approve Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Approve buku terpilih?')
                        ->modalDescription('Buku dengan status Draft / Menunggu Review akan langsung di-publish (LIVE). Author dinotifikasi via WA & email.')
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                            $approved = 0;
                            $skipped = 0;
                            foreach ($records as $book) {
                                // Yang terindikasi pornografi harus di-approve satu per satu
                                if (! in_array($book->status, ['pending_review', 'draft'], true)
                                    || ContentScanner::inspect($book)['porn']) {
                                    $skipped++;
                                    continue;
                                }
                                static::approveBook($book, notify: false);
                                $approved++;
                            }
                            Notification::make()
                                ->title("{$approved} buku di-approve".($skipped ? ", {$skipped} dilewati (sudah live/ditolak atau terindikasi pornografi)" : ''))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Logic approve buku — dipakai single action + bulk action.
     */
    public static function approveBook(Book $r, bool $notify = true): void
    {
        $r->update(['status' => 'active', 'approved_at' => now(), 'approved_by' => auth()->id()]);

        ModerationLog::create([
            'book_id' => $r->id,
            'provider' => 'admin',
            'decision' => 'approve',
            'admin_id' => auth()->id(),
        ]);

        // Regenerate preview kalau belum ada
        if (! $r->preview_pdf_path) {
            GeneratePreviewJob::dispatch($r->id);
        }

        // Generate OG card untuk share Facebook/Twitter
        \App\Jobs\GenerateOgCardJob::dispatch($r->id);

        // WA notif ke author
        $author = $r->author?->user;
        if ($author?->phone) {
            $url = route('books.show', $r->slug);
            app(FonnteWhatsApp::class)->send(
                $author->phone,
                "Halo {$author->name}! 🎉\n\nBuku kamu \"{$r->title}\" sudah LIVE di bukudigi.com!\n\nLihat: {$url}\n\nRoyalti akan otomatis masuk ke saldo kamu tiap ada pembelian."
            );
        }

        // Email notif ke author
        if ($author?->email) {
            try {
                Mail::to($author->email)->queue(new BookApprovedMail($r));
            } catch (\Throwable $e) {
                Log::warning('BookApprovedMail queue failed: '.$e->getMessage());
            }
        }

        // Auto-post ke Facebook Page (kalau env sudah dikonfigurasi)
        \App\Jobs\PostBookToFacebookJob::dispatch($r->id)->delay(now()->addSeconds(5));

        if ($notify) {
            Notification::make()->title('Buku disetujui & author dinotifikasi')->success()->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit' => Pages\EditBook::route('/{record}/edit'),
        ];
    }
}
