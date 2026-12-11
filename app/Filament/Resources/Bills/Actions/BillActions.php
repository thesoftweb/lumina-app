<?php

namespace App\Filament\Resources\Bills\Actions;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\FinancialAccountKind;
use App\Models\Bill;
use App\Models\FinancialAccount;
use App\Services\Finance\Bills;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/** Baixa, desfazer baixa, cancelar e reabrir conta a pagar. */
class BillActions
{
    public static function pay(): Action
    {
        return Action::make('pay')
            ->label('Dar baixa')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Bill $record): bool => $record->isOpen())
            ->modalHeading(fn (Bill $record): string => 'Dar baixa: '.$record->titleLabel())
            ->modalSubmitActionLabel('Confirmar pagamento')
            ->fillForm(fn (Bill $record): array => [
                'paid_on' => today()->toDateString(),
                'financial_account_id' => $record->financial_account_id ?? self::defaultAccountId(),
                'interest' => 0,
                'discount' => 0,
            ])
            ->schema([
                TextEntry::make('amount_due')->label('Valor da conta')
                    ->state(fn (Bill $record): string => self::money($record->amount)),
                DatePicker::make('paid_on')->label('Pago em')->maxDate(today())->required(),
                Select::make('financial_account_id')->label('Saiu da conta')
                    ->options(fn (Bill $record): array => FinancialAccount::options($record->financial_account_id))
                    ->required(),
                TextInput::make('interest')->label('Juros / multa')->numeric()->prefix('R$')->minValue(0)->live(onBlur: true),
                TextInput::make('discount')->label('Desconto')->numeric()->prefix('R$')->minValue(0)->live(onBlur: true),
                TextEntry::make('total')->label('Valor pago')
                    ->state(fn (Bill $record, Get $get): string => self::money((float) $record->amount + (float) $get('interest') - (float) $get('discount')))
                    ->weight('bold'),
                FileUpload::make('receipt_path')->label('Comprovante (opcional)')
                    ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(10240)
                    ->disk(Bill::DISK)
                    ->directory(Bill::DIRECTORY.'/comprovantes')
                    ->visibility('private'),
                Textarea::make('notes')->label('Observação')->rows(2),
            ])
            ->action(function (Bill $record, array $data, Action $action): void {
                self::attempt($action, fn () => app(Bills::class)->pay($record, $data));

                Notification::make()->success()->title('Baixa registrada')
                    ->body(self::money($record->paid_amount).' saiu de '.$record->account?->name.'.')
                    ->send();
            });
    }

    public static function payMany(): BulkAction
    {
        return BulkAction::make('payMany')
            ->label('Dar baixa nas selecionadas')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->modalDescription('Cada conta em aberto é paga pelo seu valor, na mesma data e pela mesma conta. Contas pagas ou canceladas são ignoradas.')
            ->fillForm(fn (): array => ['paid_on' => today()->toDateString(), 'financial_account_id' => self::defaultAccountId()])
            ->schema([
                DatePicker::make('paid_on')->label('Pago em')->maxDate(today())->required(),
                Select::make('financial_account_id')->label('Saiu da conta')->options(fn (): array => FinancialAccount::options())->required(),
            ])
            ->action(function (Collection $records, array $data): void {
                $paid = $records->filter(fn (Bill $bill): bool => $bill->isOpen())
                    ->each(fn (Bill $bill) => app(Bills::class)->pay($bill, $data));

                Notification::make()->success()
                    ->title($paid->count() === 1 ? '1 conta paga' : $paid->count().' contas pagas')
                    ->body('Total: '.self::money($paid->sum('paid_amount')))
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function undoPayment(): Action
    {
        return Action::make('undoPayment')
            ->label('Desfazer baixa')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (Bill $record): bool => $record->status === BillStatus::Paid)
            ->requiresConfirmation()
            ->modalDescription('A conta volta a ficar em aberto e a saída de dinheiro é apagada do extrato.')
            ->action(function (Bill $record, Action $action): void {
                self::attempt($action, fn () => app(Bills::class)->undoPayment($record));
                Notification::make()->success()->title('Baixa desfeita')->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancelar conta')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Bill $record): bool => $record->isOpen())
            ->requiresConfirmation()
            ->modalDescription('A conta sai da lista de pendências, mas fica no histórico.')
            ->schema([
                Textarea::make('reason')->label('Motivo (opcional)')->rows(2),
            ])
            ->action(function (Bill $record, array $data, Action $action): void {
                self::attempt($action, fn () => app(Bills::class)->cancel($record, $data['reason'] ?? null));
                Notification::make()->success()->title('Conta cancelada')->send();
            });
    }

    public static function reopen(): Action
    {
        return Action::make('reopen')
            ->label('Reabrir')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (Bill $record): bool => $record->status === BillStatus::Canceled)
            ->requiresConfirmation()
            ->action(function (Bill $record, Action $action): void {
                self::attempt($action, fn () => app(Bills::class)->reopen($record));
                Notification::make()->success()->title('Conta reaberta')->send();
            });
    }

    public static function file(string $file): Action
    {
        $field = $file === 'anexo' ? 'attachment_path' : 'receipt_path';

        return Action::make($file === 'anexo' ? 'openAttachment' : 'openReceipt')
            ->label($file === 'anexo' ? 'Boleto / nota' : 'Comprovante')
            ->icon($file === 'anexo' ? Heroicon::OutlinedPaperClip : Heroicon::OutlinedDocumentCheck)
            ->color('gray')
            ->visible(fn (Bill $record): bool => filled($record->{$field}))
            ->url(fn (Bill $record): string => route('bills.file', ['bill' => $record, 'file' => $file]), shouldOpenInNewTab: true);
    }

    /** Conta sugerida na baixa: o primeiro banco ativo (ex.: Cora). */
    public static function defaultAccountId(): ?int
    {
        return FinancialAccount::firstOfKind(FinancialAccountKind::Bank)?->id
            ?? FinancialAccount::query()->active()->ordered()->value('id');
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
