<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\EventParticipant;
use App\Models\InvoicePayment;

/**
 * Cobranças antigas de eventos, com referência externa EVENT-{evento}-{cliente}, ainda tratadas pelo
 * webhook. As contribuições novas são faturas comuns ligadas à matrícula (Events\EventContributions).
 */
class EventService
{
    /** Marca o participante como pago e quita a fatura dele. */
    public function markParticipantAsPaid(EventParticipant $participant, array $paymentData = []): EventParticipant
    {
        $participant->update([
            'status' => 'paid',
            'paid_at' => $paymentData['paid_at'] ?? now(),
        ]);

        if ($participant->invoice) {
            $participant->invoice->update([
                'status' => InvoiceStatus::Paid->value,
                'balance' => 0,
            ]);

            InvoicePayment::create([
                'invoice_id' => $participant->invoice->id,
                'payment_date' => $paymentData['paid_at'] ?? now(),
                'amount' => $participant->invoice->amount,
                'payment_method' => $paymentData['payment_method'] ?? 'PIX',
                'reference' => $paymentData['pix_id'] ?? $paymentData['asaas_payment_id'] ?? null,
                'asaas_payment_id' => $paymentData['asaas_payment_id'] ?? null,
                'fee_amount' => $paymentData['fee_amount'] ?? 0,
                'asaas_sync_status' => 'synced',
                'asaas_synced_at' => now(),
            ]);
        }

        return $participant;
    }
}
