@php
    $money = fn ($value) => number_format((float) $value, 2, ',', '.');
    $currency = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $percent = fn ($value) => $value === null ? '—' : number_format($value * 100, 1, ',', '.').'%';
    $monthNames = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $cost = $indicators['cost_per_student'];
    $delinquency = $indicators['delinquency'];
@endphp
<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Inadimplência</div>
            <div class="text-xl font-semibold">{{ $percent($delinquency['rate']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ $currency($delinquency['unpaid']) }} de {{ $currency($delinquency['due']) }} não pagos até 30 dias após o vencimento
                ({{ $delinquency['from']->format('d/m/Y') }} a {{ $delinquency['until']->format('d/m/Y') }})
            </div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Custo por aluno ({{ $cost['month'] }})</div>
            <div class="text-xl font-semibold">{{ $cost['value'] === null ? '—' : $currency($cost['value']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Despesas do mês ÷ {{ $cost['students'] }} matrícula(s) ativa(s)</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Folha sobre a receita</div>
            <div class="text-xl font-semibold">{{ $percent($indicators['payroll_share']) }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Grupo Pessoal ÷ receitas, últimos 12 meses fechados</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500 dark:text-gray-400">Despesas que mais cresceram</div>
            @forelse ($indicators['growing'] as $item)
                <div class="text-sm"><span class="font-medium">{{ $item['label'] }}</span>: +{{ $percent($item['change']) }}</div>
            @empty
                <div class="text-sm text-gray-500 dark:text-gray-400">Nenhum aumento nos últimos 3 meses</div>
            @endforelse
            <div class="text-xs text-gray-500 dark:text-gray-400">Média mensal dos últimos 3 meses contra os 3 anteriores</div>
        </x-filament::section>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-500 dark:text-gray-400">Ano:</span>
        @foreach ($years as $option)
            <x-filament::button size="sm" :color="$year === $option ? 'primary' : 'gray'" wire:click="setYear({{ $option }})">
                {{ $option }}
            </x-filament::button>
        @endforeach
    </div>

    <x-filament::section>
        <div class="overflow-x-auto">
            <table class="w-full whitespace-nowrap text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <th class="sticky left-0 bg-white py-2 pr-4 text-left font-medium dark:bg-gray-900">Categoria</th>
                        @foreach ($monthNames as $name)
                            <th class="px-2 py-2 text-right font-medium">{{ $name }}</th>
                        @endforeach
                        <th class="px-2 py-2 text-right font-medium">Total</th>
                        <th class="py-2 pl-2 text-right font-medium">{{ $year - 1 }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($result['sections'] as $type => $section)
                        <tr class="border-b border-gray-200 bg-gray-50 font-semibold dark:border-white/10 dark:bg-white/5">
                            <td class="sticky left-0 bg-gray-50 py-2 pr-4 dark:bg-gray-800">{{ $section['label'] }}</td>
                            @foreach ($section['months'] as $value)
                                <td class="px-2 py-2 text-right">{{ $money($value) }}</td>
                            @endforeach
                            <td class="px-2 py-2 text-right">{{ $money($section['total']) }}</td>
                            <td class="py-2 pl-2 text-right text-gray-500">{{ $money($section['previous']) }}</td>
                        </tr>
                        @forelse ($section['rows'] as $row)
                            <tr @class(['border-b border-gray-100 dark:border-white/5', 'font-medium' => ! $row['level']])>
                                <td @class(['sticky left-0 bg-white py-1.5 pr-4 dark:bg-gray-900', 'pl-6 text-gray-600 dark:text-gray-300' => $row['level']])>{{ $row['label'] }}</td>
                                @foreach ($row['months'] as $value)
                                    <td class="px-2 py-1.5 text-right {{ $value == 0 ? 'text-gray-400' : '' }}">{{ $money($value) }}</td>
                                @endforeach
                                <td class="px-2 py-1.5 text-right">{{ $money($row['total']) }}</td>
                                <td class="py-1.5 pl-2 text-right text-gray-500">{{ $money($row['previous']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="15" class="py-2 text-gray-500">Nenhum lançamento.</td></tr>
                        @endforelse
                    @endforeach
                    <tr class="border-t-2 border-gray-300 font-bold dark:border-white/20">
                        <td class="sticky left-0 bg-white py-2 pr-4 dark:bg-gray-900">Resultado</td>
                        @foreach ($result['result']['months'] as $value)
                            <td @class(['px-2 py-2 text-right', 'text-danger-600' => $value < 0, 'text-success-600' => $value > 0])>{{ $money($value) }}</td>
                        @endforeach
                        <td @class(['px-2 py-2 text-right', 'text-danger-600' => $result['result']['total'] < 0, 'text-success-600' => $result['result']['total'] > 0])>{{ $money($result['result']['total']) }}</td>
                        <td class="py-2 pl-2 text-right text-gray-500">{{ $money($result['result']['previous']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
