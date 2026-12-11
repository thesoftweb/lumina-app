<?php

namespace App\Filament\Resources\AccountPlans\Pages;

use App\Filament\Resources\AccountPlans\AccountPlanResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAccountPlans extends ManageRecords
{
    protected static string $resource = AccountPlanResource::class;

    protected ?string $subheading = 'Categorias das receitas e despesas. Elas organizam o fluxo de caixa e o resultado do mês.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nova categoria'),
        ];
    }
}
