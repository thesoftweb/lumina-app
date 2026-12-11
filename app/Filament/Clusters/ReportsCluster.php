<?php

namespace App\Filament\Clusters;

use App\Enums\NavGroup;
use App\Filament\Concerns\OpensFirstAllowedItem;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Todos os relatórios num item só do menu, numa lista lateral separada por área
 * (o $navigationGroup de cada relatório vira a seção).
 */
class ReportsCluster extends Cluster
{
    use OpensFirstAllowedItem;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Admin;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Relatórios';

    protected static ?string $clusterBreadcrumb = 'Relatórios';

    protected static ?string $slug = 'relatorios';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;
}
