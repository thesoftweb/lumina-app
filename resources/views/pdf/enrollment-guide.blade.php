{{--
    Guia do aluno em PDF (dompdf): parte do kit da matrícula. Dados de App\Services\Admissions\EnrollmentKit.
    Os textos de boas-vindas e da rotina vêm do ano letivo, com as variáveis já trocadas.
--}}
@php
    use App\Services\Admissions\EnrollmentKit;

    /** @var EnrollmentKit $kit */
    $enrollment = $kit->enrollment;
    $company = $kit->company;
    $school = [
        'name' => $company?->name,
        'tax_id' => $company?->tax_id,
        'inep_code' => $company?->inep_code,
        'phone' => $company?->phone,
        'email' => $company?->email,
        'address' => $company?->full_address,
    ];
    $year = $enrollment->academicYear;
    $tuition = $kit->tuition();
    $welcome = $kit->render($year?->kit_welcome);
    $routine = $kit->render($year?->kit_routine);
    // Livros, fardamento, material e taxas, nessa ordem (a do enum)
    $kindOrder = array_flip(array_map(fn ($kind) => $kind->value, \App\Enums\SchoolItemKind::cases()));
    $items = $kit->items()->sortBy(fn ($item) => $kindOrder[$item->kind->value])->groupBy(fn ($item) => $item->kind->getLabel());
    $documents = $kit->documents();
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Guia do aluno {{ $year?->year }} - {{ $enrollment->student?->name }}</title>
    @include('pdf.styles')
    <style>
        .guide-text p { margin: 0 0 2.5mm; line-height: 1.55; }
        .guide-text ul, .guide-text ol { margin: 0 0 2.5mm 5mm; padding: 0; }
        .guide-text li { margin-bottom: 1mm; line-height: 1.5; }
        .guide-text h2, .guide-text h3 { margin: 3mm 0 1.5mm; font-size: 10pt; color: #0f172a; }
        .pdf-info { width: 100%; border-collapse: collapse; }
        .pdf-grid { width: 100%; border-collapse: collapse; }
    </style>
</head>
<body>
    @include('pdf.header', ['school' => $school, 'logo' => $company?->logoDataUri()])

    {{-- Rodapé fixo: sai em todas as páginas e nunca sobra sozinho numa página nova --}}
    <div class="pdf-footer">
        Dúvidas? Fale com a secretaria{{ $company?->phone ? ' pelo telefone '.$company->phone : '' }}{{ $company?->email ? ' ou pelo e-mail '.$company->email : '' }}.
    </div>

    <div class="pdf-title">
        Guia do aluno {{ $year?->year }}
        <div class="pdf-subtitle">{{ $enrollment->student?->name }}</div>
    </div>

    <div class="pdf-section">Matrícula</div>
    <table class="pdf-info">
        <tr>
            <td style="width: 50%"><span class="pdf-label">Aluno</span>{{ $enrollment->student?->name }}</td>
            <td><span class="pdf-label">Responsável</span>{{ $enrollment->student?->customer?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td><span class="pdf-label">Turma</span>{{ $enrollment->classroom?->name ?? '—' }}</td>
            <td><span class="pdf-label">Série</span>{{ $kit->gradeLabel() ?? '—' }}</td>
        </tr>
        <tr>
            <td><span class="pdf-label">Início das aulas</span>{{ $kit->startDateLabel() ?? 'A definir' }}</td>
            <td><span class="pdf-label">Matrícula nº</span>{{ $enrollment->number() }}</td>
        </tr>
    </table>

    @if ($welcome)
        <div class="guide-text" style="margin-top: 4mm">{{ $welcome }}</div>
    @endif

    <div class="pdf-section">Valores</div>
    <table class="pdf-grid">
        <tr>
            <th class="left">Item</th>
            <th>Valor</th>
            <th class="left">Observação</th>
        </tr>
        <tr>
            <td class="left">Mensalidade{{ $enrollment->plan ? ' ('.$enrollment->plan->name.')' : '' }}</td>
            <td>{{ $tuition ? EnrollmentKit::money($tuition['final_amount']) : 'A definir' }}</td>
            <td class="left">{{ $kit->paymentDayLabel() ? 'Vencimento no '.$kit->paymentDayLabel().' de cada mês' : '' }}</td>
        </tr>
        @foreach ($items as $kind => $group)
            @foreach ($group as $item)
                <tr>
                    <td class="left">{{ $item->name }}<br><span class="pdf-muted">{{ $kind }}{{ $item->required ? '' : ' · opcional' }}</span></td>
                    <td>{{ EnrollmentKit::money($item->amount) }}</td>
                    <td class="left">
                        {{ $item->notes }}
                        @if (filled($item->sizes))
                            @if (filled($item->notes))<br>@endif
                            <span class="pdf-muted">Tamanhos: {{ implode(', ', $item->sizes) }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        @endforeach
    </table>

    @if ($routine)
        <div class="pdf-section">Rotina escolar</div>
        <div class="guide-text">{{ $routine }}</div>
    @endif

    @if ($documents->isNotEmpty())
        <div class="pdf-section">Enviados junto com este guia</div>
        <ul style="margin: 0 0 0 5mm; padding: 0">
            @foreach ($documents as $document)
                <li>{{ $document->title }}</li>
            @endforeach
        </ul>
    @endif
</body>
</html>
