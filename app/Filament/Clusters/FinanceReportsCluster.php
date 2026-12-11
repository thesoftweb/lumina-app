<?php

namespace App\Filament\Clusters;

use App\Enums\NavGroup;
use App\Filament\Concerns\OpensFirstAllowedItem;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Relatórios do financeiro: fluxo de caixa e resultado do mês. */
class FinanceReportsCluster extends Cluster
{
    use OpensFirstAllowedItem;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Relatórios';

    protected static ?string $clusterBreadcrumb = 'Relatórios';

    protected static ?string $slug = 'relatorios';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
