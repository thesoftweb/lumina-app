<?php

namespace App\Filament\Resources\Bills\Schemas;

use App\Models\Bill;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BillInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn ($value): string => 'R$ '.number_format((float) $value, 2, ',', '.');

        return $schema->columns(3)->components([
            TextEntry::make('description')->label('Conta')
                ->state(fn (Bill $record): string => $record->titleLabel())
                ->weight('semibold')->columnSpan(2),
            TextEntry::make('situation')->label('Situação')->badge()
                ->state(fn (Bill $record) => $record->situation()),
            TextEntry::make('supplier.name')->label('Favorecido')->placeholder('—'),
            TextEntry::make('category')->label('Categoria')
                ->state(fn (Bill $record): string => $record->category?->fullName() ?? '—'),
            TextEntry::make('document_number')->label('Nº do documento')->placeholder('—'),
            TextEntry::make('due_date')->label('Vencimento')->date('d/m/Y'),
            TextEntry::make('amount')->label('Valor')->state(fn (Bill $record): string => $money($record->amount)),
            TextEntry::make('recurrence.description')->label('Conta fixa')->placeholder('—'),
            TextEntry::make('payment_code')->label('Código de barras / PIX')->placeholder('—')->copyable()->columnSpanFull(),
            Section::make('Pagamento')
                ->visible(fn (Bill $record): bool => $record->paid_on !== null)
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('paid_on')->label('Pago em')->date('d/m/Y'),
                    TextEntry::make('account.name')->label('Saiu da conta'),
                    TextEntry::make('paid_amount')->label('Valor pago')
                        ->state(fn (Bill $record): string => $money($record->paid_amount))
                        ->helperText(fn (Bill $record): ?string => (float) $record->interest > 0 || (float) $record->discount > 0
                            ? 'Juros '.$money($record->interest).' · desconto '.$money($record->discount)
                            : null),
                ]),
            TextEntry::make('notes')->label('Observações')->placeholder('—')->columnSpanFull(),
            TextEntry::make('creator.name')->label('Lançada por')->placeholder('Sistema (conta fixa)')
                ->helperText(fn (Bill $record): string => 'em '.$record->created_at?->format('d/m/Y H:i')),
        ]);
    }
}
