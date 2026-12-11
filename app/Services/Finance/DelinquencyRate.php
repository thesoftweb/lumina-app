<?php

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Carbon\Carbon;

/**
 * Inadimplência histórica: do valor das faturas que venceram nos últimos 12 meses (até 30 dias atrás),
 * quanto não foi pago até 30 dias depois do vencimento. Usada para descontar a previsão de recebimento.
 */
class DelinquencyRate
{
    public const GRACE_DAYS = 30;

    /** @var array{rate: float, due: float, unpaid: float, from: Carbon, until: Carbon}|null */
    private ?array $cached = null;

    public function rate(): float
    {
        return $this->summary()['rate'];
    }

    /** @return array{rate: float, due: float, unpaid: float, from: Carbon, until: Carbon} */
    public function summary(): array
    {
        if ($this->cached) {
            return $this->cached;
        }

        $until = today()->subDays(self::GRACE_DAYS);
        $from = $until->copy()->subYear()->addDay();

        $invoices = Invoice::query()
            ->where('status', '!=', InvoiceStatus::Canceled)
            ->whereDate('due_date', '>=', $from)
            ->whereDate('due_date', '<=', $until)
            ->with('payments:id,invoice_id,payment_date,amount')
            ->get(['id', 'due_date', 'amount', 'final_amount']);

        $due = 0.0;
        $unpaid = 0.0;

        foreach ($invoices as $invoice) {
            $value = (float) ($invoice->final_amount ?? $invoice->amount);
            $limit = $invoice->due_date->copy()->addDays(self::GRACE_DAYS);
            $paid = $invoice->payments
                ->filter(fn (InvoicePayment $payment): bool => $payment->payment_date->lte($limit))
                ->sum('amount');

            $due += $value;
            $unpaid += max(0.0, $value - (float) $paid);
        }

        return $this->cached = [
            'rate' => $due > 0 ? round(min(1.0, $unpaid / $due), 4) : 0.0,
            'due' => round($due, 2),
            'unpaid' => round($unpaid, 2),
            'from' => $from,
            'until' => $until,
        ];
    }
}
