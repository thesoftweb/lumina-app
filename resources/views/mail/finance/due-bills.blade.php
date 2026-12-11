@php
    $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $sections = [
        'Vencidas' => $overdue,
        'Vencem hoje' => $today,
        'Próximos 7 dias' => $upcoming,
    ];
@endphp
<x-mail::message>
# Contas a pagar

@foreach ($sections as $title => $bills)
@if ($bills->isNotEmpty())
## {{ $title }}: {{ $money($bills->sum('amount')) }}

<x-mail::table>
| Vencimento | Conta | Valor |
| :--------- | :---- | ----: |
@foreach ($bills as $bill)
| {{ $bill->due_date->format('d/m') }} | {{ $bill->supplier?->name ? $bill->supplier->name.' — ' : '' }}{{ $bill->titleLabel() }} | {{ $money($bill->amount) }} |
@endforeach
</x-mail::table>
@endif
@endforeach

<x-mail::button :url="$url">
Abrir contas a pagar
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
