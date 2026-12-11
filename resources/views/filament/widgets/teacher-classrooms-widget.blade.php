<x-filament-widgets::widget>
    <x-filament::section heading="Minhas turmas">
        @if ($this->getClassrooms()->isEmpty())
            <p class="lm-muted">Você não está vinculado a nenhuma turma.</p>
        @else
            <div class="lm-grid">
                @foreach ($this->getClassrooms() as $classroom)
                    <div class="lm-card lm-card--soft">
                        <p class="lm-card-title">{{ $classroom->name }}</p>
                        <p class="lm-muted">Nível: {{ $classroom->level?->name ?? '—' }}</p>
                        <div class="lm-card-actions">
                            <x-filament::button
                                tag="a"
                                size="sm"
                                color="gray"
                                outlined
                                icon="heroicon-o-eye"
                                :href="\App\Filament\Resources\Classrooms\ClassroomResource::getUrl('view', ['record' => $classroom])"
                            >
                                Ver turma
                            </x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
