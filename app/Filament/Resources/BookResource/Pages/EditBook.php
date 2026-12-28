<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
use App\Services\BookCuration;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_pdf')->label('Lihat PDF')
                ->icon('heroicon-o-document-magnifying-glass')->color('gray')
                ->url(fn (): string => route('admin.books.pdf', $this->record), shouldOpenInNewTab: true)
                ->visible(fn (): bool => filled($this->record->pdf_master_path)),
            Actions\Action::make('feedback')->label('Email perbaikan')
                ->icon('heroicon-o-envelope')->color('warning')
                ->url(fn (): string => BookResource::getUrl('feedback', ['record' => $this->record]))
                ->visible(fn (): bool => $this->record->status !== 'archived'
                    && filled($this->record->author?->user?->email)
                    && BookCuration::evaluate($this->record)['belowMinimum']),
            Actions\DeleteAction::make(),
        ];
    }
}
