<?php

namespace App\Filament\Clusters;

use App\Enums\NavGroup;
use App\Filament\Concerns\OpensFirstAllowedItem;
use App\Filament\Resources\Bills\BillResource;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Contas a pagar e contas fixas. O contador de vencidas continua no menu. */
class PayablesCluster extends Cluster
{
    use OpensFirstAllowedItem;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Contas a pagar';

    protected static ?string $clusterBreadcrumb = 'Contas a pagar';

    protected static ?string $slug = 'pagamentos';

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function getNavigationBadge(): ?string
    {
        return BillResource::getNavigationBadge();
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return BillResource::getNavigationBadgeColor();
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return BillResource::getNavigationBadgeTooltip();
    }
}
