<?php

namespace App\Filament\Resources\Bills\Schemas;

use App\Enums\Finance\AccountPlanType;
use App\Enums\Finance\SupplierKind;
use App\Filament\Resources\Suppliers\Schemas\SupplierForm;
use App\Models\AccountPlan;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Campos comuns da conta a pagar e da conta fixa. */
class BillFields
{
    public static function supplier(): Select
    {
        return Select::make('supplier_id')
            ->label('Favorecido')
            ->helperText('Fornecedor, funcionário ou órgão público.')
            ->relationship('supplier', 'name')
            ->getOptionLabelFromRecordUsing(fn (Supplier $record): string => $record->kind === SupplierKind::Supplier
                ? $record->name
                : $record->name.' ('.$record->kind->getLabel().')')
            ->searchable(['name', 'description', 'document'])
            ->preload()
            ->createOptionForm(SupplierForm::fields())
            ->createOptionModalHeading('Novo favorecido');
    }

    public static function category(): Select
    {
        return Select::make('account_plan_id')
            ->label('Categoria')
            ->options(fn ($record): array => AccountPlan::groupedOptions(AccountPlanType::Expense, $record?->account_plan_id))
            ->searchable()
            ->required();
    }

    public static function amount(): TextInput
    {
        return TextInput::make('amount')
            ->label('Valor')
            ->numeric()
            ->prefix('R$')
            ->minValue(0.01)
            ->required();
    }

    public static function account(string $label = 'Pagar pela conta'): Select
    {
        return Select::make('financial_account_id')
            ->label($label)
            ->options(fn ($record): array => FinancialAccount::options($record?->financial_account_id))
            ->placeholder('Escolher na hora da baixa');
    }
}
