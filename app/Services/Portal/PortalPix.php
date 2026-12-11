<?php

namespace App\Services\Portal;

use App\Models\Company;
use App\Models\Invoice;
use App\Services\AsaasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/** QR Code PIX de uma fatura em aberto, para a janela de pagamento do portal. */
class PortalPix
{
    public function __construct(private AsaasService $asaas) {}

    /** Sem cobrança no Asaas, cria a cobrança antes de pedir o QR Code. */
    public function respond(Invoice $invoice): JsonResponse
    {
        if (! PortalInvoice::isUnpaid($invoice)) {
            return response()->json(['success' => false, 'message' => 'Esta fatura não está em aberto.'], 422);
        }

        if (! $invoice->asaas_invoice_id) {
            try {
                $charge = $this->asaas->createCharge($invoice);
            } catch (\Throwable $exception) {
                Log::error('Portal PIX: erro ao criar a cobrança', ['invoice_id' => $invoice->id, 'error' => $exception->getMessage()]);
                $charge = null;
            }

            if (! isset($charge['id'])) {
                return response()->json(['success' => false, 'message' => 'Não foi possível preparar o pagamento. Tente novamente ou fale com a secretaria.'], 400);
            }

            $invoice->update([
                'asaas_invoice_id' => $charge['id'],
                'asaas_sync_status' => 'synced',
                'asaas_synced_at' => now(),
                'invoice_link' => $charge['invoiceUrl'] ?? $invoice->invoice_link,
            ]);
        }

        $pix = $this->asaas->getPixQrCode($invoice);

        if (! $pix) {
            return response()->json(['success' => false, 'message' => 'Não foi possível gerar o PIX agora. Tente novamente em instantes.'], 502);
        }

        $due = PortalInvoice::amountDue($invoice, Company::current());

        return response()->json([
            'success' => true,
            'data' => [
                'title' => PortalInvoice::title($invoice),
                'amount' => PortalInvoice::money($due['value']),
                'estimated' => $due['estimated'],
                'dueDate' => $invoice->due_date?->format('d/m/Y'),
                'encodedImage' => $pix['encodedImage'],
                'payload' => $pix['payload'],
                'expirationDate' => filled($pix['expirationDate'] ?? null) ? date('d/m/Y \à\s H:i', strtotime($pix['expirationDate'])) : null,
                'invoiceLink' => $invoice->invoice_link,
                'statusUrl' => route('portal.invoices.status', $invoice),
            ],
        ]);
    }
}
