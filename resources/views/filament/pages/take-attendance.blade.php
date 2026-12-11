<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-2">
            <label>Turma
                <select wire:model.live="classroomId" class="w-full rounded-lg">
                    <option value="">Selecione</option>
                    @foreach ($this->getClassrooms() as $classroom)
                        <option value="{{ $classroom->id }}">{{ $classroom->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Data <input type="date" wire:model.live="date" max="{{ now()->toDateString() }}" class="w-full rounded-lg"></label>
        </div>
        @if ($dateError)
            <p class="rounded-lg bg-danger-50 p-3 text-sm font-medium text-danger-700">{{ $dateError }}</p>
        @elseif ($classroomId && count($attendance))
            @if ($readOnlyReason)
                <p class="rounded-lg bg-warning-50 p-3 text-sm font-medium text-warning-700">{{ $readOnlyReason }}</p>
            @endif
            <table class="w-full text-sm">
                <thead><tr><th>Aluno</th><th>Presente</th><th>Justificada</th><th>Justificativa</th></tr></thead>
                <tbody>
                @foreach ($attendance as $enrollmentId => $state)
                    <tr>
                        <td>{{ $state['name'] }}</td>
                        <td><input type="checkbox" wire:model="attendance.{{ $enrollmentId }}.present"></td>
                        <td><input type="checkbox" wire:model="attendance.{{ $enrollmentId }}.justified"></td>
                        <td><input wire:model="attendance.{{ $enrollmentId }}.justification" class="w-full rounded-lg"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @unless ($readOnlyReason)
                <x-filament::button wire:click="save">Salvar frequência</x-filament::button>
            @endunless
        @elseif ($classroomId)
            <p>Nenhuma matrícula ativa encontrada.</p>
        @endif
    </div>
</x-filament-panels::page>
