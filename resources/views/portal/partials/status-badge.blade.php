@php
    $toneClasses = [
        'paid' => 'bg-verde-claro text-verde-secundaria',
        'overdue' => 'bg-red-100 text-red-800',
        'partial' => 'bg-amber-100 text-amber-800',
        'open' => 'bg-azul-claro text-azul-hover',
    ];
@endphp
<span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $toneClasses[$status['tone']] ?? $toneClasses['open'] }}">{{ $status['label'] }}</span>
