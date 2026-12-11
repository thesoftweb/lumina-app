<?php

namespace App\Services\Portal;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Company;
use App\Models\Invoice;
use App\Services\Collections\LateFeeCalculator;

/** Como a família vê uma fatura: título, situação e quanto pagar hoje. */
class PortalInvoice
{
    public static function title(Invoice $invoice): string
    {
        $type = $invoice->billing_type instanceof InvoiceType ? $invoice->billing_type : InvoiceType::TUITION;
        if ($type === InvoiceType::EVENT) {
            return 'Contribuição: '.($invoice->reference ?: 'evento');
        }

        $label = $type === InvoiceType::OTHER ? ($invoice->reference ?: $type->getLabel()) : $type->getLabel();

        return $type === InvoiceType::TUITION && ($competence = $invoice->competenceLabel())
            ? "{$label} de {$competence}"
            : $label;
    }

    public static function isPaid(Invoice $invoice): bool
    {
        return $invoice->status === InvoiceStatus::Paid;
    }

    public static function isUnpaid(Invoice $invoice): bool
    {
        return (float) $invoice->balance > 0
            && in_array($invoice->status, [InvoiceStatus::Open, InvoiceStatus::Partial, InvoiceStatus::Overdue], true);
    }

    /** @return array{label: string, tone: string} tone: paid, overdue, partial ou open */
    public static function status(Invoice $invoice): array
    {
        return match (true) {
            self::isPaid($invoice) => ['label' => 'Paga', 'tone' => 'paid'],
            $invoice->isPastDue() => ['label' => 'Vencida', 'tone' => 'overdue'],
            $invoice->status === InvoiceStatus::Partial => ['label' => 'Pago em parte', 'tone' => 'partial'],
            default => ['label' => 'Em aberto', 'tone' => 'open'],
        };
    }

    /**
     * Valor para pagar hoje. Até o vencimento vale o desconto; depois, o valor cheio com multa e juros, que
     * é uma estimativa: o valor exato aparece no app do banco.
     *
     * @return array{value: float, estimated: bool}
     */
    public static function amountDue(Invoice $invoice, ?Company $company = null): array
    {
        if ($invoice->isPastDue()) {
            $late = LateFeeCalculator::forCompany($company ?? Company::current())->invoice($invoice);

            return ['value' => $late->total, 'estimated' => $late->total > (float) $invoice->balance];
        }

        return ['value' => (float) $invoice->balance, 'estimated' => false];
    }

    /** O que foi pago (pagamentos registrados ou, sem eles, o valor da fatura) e quando. */
    public static function paid(Invoice $invoice): array
    {
        $payments = $invoice->payments->where('amount', '>', 0);

        return [
            'value' => $payments->isNotEmpty() ? (float) $payments->sum('amount') : (float) $invoice->amount,
            'date' => $payments->max('payment_date'),
        ];
    }

    public static function money(float|string|null $value): string
    {
        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }
}
