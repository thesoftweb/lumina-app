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
 * Tudo o que se configura de vez em quando, num item só do menu.
 * Dentro, as telas aparecem numa lista lateral agrupada pelo $navigationGroup de cada uma.
 */
class SettingsCluster extends Cluster
{
    use OpensFirstAllowedItem;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Admin;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Configurações';

    protected static ?string $clusterBreadcrumb = 'Configurações';

    protected static ?string $slug = 'configuracoes';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Start;
}
