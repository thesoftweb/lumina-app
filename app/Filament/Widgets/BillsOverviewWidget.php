<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CashFlowPage;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\FinancialAccounts\FinancialAccountResource;
use App\Models\Bill;
use App\Models\FinancialAccount;
use App\Services\Finance\CashFlow;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;

/** Painel e tela de contas a pagar: vencidas, próximos 7 dias, dinheiro disponível hoje e o menor saldo previsto. */
class BillsOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    protected function getStats(): array
    {
        $overdue = Bill::query()->overdue();
        $week = Bill::query()->dueBetween(today(), today()->addDays(7));
        $accounts = FinancialAccount::query()->active()->get();
        $balance = $accounts->sum(fn (FinancialAccount $account): float => $account->balance());
        $overdueCount = (clone $overdue)->count();
        $weekCount = (clone $week)->count();
        $billsUrl = BillResource::getUrl();
        $projection = app(CashFlow::class)->projection(3);
        $lowest = $projection['lowest_expected'];

        return [
            Stat::make('Contas vencidas', self::money((clone $overdue)->sum('amount')))
                ->description($overdueCount === 1 ? '1 conta a pagar vencida' : "{$overdueCount} contas a pagar vencidas")
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color($overdueCount > 0 ? 'danger' : 'gray')
                ->url($billsUrl),
            Stat::make('A pagar em 7 dias', self::money((clone $week)->sum('amount')))
                ->description($weekCount === 1 ? '1 conta, incluindo hoje' : "{$weekCount} contas, incluindo hoje")
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color($weekCount > 0 ? 'warning' : 'gray')
                ->url($billsUrl),
            Stat::make('Saldo disponível hoje', self::money($balance))
                ->description('Somando '.$accounts->pluck('name')->join(', ', ' e '))
                ->descriptionIcon(Heroicon::OutlinedBuildingLibrary)
                ->color($balance < 0 ? 'danger' : 'success')
                ->url(FinancialAccountResource::getUrl()),
            Stat::make('Menor saldo previsto', self::money($lowest['value']))
                ->description($projection['first_negative_expected']
                    ? 'Fica negativo em '.$projection['first_negative_expected']->format('d/m').' (próximos 3 meses)'
                    : 'Em '.$lowest['date']->format('d/m').', nos próximos 3 meses')
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->color($lowest['value'] < 0 ? 'danger' : 'info')
                ->url(CashFlowPage::getUrl()),
        ];
    }

    private static function money(float|int|string|null $value): string
    {
        return Number::currency((float) $value, 'BRL', 'pt_BR');
    }
}
