@php
    use App\Services\Portal\PortalInvoice;

    $status = PortalInvoice::status($invoice);
    $isPaid = PortalInvoice::isPaid($invoice);
    $due = $isPaid ? null : PortalInvoice::amountDue($invoice, $company);
    $paid = $isPaid ? PortalInvoice::paid($invoice) : null;
    $receipts = $isPaid ? $invoice->payments->where('amount', '>', 0)->sortBy('payment_date') : collect();
@endphp
<article class="rounded-xl border bg-white p-4 shadow-sm sm:p-5 {{ $status['tone'] === 'overdue' ? 'border-red-200' : 'border-gray-200' }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 class="text-lg font-extrabold leading-snug text-gray-900">{{ PortalInvoice::title($invoice) }}</h3>
            @if ($invoice->enrollment?->student)
                <p class="text-sm text-gray-600">{{ $invoice->enrollment->student->name }}</p>
            @endif
        </div>
        @include('portal.partials.status-badge', ['status' => $status])
    </div>

    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <div>
            <dt class="text-gray-500">Vencimento</dt>
            <dd class="font-bold text-gray-900">{{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</dd>
        </div>
        @if ($isPaid)
            <div>
                <dt class="text-gray-500">Valor pago</dt>
                <dd class="font-bold text-gray-900">{{ PortalInvoice::money($paid['value']) }}</dd>
            </div>
            @if ($paid['date'])
                <div>
                    <dt class="text-gray-500">Pago em</dt>
                    <dd class="font-bold text-gray-900">{{ $paid['date']->format('d/m/Y') }}</dd>
                </div>
            @endif
        @else
            <div>
                <dt class="text-gray-500">{{ $due['estimated'] ? 'Valor atualizado*' : 'Valor a pagar' }}</dt>
                <dd class="text-lg font-extrabold text-azul-principal">{{ PortalInvoice::money($due['value']) }}</dd>
            </div>
            @if ((float) $invoice->original_amount > (float) $invoice->amount && ! $invoice->isPastDue())
                <div>
                    <dt class="text-gray-500">Desconto até o vencimento</dt>
                    <dd class="font-bold text-verde-secundaria">{{ PortalInvoice::money((float) $invoice->original_amount - (float) $invoice->amount) }}</dd>
                </div>
            @endif
        @endif
    </dl>

    <div class="mt-4 flex flex-wrap gap-2">
        @if ($isPaid)
            @foreach ($receipts as $payment)
                <a href="{{ route('portal.payments.receipt', $payment) }}" target="_blank" rel="noopener"
                    class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">
                    Recibo{{ $receipts->count() > 1 ? ' de '.$payment->payment_date?->format('d/m') : '' }}<span class="sr-only"> (abre em nova aba)</span>
                </a>
            @endforeach
            @if ($receipts->isEmpty() && $invoice->invoice_link)
                <a href="{{ $invoice->invoice_link }}" target="_blank" rel="noopener"
                    class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">
                    Comprovante<span class="sr-only"> (abre em nova aba)</span>
                </a>
            @endif
        @else
            <button type="button" data-pix-url="{{ route('portal.invoices.pix-qrcode', $invoice) }}" data-status-url="{{ route('portal.invoices.status', $invoice) }}"
                class="js-pix portal-focus inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-verde-principal px-4 text-sm font-bold text-white transition hover:bg-verde-hover sm:flex-none">
                Pagar com PIX
            </button>
            @if ($invoice->invoice_link)
                <a href="{{ $invoice->invoice_link }}" target="_blank" rel="noopener"
                    class="portal-focus inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal sm:flex-none">
                    Boleto ou cartão<span class="sr-only"> (abre em nova aba)</span>
                </a>
            @endif
        @endif
    </div>
</article>
