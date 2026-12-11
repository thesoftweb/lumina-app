<x-filament-widgets::widget>
    <x-filament::section heading="Aniversariantes do mês">
        @if ($this->getStudents()->isEmpty())
            <p class="lm-muted">Nenhum aniversariante das suas turmas neste mês.</p>
        @else
            <ul class="lm-list">
                @foreach ($this->getStudents() as $student)
                    <li class="lm-list-row">
                        <span>
                            <span class="lm-strong">{{ $student->name }}</span>
                            <span class="lm-muted">{{ $student->enrollments->pluck('classroom.name')->filter()->join(', ') }}</span>
                        </span>
                        <span class="lm-nowrap">{{ $student->date_of_birth->format('d/m') }} · {{ now()->year - $student->date_of_birth->year }} anos</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
