<x-filament-panels::page>
    <form wire:submit="save" class="lm-stack lm-narrow">
        {{ $this->form }}

        <x-filament::button type="submit" icon="heroicon-o-check">
            Salvar nova senha
        </x-filament::button>
    </form>
</x-filament-panels::page>
