<?php

namespace App\Filament\Widgets;

use App\Services\Finance\CashFlow;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

/** Gráfico do saldo previsto dia a dia: "se todos pagarem" e "esperado". Usado na tela Fluxo de caixa. */
class CashProjectionChart extends ChartWidget
{
    protected ?string $heading = 'Saldo previsto';

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    public int $months = 6;

    public static function canView(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $points = app(CashFlow::class)->projection($this->months)['points'];

        return [
            'datasets' => [
                [
                    'label' => 'Esperado (desconta a inadimplência)',
                    'data' => array_column($points, 'expected'),
                    'borderColor' => '#2563eb',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.08)',
                    'fill' => true,
                    'pointRadius' => 0,
                    'tension' => 0.2,
                ],
                [
                    'label' => 'Se todos pagarem',
                    'data' => array_column($points, 'full'),
                    'borderColor' => '#16a34a',
                    'borderDash' => [6, 4],
                    'pointRadius' => 0,
                    'tension' => 0.2,
                ],
            ],
            'labels' => array_map(fn (array $point): string => $point['date']->format('d/m'), $points),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['intersect' => false, 'mode' => 'index'],
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => ['x' => ['ticks' => ['maxTicksLimit' => 12]]],
        ];
    }
}
