@php
    $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $p = $projection;
@endphp
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-500 dark:text-gray-400">Período:</span>
        @foreach ([3 => '3 meses', 6 => '6 meses', 12 => '12 meses'] as $value => $label)
            <x-filament::button size="sm" :color="$months === $value ? 'primary' : 'gray'" wire:click="setMonths({{ $value }})">
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>

    @if ($p['first_negative_expected'])
        <div class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-sm text-danger-800 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">
            <strong>Atenção:</strong> pela previsão esperada, o saldo fica negativo em
            <strong>{{ $p['first_negative_expected']->format('d/m/Y') }}</strong>
            e chega a <strong>{{ $money($p['lowest_expected']['value']) }}</strong> em {{ $p['lowest_expected']['date']->format('d/m/Y') }}.
            @if (! $p['first_negative_full'])
                Se todos pagarem em dia, o saldo não fica negativo.
            @endif
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Saldo hoje</div>
            <div class="text-xl font-semibold">{{ $money($p['opening']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Todas as contas ativas</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Menor saldo esperado</div>
            <div @class(['text-xl font-semibold', 'text-danger-600' => $p['lowest_expected']['value'] < 0])>{{ $money($p['lowest_expected']['value']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">em {{ $p['lowest_expected']['date']->format('d/m/Y') }}</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Inadimplência histórica</div>
            <div class="text-xl font-semibold">{{ number_format($p['rate'] * 100, 1, ',', '.') }}%</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Descontada das faturas a vencer na linha "esperado"</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Vencidas a receber</div>
            <div class="text-xl font-semibold">{{ $money($p['overdue_receivable']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Só na linha "se todos pagarem"</div>
        </x-filament::section>
    </div>

    @livewire(\App\Filament\Widgets\CashProjectionChart::class, ['months' => $months], key('cash-projection-'.$months))

    <x-filament::section heading="Previsão por mês">
        <x-slot name="description">
            Entradas: faturas em aberto{{ $p['estimated_tuition'] > 0 ? ', mensalidades ainda sem fatura (estimadas em '.$money($p['estimated_tuition']).')' : '' }} e repasses do cartão.
            Saídas: contas a pagar em aberto (as vencidas contam hoje) e contas fixas.
        </x-slot>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th class="py-2 pr-4 font-medium">Mês</th>
                        <th class="py-2 pr-4 text-right font-medium">Entradas (se todos pagarem)</th>
                        <th class="py-2 pr-4 text-right font-medium">Entradas (esperado)</th>
                        <th class="py-2 pr-4 text-right font-medium">Saídas</th>
                        <th class="py-2 pr-4 text-right font-medium">Saldo final (se todos pagarem)</th>
                        <th class="py-2 text-right font-medium">Saldo final (esperado)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($p['months'] as $month)
                        <tr class="border-b border-gray-100 dark:border-white/5">
                            <td class="py-2 pr-4 font-medium">{{ $month['label'] }}</td>
                            <td class="py-2 pr-4 text-right">{{ $money($month['in_full']) }}</td>
                            <td class="py-2 pr-4 text-right">{{ $money($month['in_expected']) }}</td>
                            <td class="py-2 pr-4 text-right text-danger-600">{{ $money($month['out']) }}</td>
                            <td @class(['py-2 pr-4 text-right', 'text-danger-600 font-semibold' => $month['end_full'] < 0])>{{ $money($month['end_full']) }}</td>
                            <td @class(['py-2 text-right font-semibold', 'text-danger-600' => $month['end_expected'] < 0])>{{ $money($month['end_expected']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="Realizado nos últimos 6 meses" description="Dinheiro que de fato entrou e saiu das contas. Transferências entre contas não contam.">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th class="py-2 pr-4 font-medium">Mês</th>
                        <th class="py-2 pr-4 text-right font-medium">Entradas</th>
                        <th class="py-2 pr-4 text-right font-medium">Saídas</th>
                        <th class="py-2 text-right font-medium">Resultado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($realized as $month)
                        <tr class="border-b border-gray-100 dark:border-white/5">
                            <td class="py-2 pr-4 font-medium">{{ $month['label'] }}</td>
                            <td class="py-2 pr-4 text-right text-success-600">{{ $money($month['in']) }}</td>
                            <td class="py-2 pr-4 text-right text-danger-600">{{ $money($month['out']) }}</td>
                            <td @class(['py-2 text-right font-semibold', 'text-danger-600' => $month['net'] < 0])>{{ $money($month['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
