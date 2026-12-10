{{--
    Kit da matrícula: arquivos para a secretaria baixar e enviar à família (WhatsApp ou e-mail).
    Usa só componentes do Filament e estilos inline: o painel não tem tema próprio com Tailwind.
    $kit: App\Services\Admissions\EnrollmentKit
--}}
@php
    $enrollment = $kit->enrollment;
    $documents = $kit->documents();
    $files = collect([
        [
            'title' => 'Guia do aluno '.$enrollment->academicYear?->year,
            'hint' => 'Boas-vindas, turma, início das aulas, valores e rotina escolar.',
            'open' => route('enrollments.guide', $enrollment),
            'download' => route('enrollments.guide', ['enrollment' => $enrollment, 'download' => 1]),
        ],
        [
            'title' => 'Contrato de matrícula',
            'hint' => 'Abre para imprimir ou salvar em PDF pelo navegador.',
            'open' => route('enrollments.contract', ['enrollment' => $enrollment, 'print' => 1]),
            'download' => null,
        ],
    ])->concat($documents->map(fn ($document) => [
        'title' => $document->title,
        'hint' => $document->description,
        'open' => route('assistant-documents.file', $document),
        'download' => route('assistant-documents.file', ['assistantDocument' => $document, 'download' => 1]),
    ]));
@endphp

<div style="display: flex; flex-direction: column; gap: 0.75rem">
    @foreach ($files as $file)
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.75rem 1rem; border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 0.5rem">
            <div style="min-width: 0">
                <div style="font-weight: 600">{{ $file['title'] }}</div>
                @if (filled($file['hint']))
                    <div style="font-size: 0.8125rem; opacity: 0.7">{{ $file['hint'] }}</div>
                @endif
            </div>
            <div style="display: flex; gap: 0.5rem; flex-shrink: 0">
                <x-filament::button tag="a" :href="$file['open']" target="_blank" size="sm" color="gray" icon="heroicon-o-eye">
                    Abrir
                </x-filament::button>
                @if ($file['download'])
                    <x-filament::button tag="a" :href="$file['download']" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                        Baixar
                    </x-filament::button>
                @endif
            </div>
        </div>
    @endforeach

    @if ($documents->isEmpty())
        <p style="font-size: 0.8125rem; opacity: 0.7">
            Nenhum documento marcado "no kit" para esta série. Cadastre a lista de material e o calendário em Atendimento › Documentos para envio.
        </p>
    @endif

    <p style="font-size: 0.8125rem; opacity: 0.7">
        Os textos do guia ficam no ano letivo (seção "Kit da matrícula") e os valores de livros e fardamento na aba "Valores padrão".
    </p>
</div>
