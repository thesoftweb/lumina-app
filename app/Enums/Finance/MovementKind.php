<?php

namespace App\Enums\Finance;

use Filament\Support\Contracts\HasLabel;

/** De onde veio a movimentação: as automáticas só mudam pela origem (fatura, conta a pagar). */
enum MovementKind: string implements HasLabel
{
    case BillPayment = 'bill_payment';
    case InvoicePayment = 'invoice_payment';
    case Fee = 'fee';
    case Income = 'income';
    case Transfer = 'transfer';
    case Adjustment = 'adjustment';

    public function getLabel(): string
    {
        return match ($this) {
            self::BillPayment => 'Conta paga',
            self::InvoicePayment => 'Recebimento de fatura',
            self::Fee => 'Taxa',
            self::Income => 'Receita avulsa',
            self::Transfer => 'Transferência',
            self::Adjustment => 'Ajuste de saldo',
        };
    }

    public function isAutomatic(): bool
    {
        return in_array($this, [self::BillPayment, self::InvoicePayment, self::Fee], true);
    }
}
