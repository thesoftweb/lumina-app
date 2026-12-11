<?php

namespace App\Filament\Resources\FinancialAccounts\Actions;

use App\Enums\Finance\AccountPlanType;
use App\Models\AccountPlan;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use App\Services\Finance\CashMovements;
use App\Services\Finance\InvoicePaymentLedger;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Receita avulsa, transferência, ajuste de saldo e importação das baixas de faturas. */
class CashActions
{
    public static function income(?FinancialAccount $account = null): Action
    {
        return Action::make('income')
            ->label('Receita avulsa')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->color('success')
            ->modalDescription('Dinheiro que entrou sem fatura: venda de uniforme, aluguel de espaço, doação.')
            ->fillForm(fn (): array => ['date' => today()->toDateString(), 'financial_account_id' => $account?->id])
            ->schema([
                TextInput::make('description')->label('Descrição')->placeholder('Ex.: Venda de uniformes')->required()->maxLength(250),
                TextInput::make('amount')->label('Valor')->numeric()->prefix('R$')->minValue(0.01)->required(),
                DatePicker::make('date')->label('Data')->maxDate(today())->required(),
                Select::make('financial_account_id')->label('Entrou na conta')->options(fn (): array => FinancialAccount::options())->required(),
                Select::make('account_plan_id')->label('Categoria')
                    ->options(fn (): array => AccountPlan::groupedOptions(AccountPlanType::Income))
                    ->default(fn (): ?int => AccountPlan::idForKey('other_income'))
                    ->required(),
                Textarea::make('notes')->label('Observação')->rows(2),
            ])
            ->action(function (array $data, Action $action): void {
                self::attempt($action, fn () => app(CashMovements::class)->income($data));
                Notification::make()->success()->title('Receita lançada')->send();
            });
    }

    public static function transfer(?FinancialAccount $account = null): Action
    {
        return Action::make('transfer')
            ->label('Transferência')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->modalDescription('Dinheiro que mudou de conta: saque do Asaas para a Cora, depósito do caixa no banco. Não é receita nem despesa.')
            ->fillForm(fn (): array => ['date' => today()->toDateString(), 'from_account_id' => $account?->id])
            ->schema([
                Select::make('from_account_id')->label('Saiu de')->options(fn (): array => FinancialAccount::options())->required(),
                Select::make('to_account_id')->label('Entrou em')->options(fn (): array => FinancialAccount::options())->required()->different('from_account_id'),
                TextInput::make('amount')->label('Valor')->numeric()->prefix('R$')->minValue(0.01)->required(),
                DatePicker::make('date')->label('Data')->maxDate(today())->required(),
                Textarea::make('notes')->label('Observação')->rows(2),
            ])
            ->action(function (array $data, Action $action): void {
                self::attempt($action, fn () => app(CashMovements::class)->transfer(
                    (int) $data['from_account_id'], (int) $data['to_account_id'], $data['date'], $data['amount'], $data['notes'] ?? null,
                ));
                Notification::make()->success()->title('Transferência lançada')->send();
            });
    }

    public static function adjust(): Action
    {
        return Action::make('adjust')
            ->label('Ajustar saldo')
            ->icon(Heroicon::OutlinedScale)
            ->color('warning')
            ->modalHeading(fn (FinancialAccount $record): string => 'Ajustar saldo: '.$record->name)
            ->modalDescription('Use quando o saldo do sistema não bate com o extrato e você não achou a diferença. O ajuste fica no extrato com o motivo.')
            ->fillForm(fn (): array => ['date' => today()->toDateString()])
            ->schema([
                DatePicker::make('date')->label('Saldo do extrato no fim do dia')->maxDate(today())->required()->live(),
                TextEntry::make('current')->label('Saldo no sistema nesse dia')
                    ->state(fn (FinancialAccount $record, Get $get): string => self::money($record->balance(Carbon::parse($get('date') ?: today())))),
                TextInput::make('balance')->label('Saldo do extrato')->numeric()->prefix('R$')->required(),
                Textarea::make('reason')->label('Motivo')->placeholder('Ex.: tarifa bancária não lançada')->required()->rows(2),
            ])
            ->action(function (FinancialAccount $record, array $data, Action $action): void {
                $movement = null;
                self::attempt($action, function () use ($record, $data, &$movement) {
                    $movement = app(CashMovements::class)->adjust($record, $data['date'], $data['balance'], $data['reason']);
                });

                Notification::make()->success()
                    ->title($movement ? 'Saldo ajustado' : 'O saldo já estava certo')
                    ->body($movement ? 'Diferença lançada: '.self::money($movement->signedAmount()) : null)
                    ->send();
            });
    }

    public static function importInvoicePayments(): Action
    {
        return Action::make('importInvoicePayments')
            ->label('Importar recebimentos')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Lança no caixa as baixas de faturas que ainda não entraram em nenhuma conta. Rodar de novo não duplica.')
            ->action(function (): void {
                $count = app(InvoicePaymentLedger::class)->syncMissing();
                Notification::make()->success()
                    ->title($count === 0 ? 'Nada para importar' : ($count === 1 ? '1 recebimento lançado' : "{$count} recebimentos lançados"))
                    ->send();
            });
    }

    public static function deleteMovement(): Action
    {
        return Action::make('deleteMovement')
            ->label('Excluir')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (FinancialMovement $record): bool => ! $record->kind->isAutomatic())
            ->requiresConfirmation()
            ->modalDescription(fn (FinancialMovement $record): string => $record->transfer_group
                ? 'As duas pontas da transferência são excluídas.'
                : 'O lançamento sai do extrato e o saldo é recalculado.')
            ->action(function (FinancialMovement $record, Action $action): void {
                self::attempt($action, fn () => app(CashMovements::class)->delete($record));
                Notification::make()->success()->title('Lançamento excluído')->send();
            });
    }

    private static function attempt(Action $action, callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Não foi possível concluir')
                ->body(collect($exception->errors())->flatten()->first())
                ->send();

            $action->halt();
        }
    }

    private static function money(float|int|string|null $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }
}
