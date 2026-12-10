@extends('portal.layout')

@section('title', 'Alunos')

@section('content')
@php
    use App\Http\Controllers\Portal\PortalController;
    use App\Services\Admissions\EnrollmentKit;
@endphp

<div class="mb-6 md:mb-8">
    <h1 class="text-3xl font-bold text-azul-principal">Alunos</h1>
    <p class="mt-1 text-gray-600">Matrículas, boletim, frequência e documentos de cada filho.</p>
</div>

@forelse ($students as $student)
    <section id="aluno-{{ $student->id }}" aria-labelledby="nome-{{ $student->id }}" class="mb-8 scroll-mt-40">
        <h2 id="nome-{{ $student->id }}" class="mb-3 text-2xl font-bold text-gray-900">{{ $student->name }}</h2>

        @forelse ($student->enrollments->sortByDesc(fn ($e) => [$e->academicYear?->year ?? 0, $e->id]) as $enrollment)
            @php
                $kit = EnrollmentKit::for($enrollment);
                $documents = $kit->documents();
                $frequency = $attendance[$enrollment->id] ?? null;
            @endphp
            <article class="mb-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-extrabold text-gray-900">{{ $enrollment->academicYear?->description ?? 'Ano letivo não informado' }}</h3>
                        <p class="text-sm text-gray-600">{{ $enrollment->classroom?->name ?? 'Turma a definir' }}@if ($enrollment->classroom?->level) · {{ $enrollment->classroom->level->name }}@endif</p>
                    </div>
                    @include('portal.partials.enrollment-badge')
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-gray-500">Matrícula</dt>
                        <dd class="font-bold text-gray-900">{{ $enrollment->number() }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Data da matrícula</dt>
                        <dd class="font-bold text-gray-900">{{ ($enrollment->enrollment_date ?? $enrollment->created_at)?->format('d/m/Y') }}</dd>
                    </div>
                    @if ($frequency && ($frequency['total'] ?? 0) > 0)
                        <div>
                            <dt class="text-gray-500">Frequência</dt>
                            <dd class="font-bold {{ ($frequency['percentage'] ?? 100) < 75 ? 'text-red-700' : 'text-verde-secundaria' }}">{{ number_format((float) $frequency['percentage'], 1, ',', '.') }}%</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Faltas</dt>
                            <dd class="font-bold text-gray-900">{{ $frequency['absences'] }}@if (($frequency['justified'] ?? 0) > 0) <span class="font-normal text-gray-500">({{ $frequency['justified'] }} justificadas)</span>@endif</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    @if (PortalController::hasSchoolRecords($enrollment))
                        <a href="{{ route('portal.enrollments.report-card', $enrollment) }}" target="_blank" rel="noopener" class="portal-focus inline-flex min-h-11 items-center rounded-lg bg-azul-principal px-4 text-sm font-bold text-white transition hover:bg-azul-hover">Boletim<span class="sr-only"> (abre em nova aba)</span></a>
                    @endif
                    @if ($kit->isAvailable())
                        <a href="{{ route('portal.enrollments.guide', $enrollment) }}" target="_blank" rel="noopener" class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">Guia do aluno<span class="sr-only"> (abre em nova aba)</span></a>
                    @endif
                    <a href="{{ route('portal.enrollments.contract', $enrollment) }}" target="_blank" rel="noopener" class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">Contrato<span class="sr-only"> (abre em nova aba)</span></a>
                    @foreach ($documents as $document)
                        <a href="{{ route('portal.enrollments.document', [$enrollment, $document]) }}" target="_blank" rel="noopener" class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">{{ $document->title }}<span class="sr-only"> (abre em nova aba)</span></a>
                    @endforeach
                </div>
            </article>
        @empty
            <p class="rounded-xl border border-gray-200 bg-white p-5 text-gray-600 shadow-sm">Nenhuma matrícula em andamento.</p>
        @endforelse
    </section>
@empty
    <p class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600 shadow-sm">Nenhum aluno vinculado a este cadastro.</p>
@endforelse
@endsection
