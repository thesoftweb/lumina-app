<?php

namespace App\Filament\Resources\FinancialAccounts\Pages;

use App\Filament\Resources\FinancialAccounts\Actions\CashActions;
use App\Filament\Resources\FinancialAccounts\FinancialAccountResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFinancialAccount extends ViewRecord
{
    protected static string $resource = FinancialAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CashActions::income($this->getRecord()),
            CashActions::transfer($this->getRecord()),
            CashActions::adjust(),
            EditAction::make()
                ->schema(fn ($schema) => FinancialAccountResource::form($schema)),
        ];
    }
}
