@extends('portal.layout')

@section('title', 'Início')

@section('content')
@php
    use App\Services\Portal\PortalAuth;
    use App\Services\Portal\PortalInvoice;
    use Illuminate\Support\Str;
@endphp

<div class="mb-6 md:mb-8">
    <p class="mb-1 text-xs font-bold uppercase tracking-[0.18em] text-verde-secundaria">Área da família</p>
    <h1 class="text-3xl font-bold text-azul-principal md:text-4xl">Olá, {{ Str::before(trim($customer->name), ' ') }}!</h1>
    <p class="mt-1 text-gray-600">Responsável financeiro · CPF {{ PortalAuth::formatDocument($customer->document) }}</p>
</div>

@if ($overdue->isNotEmpty())
    <section aria-labelledby="titulo-atraso" class="mb-6 flex flex-col gap-4 rounded-2xl border border-red-200 bg-red-50 p-5 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 id="titulo-atraso" class="text-lg font-extrabold text-red-800">
                {{ $overdue->count() }} {{ $overdue->count() === 1 ? 'fatura vencida' : 'faturas vencidas' }}
            </h2>
            <p class="text-sm text-red-700">Total atualizado: <strong>{{ PortalInvoice::money($overdueTotal) }}</strong> (estimado, com multa e juros).</p>
        </div>
        <a href="{{ route('portal.invoices.index') }}" class="portal-link inline-flex min-h-11 items-center justify-center rounded-lg bg-red-700 px-5 font-bold text-white transition hover:bg-red-800">Ver e pagar</a>
    </section>
@endif

<div class="grid gap-6 lg:grid-cols-3">
    <section aria-labelledby="titulo-proxima" class="lg:col-span-2">
        <h2 id="titulo-proxima" class="mb-3 text-xl font-bold text-gray-900">Próxima fatura</h2>
        @if ($next)
            @include('portal.partials.invoice', ['invoice' => $next])
        @else
            <div class="rounded-xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">
                {{ $overdue->isEmpty() ? 'Tudo em dia: nenhuma fatura em aberto.' : 'Nenhuma outra fatura a vencer.' }}
                <a href="{{ route('portal.invoices.index', ['aba' => 'pagas']) }}" class="portal-link rounded font-bold text-azul-principal underline underline-offset-4">Ver faturas pagas</a>
            </div>
        @endif
    </section>

    <section aria-labelledby="titulo-agenda">
        <h2 id="titulo-agenda" class="mb-3 text-xl font-bold text-gray-900">Próximos avisos</h2>
        <div class="rounded-xl border border-gray-200 bg-white p-2 shadow-sm">
            @forelse ($agendas as $item)
                <a href="{{ $item['url'] }}" class="portal-link flex items-center gap-3 rounded-lg p-3 hover:bg-azul-claro">
                    <span class="flex h-12 w-12 flex-none flex-col items-center justify-center rounded-lg {{ $item['kind'] === 'event' ? 'bg-verde-principal' : 'bg-azul-principal' }} text-white">
                        <span class="text-sm font-extrabold leading-none">{{ $item['date']->format('d') }}</span>
                        <span class="text-[10px] font-bold uppercase">{{ $item['date']->locale('pt_BR')->translatedFormat('M') }}</span>
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-gray-900">{{ $item['title'] }}</span>
                        @if ($item['kind'] === 'event')
                            <span class="block text-xs font-bold text-verde-secundaria">Contribuição de {{ PortalInvoice::money($item['amount']) }}</span>
                        @endif
                    </span>
                </a>
            @empty
                <p class="p-3 text-sm text-gray-600">Nenhum aviso para os próximos dias.</p>
            @endforelse
            <a href="{{ route('portal.agendas.index') }}" class="portal-link block rounded-lg p-3 text-sm font-bold text-azul-principal hover:bg-azul-claro">Ver agenda completa →</a>
        </div>
    </section>
</div>

<section aria-labelledby="titulo-alunos" class="mt-8">
    <h2 id="titulo-alunos" class="mb-3 text-xl font-bold text-gray-900">Alunos</h2>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($students as $student)
            @php($enrollment = $student->currentEnrollment)
            <a href="{{ route('portal.enrollments.index') }}#aluno-{{ $student->id }}" class="portal-link block rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-azul-principal hover:shadow-md">
                <p class="text-lg font-extrabold text-gray-900">{{ $student->name }}</p>
                @if ($enrollment)
                    <p class="mt-1 text-sm text-gray-600">{{ $enrollment->classroom?->name ?? 'Turma a definir' }} · {{ $enrollment->academicYear?->description ?? 'Ano não informado' }}</p>
                    <div class="mt-3">@include('portal.partials.enrollment-badge', ['enrollment' => $enrollment])</div>
                @else
                    <p class="mt-1 text-sm text-gray-600">Sem matrícula em andamento.</p>
                @endif
                <p class="mt-3 text-sm font-bold text-azul-principal">Boletim e documentos →</p>
            </a>
        @endforeach
    </div>
</section>

@include('portal.partials.pix-modal')
@endsection
