<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Clusters\ReportsCluster;
use App\Services\Finance\CashFlow;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Fluxo de caixa: previsão do saldo nos próximos meses e o realizado dos últimos meses. */
class CashFlowPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 5;

    protected static ?string $cluster = ReportsCluster::class;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?string $navigationLabel = 'Fluxo de caixa';

    protected static ?string $title = 'Fluxo de caixa';

    protected static ?string $slug = 'fluxo-de-caixa';

    protected string $view = 'filament.pages.finance.cash-flow';

    public int $months = 6;

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    public function getSubheading(): ?string
    {
        return 'Previsão do saldo de todas as contas, a partir de hoje.';
    }

    public function setMonths(int $months): void
    {
        $this->months = in_array($months, [3, 6, 12], true) ? $months : 6;
    }

    protected function getViewData(): array
    {
        $flow = app(CashFlow::class);

        return [
            'projection' => $flow->projection($this->months),
            'realized' => $flow->realizedByMonth(today()->subMonthsNoOverflow(5)->startOfMonth(), today()),
        ];
    }
}
