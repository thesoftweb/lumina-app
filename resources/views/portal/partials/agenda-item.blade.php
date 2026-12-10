{{-- Um item da agenda: comunicado ou evento com contribuição. --}}
<a href="{{ $item['url'] }}" class="portal-link flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-azul-principal hover:shadow-md {{ $muted ?? false ? 'opacity-80' : '' }}">
    <time datetime="{{ $item['date']->toDateString() }}" class="flex h-14 w-14 flex-none flex-col items-center justify-center rounded-xl {{ $item['kind'] === 'event' ? 'bg-verde-principal' : 'bg-azul-principal' }} text-white">
        <span class="text-lg font-extrabold leading-none">{{ $item['date']->format('d') }}</span>
        <span class="text-[11px] font-bold uppercase">{{ $item['date']->locale('pt_BR')->translatedFormat('M') }}</span>
    </time>
    <span class="min-w-0 flex-1">
        <span class="flex flex-wrap items-center gap-2">
            <span class="font-extrabold text-gray-900">{{ $item['title'] }}</span>
            @if ($item['isNew'])
                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">Novo</span>
            @endif
        </span>
        <span class="mt-0.5 block text-sm text-gray-600">
            {{ $item['date']->locale('pt_BR')->translatedFormat('l, d \d\e F') }}@if ($item['date']->format('H:i') !== '00:00') · {{ $item['date']->format('H:i') }}@endif
            @if ($item['kind'] === 'event')
                · <span class="font-bold text-verde-secundaria">Contribuição de {{ \App\Services\Portal\PortalInvoice::money($item['amount']) }} por aluno</span>
            @endif
        </span>
    </span>
    <svg aria-hidden="true" class="h-5 w-5 flex-none text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7" /></svg>
</a>
