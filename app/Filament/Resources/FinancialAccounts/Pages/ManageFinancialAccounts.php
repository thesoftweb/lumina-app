<?php

namespace App\Filament\Resources\FinancialAccounts\Pages;

use App\Filament\Resources\FinancialAccounts\Actions\CashActions;
use App\Filament\Resources\FinancialAccounts\FinancialAccountResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFinancialAccounts extends ManageRecords
{
    protected static string $resource = FinancialAccountResource::class;

    protected ?string $subheading = 'Onde o dinheiro da escola fica. Confira o saldo inicial de cada conta com o extrato.';

    protected function getHeaderActions(): array
    {
        return [
            CashActions::income(),
            CashActions::transfer(),
            ActionGroup::make([
                CreateAction::make()->label('Nova conta'),
                CashActions::importInvoicePayments(),
            ])->label('Mais')->button()->color('gray'),
        ];
    }
}
