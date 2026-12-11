@extends('portal.layout')

@section('title', 'Agenda')

@section('content')
<div class="mx-auto max-w-4xl">
    <div class="mb-6 md:mb-8">
        <h1 class="text-3xl font-bold text-azul-principal">Agenda</h1>
        <p class="mt-1 text-gray-600">Avisos, reuniões, eventos e datas importantes das turmas dos seus filhos.</p>
    </div>

    @if ($upcoming->isEmpty() && $past->isEmpty())
        <div class="rounded-2xl border border-gray-200 bg-white px-6 py-12 text-center shadow-sm">
            <p class="font-bold text-gray-900">Nenhuma agenda publicada</p>
            <p class="mt-1 text-sm text-gray-600">Os avisos aparecem aqui quando a escola publica algo para a turma. Alunos com matrícula ainda reservada passam a ver a agenda quando as aulas começam.</p>
        </div>
    @else
        <section aria-labelledby="titulo-proximos">
            <h2 id="titulo-proximos" class="mb-3 text-xl font-bold text-gray-900">Próximos</h2>
            @forelse ($upcoming as $item)
                <div class="mb-3">@include('portal.partials.agenda-item')</div>
            @empty
                <p class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-600 shadow-sm">Nada marcado para os próximos dias.</p>
            @endforelse
        </section>

        @if ($past->isNotEmpty())
            <details class="mt-8 group" @if ($upcoming->isEmpty()) open @endif>
                <summary class="portal-link mb-3 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg text-lg font-bold text-gray-700">
                    Anteriores ({{ $past->count() }})
                    <svg aria-hidden="true" class="h-5 w-5 transition group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" /></svg>
                </summary>
                @foreach ($past as $item)
                    <div class="mb-3">@include('portal.partials.agenda-item', ['muted' => true])</div>
                @endforeach
            </details>
        @endif
    @endif
</div>
@endsection
