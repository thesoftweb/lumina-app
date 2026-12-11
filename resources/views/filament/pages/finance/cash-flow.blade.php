@php
    $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $p = $projection;
@endphp
<x-filament-panels::page>
    <div class="rp-toolbar">
        <span class="rp-toolbar-label">Período:</span>
        @foreach ([3 => '3 meses', 6 => '6 meses', 12 => '12 meses'] as $value => $label)
            <x-filament::button size="sm" :color="$months === $value ? 'primary' : 'gray'" wire:click="setMonths({{ $value }})">
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>

    @if ($p['first_negative_expected'])
        <div class="rp-callout">
            <strong>Atenção:</strong> pela previsão esperada, o saldo fica negativo em
            <strong>{{ $p['first_negative_expected']->format('d/m/Y') }}</strong>
            e chega a <strong>{{ $money($p['lowest_expected']['value']) }}</strong> em {{ $p['lowest_expected']['date']->format('d/m/Y') }}.
            @if (! $p['first_negative_full'])
                Se todos pagarem em dia, o saldo não fica negativo.
            @endif
        </div>
    @endif

    <div class="rp-highlights">
        <div class="rp-highlight">
            <div class="rp-highlight-label">Saldo hoje</div>
            <div class="rp-highlight-value">{{ $money($p['opening']) }}</div>
            <div class="rp-highlight-hint">Todas as contas ativas</div>
        </div>
        <div @class(['rp-highlight', 'rp-highlight--alert' => $p['lowest_expected']['value'] < 0])>
            <div class="rp-highlight-label">Menor saldo esperado</div>
            <div class="rp-highlight-value">{{ $money($p['lowest_expected']['value']) }}</div>
            <div class="rp-highlight-hint">em {{ $p['lowest_expected']['date']->format('d/m/Y') }}</div>
        </div>
        <div class="rp-highlight">
            <div class="rp-highlight-label">Inadimplência histórica</div>
            <div class="rp-highlight-value">{{ number_format($p['rate'] * 100, 1, ',', '.') }}%</div>
            <div class="rp-highlight-hint">Descontada das faturas a vencer na linha "esperado"</div>
        </div>
        <div class="rp-highlight">
            <div class="rp-highlight-label">Vencidas a receber</div>
            <div class="rp-highlight-value">{{ $money($p['overdue_receivable']) }}</div>
            <div class="rp-highlight-hint">Só na linha "se todos pagarem"</div>
        </div>
    </div>

    @livewire(\App\Filament\Widgets\CashProjectionChart::class, ['months' => $months], key('cash-projection-'.$months))

    <section class="rp-section">
        <h2 class="rp-title">Previsão por mês</h2>
        <p class="rp-description">
            Entradas: faturas em aberto{{ $p['estimated_tuition'] > 0 ? ', mensalidades ainda sem fatura (estimadas em '.$money($p['estimated_tuition']).')' : '' }} e repasses do cartão.
            Saídas: contas a pagar em aberto (as vencidas contam hoje) e contas fixas.
        </p>
        <div class="rp-scroll">
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>Mês</th>
                        <th class="rp-num">Entradas (se todos pagarem)</th>
                        <th class="rp-num">Entradas (esperado)</th>
                        <th class="rp-num">Saídas</th>
                        <th class="rp-num">Saldo final (se todos pagarem)</th>
                        <th class="rp-num">Saldo final (esperado)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($p['months'] as $month)
                        <tr>
                            <td class="rp-strong">{{ $month['label'] }}</td>
                            <td class="rp-num">{{ $money($month['in_full']) }}</td>
                            <td class="rp-num">{{ $money($month['in_expected']) }}</td>
                            <td class="rp-num rp-neg">{{ $money($month['out']) }}</td>
                            <td @class(['rp-num', 'rp-neg rp-strong' => $month['end_full'] < 0])>{{ $money($month['end_full']) }}</td>
                            <td @class(['rp-num rp-strong', 'rp-neg' => $month['end_expected'] < 0])>{{ $money($month['end_expected']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="rp-section">
        <h2 class="rp-title">Realizado nos últimos 6 meses</h2>
        <p class="rp-description">Dinheiro que de fato entrou e saiu das contas. Transferências entre contas não contam.</p>
        <div class="rp-scroll">
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>Mês</th>
                        <th class="rp-num">Entradas</th>
                        <th class="rp-num">Saídas</th>
                        <th class="rp-num">Resultado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($realized as $month)
                        <tr>
                            <td class="rp-strong">{{ $month['label'] }}</td>
                            <td class="rp-num rp-pos">{{ $money($month['in']) }}</td>
                            <td class="rp-num rp-neg">{{ $money($month['out']) }}</td>
                            <td @class(['rp-num rp-strong', 'rp-neg' => $month['net'] < 0])>{{ $money($month['net']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-filament-panels::page>
