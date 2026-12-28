<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
use App\Mail\BookFeedbackMail;
use App\Services\BookCuration;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendBookFeedback extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BookResource::class;

    protected static string $view = 'filament.pages.send-book-feedback';

    protected static ?string $title = 'Email perbaikan ke penulis';

    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_if(blank($this->record->author?->user?->email), 404, 'Penulis buku ini belum punya email.');

        $fixes = BookCuration::evaluate($this->record)['fixes'];
        $this->form->fill(['points' => $fixes, 'note' => '']);
    }

    public function getSubheading(): ?string
    {
        $sent = $this->record->ai_moderation_result['feedback_sent_at'] ?? null;

        return $this->record->title.($sent ? ' · terakhir dikirim '.Carbon::parse($sent)->translatedFormat('j M Y H:i') : '');
    }

    public function form(Form $form): Form
    {
        $result = BookCuration::evaluate($this->record);

        return $form->statePath('data')->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Placeholder::make('to')->label('Kepada')
                    ->content($this->record->displayAuthor().' <'.$this->record->author->user->email.'>'),
                Forms\Components\Placeholder::make('score')->label('Skor kurasi')
                    ->content($result['score'].'/100 · '.$result['label'].' (minimal '.BookCuration::minScore().')'),
                Forms\Components\CheckboxList::make('points')->label('Poin yang harus diperbaiki')
                    ->helperText('Hapus centang pada poin yang tidak ingin dikirim.')
                    ->options(array_combine($result['fixes'], $result['fixes'])),
                Forms\Components\Textarea::make('note')->label('Catatan tambahan (opsional)')
                    ->rows(4)->maxLength(1000),
            ]),
        ]);
    }

    public function send(): void
    {
        $data = $this->form->getState();
        $points = array_values($data['points'] ?? []);
        $note = trim((string) ($data['note'] ?? ''));

        if ($points === [] && $note === '') {
            Notification::make()->title('Centang minimal satu poin atau isi catatan')->warning()->send();

            return;
        }

        try {
            Mail::to($this->record->author->user->email)->queue(new BookFeedbackMail($this->record, $points, $note));
        } catch (\Throwable $e) {
            Log::warning('BookFeedbackMail queue failed: '.$e->getMessage());
            Notification::make()->title('Email gagal dikirim')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->record->forceFill(['ai_moderation_result' => array_merge($this->record->ai_moderation_result ?? [], [
            'feedback_sent_at' => now()->toIso8601String(),
        ])])->saveQuietly();

        Notification::make()->title('Email perbaikan dikirim ke penulis')->success()->send();

        $this->redirect(BookResource::getUrl('index'));
    }
}
