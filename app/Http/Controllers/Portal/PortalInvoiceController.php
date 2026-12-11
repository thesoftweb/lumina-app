<?php

namespace App\Http\Controllers\Portal;

use App\Documents\PaymentReceipt;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\AsaasService;
use App\Services\Portal\PortalInvoice;
use App\Services\Portal\PortalPix;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class PortalInvoiceController extends Controller
{
    /** Intervalo mínimo entre consultas ao Asaas para a mesma fatura. */
    private const ASAAS_CHECK_SECONDS = 20;

    public function __construct(private AsaasService $asaas) {}

    /** QR Code PIX da fatura. Sem cobrança no Asaas, cria a cobrança antes. */
    public function pix(Request $request, Invoice $invoice, PortalPix $pix): JsonResponse
    {
        $this->authorizeInvoice($request, $invoice);

        return $pix->respond($invoice);
    }

    /**
     * Situação da fatura, consultada pela tela enquanto o PIX está aberto. O webhook do Asaas costuma dar
     * baixa em segundos; com ?verificar=1 o sistema também pergunta ao Asaas, no máximo a cada 20 segundos.
     */
    public function status(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($request, $invoice);

        if ($request->boolean('verificar') && PortalInvoice::isUnpaid($invoice) && $invoice->asaas_invoice_id
            && Cache::add("portal-asaas-check:{$invoice->id}", true, self::ASAAS_CHECK_SECONDS)) {
            rescue(fn () => $this->asaas->syncPayment($invoice), report: false);
            $invoice->refresh();
        }

        return response()->json([
            'paid' => PortalInvoice::isPaid($invoice),
            'status' => PortalInvoice::status($invoice)['label'],
        ]);
    }

    /** Faturas da família ainda em aberto: a tela recarrega quando alguma deixa a lista. */
    public function pending(Request $request): JsonResponse
    {
        return response()->json([
            'ids' => Invoice::query()->where('customer_id', $this->customer($request)->id)->unpaid()->pluck('id'),
        ]);
    }

    /** Recibo de um pagamento da fatura. O mesmo pagamento devolve sempre o mesmo recibo. */
    public function receipt(Request $request, InvoicePayment $payment)
    {
        $invoice = $payment->invoice;
        abort_unless($invoice && (int) $invoice->customer_id === (int) $this->customer($request)->id && (float) $payment->amount > 0, 404);

        try {
            $receipt = PaymentReceipt::issue($payment, null);
        } catch (ValidationException) {
            return response()->view('portal.unavailable', [
                'title' => 'Recibo indisponível',
                'message' => 'Não foi possível emitir o recibo agora. Fale com a secretaria.',
            ], 422);
        }

        $filename = str('recibo '.$receipt->number)->slug().'.pdf';

        return Pdf::loadView('pdf.issued-document', ['document' => $receipt])->setPaper('a4')->stream($filename);
    }

    /** Fatura de outra família responde como inexistente, para não revelar que existe. */
    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        if ((int) $invoice->customer_id !== (int) $this->customer($request)->id) {
            throw new HttpResponseException(
                response()->json(['success' => false, 'message' => 'Fatura não encontrada.'], 404)
            );
        }
    }

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('portalCustomer');
    }
}
