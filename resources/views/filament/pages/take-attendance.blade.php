<x-filament-panels::page>
    <div class="lm-stack">
        <div class="lm-filters">
            <label class="lm-field">
                <span class="lm-field-label">Turma</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="classroomId">
                        <option value="">Selecione</option>
                        @foreach ($this->getClassrooms() as $classroom)
                            <option value="{{ $classroom->id }}">{{ $classroom->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label class="lm-field">
                <span class="lm-field-label">Data</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="date" max="{{ now()->toDateString() }}" />
                </x-filament::input.wrapper>
            </label>
        </div>

        @if ($dateError)
            <x-filament::callout color="danger" icon="heroicon-o-exclamation-triangle" :heading="$dateError" />
        @elseif ($classroomId && count($attendance))
            @if ($readOnlyReason)
                <x-filament::callout color="warning" icon="heroicon-o-lock-closed" :heading="$readOnlyReason" />
            @endif

            <div class="lm-card lm-card--flush">
                <div class="lm-scroll">
                    <table class="lm-table">
                        <thead>
                            <tr>
                                <th>Aluno</th>
                                <th class="lm-center">Presente</th>
                                <th class="lm-center">Justificada</th>
                                <th>Justificativa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($attendance as $enrollmentId => $state)
                                <tr>
                                    <td class="lm-strong">{{ $state['name'] }}</td>
                                    <td class="lm-center">
                                        <x-filament::input.checkbox wire:model="attendance.{{ $enrollmentId }}.present" :disabled="(bool) $readOnlyReason" />
                                    </td>
                                    <td class="lm-center">
                                        <x-filament::input.checkbox wire:model="attendance.{{ $enrollmentId }}.justified" :disabled="(bool) $readOnlyReason" />
                                    </td>
                                    <td class="lm-wide">
                                        <x-filament::input.wrapper :disabled="(bool) $readOnlyReason">
                                            <x-filament::input wire:model="attendance.{{ $enrollmentId }}.justification" :disabled="(bool) $readOnlyReason" />
                                        </x-filament::input.wrapper>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @unless ($readOnlyReason)
                <div>
                    <x-filament::button wire:click="save" icon="heroicon-o-check">Salvar frequência</x-filament::button>
                </div>
            @endunless
        @elseif ($classroomId)
            <x-filament::empty-state icon="heroicon-o-user-group" heading="Nenhuma matrícula ativa encontrada" description="A turma escolhida não tem alunos com matrícula ativa." />
        @endif
    </div>
</x-filament-panels::page>
