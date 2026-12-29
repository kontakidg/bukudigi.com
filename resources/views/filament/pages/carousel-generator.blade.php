<x-filament-panels::page>
    <x-filament-panels::form wire:submit="generate">
        {{ $this->form }}
        <x-filament-panels::form.actions :actions="$this->getFormActions()" />
    </x-filament-panels::form>

    <div wire:poll.15s>
        @if ($notice = $this->notice())
            <p class="text-sm font-medium">{{ $notice }}</p>
        @endif
    </div>

    {{ $this->table }}
</x-filament-panels::page>
