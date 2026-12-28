<?php

namespace App\Filament\Resources\BookResource\Pages;

use App\Filament\Resources\BookResource;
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
            Actions\DeleteAction::make(),
        ];
    }
}
