@php
    $classes = match ($enrollment->status) {
        \App\Enums\EnrollmentStatus::Active => 'bg-verde-claro text-verde-secundaria',
        \App\Enums\EnrollmentStatus::Reserved => 'bg-azul-claro text-azul-hover',
        \App\Enums\EnrollmentStatus::Started => 'bg-amber-100 text-amber-800',
        \App\Enums\EnrollmentStatus::Completed => 'bg-gray-100 text-gray-700',
        default => 'bg-red-100 text-red-800',
    };
@endphp
<span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $classes }}">{{ $enrollment->status?->getLabel() ?? 'Sem situação' }}</span>
