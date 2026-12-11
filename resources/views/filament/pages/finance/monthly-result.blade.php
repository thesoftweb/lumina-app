@php
    $money = fn ($value) => number_format((float) $value, 2, ',', '.');
    $currency = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $percent = fn ($value) => $value === null ? '—' : number_format($value * 100, 1, ',', '.').'%';
    $monthNames = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $cost = $indicators['cost_per_student'];
    $delinquency = $indicators['delinquency'];
    $sign = fn ($value) => $value < 0 ? 'rp-neg' : ($value > 0 ? 'rp-pos' : '');
@endphp
<x-filament-panels::page>
    <div class="rp-highlights">
        <div class="rp-highlight">
            <div class="rp-highlight-label">Inadimplência</div>
            <div class="rp-highlight-value">{{ $percent($delinquency['rate']) }}</div>
            <div class="rp-highlight-hint">
                {{ $currency($delinquency['unpaid']) }} de {{ $currency($delinquency['due']) }} não pagos até 30 dias após o vencimento
                ({{ $delinquency['from']->format('d/m/Y') }} a {{ $delinquency['until']->format('d/m/Y') }})
            </div>
        </div>
        <div class="rp-highlight">
            <div class="rp-highlight-label">Custo por aluno ({{ $cost['month'] }})</div>
            <div class="rp-highlight-value">{{ $cost['value'] === null ? '—' : $currency($cost['value']) }}</div>
            <div class="rp-highlight-hint">Despesas do mês ÷ {{ $cost['students'] }} matrícula(s) ativa(s)</div>
        </div>
        <div class="rp-highlight">
            <div class="rp-highlight-label">Folha sobre a receita</div>
            <div class="rp-highlight-value">{{ $percent($indicators['payroll_share']) }}</div>
            <div class="rp-highlight-hint">Grupo Pessoal ÷ receitas, últimos 12 meses fechados</div>
        </div>
        <div class="rp-highlight">
            <div class="rp-highlight-label">Despesas que mais cresceram</div>
            @forelse ($indicators['growing'] as $item)
                <div><span class="rp-strong">{{ $item['label'] }}</span>: +{{ $percent($item['change']) }}</div>
            @empty
                <div class="rp-highlight-hint">Nenhum aumento nos últimos 3 meses</div>
            @endforelse
            <div class="rp-highlight-hint">Média mensal dos últimos 3 meses contra os 3 anteriores</div>
        </div>
    </div>

    <div class="rp-toolbar">
        <span class="rp-toolbar-label">Ano:</span>
        @foreach ($years as $option)
            <x-filament::button size="sm" :color="$year === $option ? 'primary' : 'gray'" wire:click="setYear({{ $option }})">
                {{ $option }}
            </x-filament::button>
        @endforeach
    </div>

    <section class="rp-section">
        <div class="rp-scroll">
            <table class="rp-table" style="white-space: nowrap">
                <thead>
                    <tr>
                        <th class="rp-sticky">Categoria</th>
                        @foreach ($monthNames as $name)
                            <th class="rp-num">{{ $name }}</th>
                        @endforeach
                        <th class="rp-num">Total</th>
                        <th class="rp-num">{{ $year - 1 }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($result['sections'] as $type => $section)
                        <tr class="rp-group-row">
                            <td class="rp-sticky">{{ $section['label'] }}</td>
                            @foreach ($section['months'] as $value)
                                <td class="rp-num">{{ $money($value) }}</td>
                            @endforeach
                            <td class="rp-num">{{ $money($section['total']) }}</td>
                            <td class="rp-num rp-muted">{{ $money($section['previous']) }}</td>
                        </tr>
                        @forelse ($section['rows'] as $row)
                            <tr @class(['rp-strong' => ! $row['level']])>
                                <td @class(['rp-sticky', 'rp-indent' => $row['level']])>{{ $row['label'] }}</td>
                                @foreach ($row['months'] as $value)
                                    <td @class(['rp-num', 'rp-zero' => $value == 0])>{{ $money($value) }}</td>
                                @endforeach
                                <td class="rp-num">{{ $money($row['total']) }}</td>
                                <td class="rp-num rp-muted">{{ $money($row['previous']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="15" class="rp-muted">Nenhum lançamento.</td></tr>
                        @endforelse
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td class="rp-sticky">Resultado</td>
                        @foreach ($result['result']['months'] as $value)
                            <td class="rp-num {{ $sign($value) }}">{{ $money($value) }}</td>
                        @endforeach
                        <td class="rp-num {{ $sign($result['result']['total']) }}">{{ $money($result['result']['total']) }}</td>
                        <td class="rp-num rp-muted">{{ $money($result['result']['previous']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</x-filament-panels::page>
