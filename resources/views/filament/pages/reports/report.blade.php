<x-filament-panels::page>
    {{ $this->form }}

    <div class="rp-stack">
        @include('reports.partials.document', ['document' => $this->document()])
    </div>
</x-filament-panels::page>
