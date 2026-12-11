<?php

namespace App\Models;

use App\Documents\PaymentReceipt;
use App\Enums\PaymentType as EnumsPaymentType;
use App\Services\Finance\InvoicePaymentLedger;
use Illuminate\Database\Eloquent\Model;

class InvoicePayment extends Model
{
    protected $table = 'invoice_payments';

    protected $guarded = [];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'fee_amount' => 'decimal:2',
        'payment_method' => EnumsPaymentType::class,
    ];

    protected static function booted(): void
    {
        static::deleting(function (InvoicePayment $payment): void {
            PaymentReceipt::cancelFor($payment, 'Pagamento estornado em '.now()->format('d/m/Y').'.');
        });

        // Toda baixa entra no caixa (conta certa e taxa); mudou o pagamento, a entrada acompanha
        static::created(fn (InvoicePayment $payment) => app(InvoicePaymentLedger::class)->sync($payment));
        static::updated(function (InvoicePayment $payment): void {
            if ($payment->wasChanged(['amount', 'fee_amount', 'payment_date', 'payment_method', 'financial_account_id', 'asaas_payment_id', 'invoice_id'])) {
                app(InvoicePaymentLedger::class)->sync($payment);
            }
        });
        static::deleted(fn (InvoicePayment $payment) => app(InvoicePaymentLedger::class)->remove($payment));
    }

    public function account()
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
