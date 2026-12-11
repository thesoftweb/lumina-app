<?php

namespace App\Filament\Clusters;

use App\Enums\NavGroup;
use App\Filament\Concerns\OpensFirstAllowedItem;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Matrículas e rematrículas num item só do menu, com abas no topo. */
class EnrollmentsCluster extends Cluster
{
    use OpensFirstAllowedItem;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Academic;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Matrículas';

    protected static ?string $clusterBreadcrumb = 'Matrículas';

    protected static ?string $slug = 'matriculas';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;
}
