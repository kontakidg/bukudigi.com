<x-filament-panels::page>
    <form wire:submit="send">
        {{ $this->form }}

        <div style="margin-top:1.5rem;display:flex;gap:.75rem">
            <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">
                Kirim email
            </x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\BookResource::getUrl('index')">
                Batal
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
