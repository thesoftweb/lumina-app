@extends('portal.layout')

@section('title', $event->name)

@section('content')
@php
    use App\Models\EventParticipant;
    use App\Services\Portal\PortalInvoice;

    $date = $event->agendaDate();
    $open = $event->acceptsPayments();
@endphp

<div class="mx-auto max-w-3xl">
    <div class="mb-6">
        <a href="{{ route('portal.agendas.index') }}" class="portal-focus inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">
            <svg aria-hidden="true" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 19-7-7 7-7" /></svg>
            Voltar para a agenda
        </a>
    </div>

    <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-green-100 bg-verde-claro px-5 py-5 sm:px-8 sm:py-6">
            <p class="text-sm font-extrabold uppercase tracking-[0.12em] text-verde-secundaria">{{ $event->typeLabel() }}</p>
            <h1 class="mt-2 text-2xl font-extrabold leading-tight text-gray-900 sm:text-3xl">{{ $event->name }}</h1>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                @if ($event->starts_at)
                    <div>
                        <dt class="text-gray-600">Quando</dt>
                        <dd class="font-bold text-gray-900">{{ $event->starts_at->format('d/m/Y') }}@if ($event->starts_at->format('H:i') !== '00:00') às {{ $event->starts_at->format('H:i') }}@endif</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-gray-600">Contribuição</dt>
                    <dd class="font-bold text-gray-900">{{ PortalInvoice::money($event->amount) }} por aluno</dd>
                </div>
                @if ($event->due_date)
                    <div>
                        <dt class="text-gray-600">Contribua até</dt>
                        <dd class="font-bold text-gray-900">{{ $event->due_date->format('d/m/Y') }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        @if ($event->description)
            <div class="whitespace-pre-line px-5 py-6 text-gray-700 sm:px-8">{{ $event->description }}</div>
        @endif
    </article>

    <section aria-labelledby="titulo-contribuicoes" class="mt-6">
        <h2 id="titulo-contribuicoes" class="mb-1 text-xl font-bold text-gray-900">Contribuição de cada filho</h2>
        <p class="mb-4 text-sm text-gray-600">A contribuição é opcional e individual: cada filho tem o seu pagamento.</p>

        @forelse ($children as $child)
            @php
                $enrollment = $child['enrollment'];
                $participant = $child['participant'];
            @endphp
            <div class="mb-3 flex flex-col gap-3 rounded-xl border bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between {{ $child['state'] === EventParticipant::PAID ? 'border-green-200' : 'border-gray-200' }}">
                <div>
                    <p class="font-extrabold text-gray-900">{{ $enrollment->student->name }}</p>
                    <p class="text-sm text-gray-600">{{ $enrollment->classroom?->name }} · {{ PortalInvoice::money($event->amount) }}</p>
                </div>

                @if ($child['state'] === EventParticipant::PAID)
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full bg-verde-claro px-3 py-1 text-sm font-bold text-verde-secundaria">
                            Pago{{ $participant->paidOn() ? ' em '.$participant->paidOn()->format('d/m/Y') : '' }}
                        </span>
                        @foreach ($participant->invoice->payments->where('amount', '>', 0) as $payment)
                            <a href="{{ route('portal.payments.receipt', $payment) }}" target="_blank" rel="noopener" class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 hover:border-azul-principal hover:text-azul-principal">Recibo<span class="sr-only"> (abre em nova aba)</span></a>
                        @endforeach
                    </div>
                @elseif ($open)
                    <button type="button" data-pix-method="POST" data-pix-url="{{ route('portal.events.pay', [$event, $enrollment]) }}"
                        class="js-pix portal-focus inline-flex min-h-11 items-center justify-center rounded-lg bg-verde-principal px-5 text-sm font-bold text-white transition hover:bg-verde-hover">
                        {{ $child['state'] === EventParticipant::PENDING ? 'Continuar pagamento' : 'Contribuir com PIX' }}
                    </button>
                @else
                    <span class="text-sm font-semibold text-gray-500">Prazo encerrado</span>
                @endif
            </div>
        @empty
            <p class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-600 shadow-sm">Nenhum dos seus filhos participa deste evento.</p>
        @endforelse
    </section>
</div>

@include('portal.partials.pix-modal')
@endsection
