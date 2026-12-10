@extends('portal.layout')

@section('title', 'Faturas')

@section('content')
<div class="mb-6">
    <h1 class="text-3xl font-bold text-azul-principal">Faturas</h1>
</div>

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <nav aria-label="Faturas" class="inline-flex rounded-xl border border-gray-200 bg-white p-1 shadow-sm">
        @foreach (['pagar' => 'A pagar ('.$unpaid->count().')', 'pagas' => 'Pagas'] as $key => $label)
            <a href="{{ route('portal.invoices.index', array_filter(['aba' => $key, 'aluno' => $studentId])) }}" @if ($tab === $key) aria-current="page" @endif
                class="portal-link inline-flex min-h-11 items-center rounded-lg px-5 text-sm font-bold transition {{ $tab === $key ? 'bg-azul-principal text-white' : 'text-gray-600 hover:text-azul-principal' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if ($students->count() > 1)
        <form method="GET" action="{{ route('portal.invoices.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="aba" value="{{ $tab }}">
            <label for="aluno" class="text-sm font-bold text-gray-700">Aluno</label>
            <select id="aluno" name="aluno" onchange="this.form.submit()" class="focus-azul min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm">
                <option value="">Todos</option>
                @foreach ($students as $student)
                    <option value="{{ $student->id }}" @selected($studentId === $student->id)>{{ $student->name }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="min-h-11 rounded-lg border px-3 text-sm font-bold">Filtrar</button></noscript>
        </form>
    @endif
</div>

@if ($tab === 'pagar')
    @if ($unpaid->isEmpty())
        <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600 shadow-sm">Nenhuma fatura em aberto. Tudo em dia!</div>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($unpaid as $invoice)
                @include('portal.partials.invoice')
            @endforeach
        </div>
        @if ($unpaid->contains(fn ($invoice) => $invoice->isPastDue()))
            <p class="mt-4 text-sm text-gray-500">* Faturas vencidas: valor com multa e juros estimados. O valor exato aparece no app do banco ou no boleto.</p>
        @endif
    @endif
@else
    @if ($paid->isEmpty())
        <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-600 shadow-sm">Nenhuma fatura paga ainda.</div>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($paid as $invoice)
                @include('portal.partials.invoice')
            @endforeach
        </div>
        <div class="mt-6">{{ $paid->links() }}</div>
    @endif
@endif

@include('portal.partials.pix-modal')
@endsection
