<x-filament-panels::page>
    <form wire:submit="save" class="lm-stack">
        {{ $this->form }}

        <div class="lm-actions-end">
            <x-filament::button type="submit" icon="heroicon-o-check">
                Salvar perfil
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
