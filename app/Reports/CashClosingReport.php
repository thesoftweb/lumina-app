<?php

namespace App\Reports;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\FinancialAccountKind;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Enums\PaymentType;
use App\Models\Bill;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use App\Models\InvoicePayment;
use App\Services\Finance\InvoicePaymentLedger;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Fechamento do caixa de um dia: o que foi recebido (por forma de pagamento), o que foi pago e quanto
 * dinheiro deve estar no caixa físico. Pagamento com cartão aparece no dia em que foi feito, mesmo que o
 * repasse da maquininha só caia na conta depois.
 */
class CashClosingReport extends Report
{
    public function __construct(private InvoicePaymentLedger $ledger) {}

    public static function key(): string
    {
        return 'fechamento-de-caixa';
    }

    public function defaults(): array
    {
        return ['date' => today()->toDateString()];
    }

    public function filename(array $filters): string
    {
        return 'fechamento-de-caixa-'.$this->date($filters)->toDateString();
    }

    public function build(array $filters): ReportDocument
    {
        $date = $this->date($filters);

        $payments = InvoicePayment::query()
            ->whereDate('payment_date', $date)
            ->with(['invoice.customer', 'invoice.enrollment.student', 'account'])
            ->orderBy('id')
            ->get();
        $incomes = FinancialMovement::query()
            ->whereDate('date', $date)
            ->where('kind', MovementKind::Income->value)
            ->where('direction', MovementDirection::In->value)
            ->with('account')
            ->orderBy('id')
            ->get();

        $received = $payments->map(fn (InvoicePayment $payment): array => [
            'customer' => $payment->invoice?->customer?->name,
            'student' => $payment->invoice?->enrollment?->student?->name,
            'reference' => $payment->invoice?->reference ?: ($payment->invoice ? 'Fatura '.$payment->invoice->number : null),
            'method' => $payment->payment_method?->getLabel() ?? 'Não informada',
            'account' => ($payment->account ?? $this->ledger->accountFor($payment))?->name,
            'amount' => (float) $payment->amount,
        ])->concat($incomes->map(fn (FinancialMovement $movement): array => [
            'customer' => null,
            'student' => null,
            'reference' => $movement->description,
            'method' => 'Receita avulsa',
            'account' => $movement->account?->name,
            'amount' => (float) $movement->amount,
        ]))->values();

        $byMethod = $received->groupBy('method')
            ->map(fn (Collection $rows, string $method): array => ['method' => $method, 'count' => $rows->count(), 'amount' => round($rows->sum('amount'), 2)])
            ->sortByDesc('amount')
            ->values();

        $cash = FinancialAccount::query()->active()->ordered()->where('kind', FinancialAccountKind::Cash->value)->get()
            ->map(fn (FinancialAccount $account): array => $this->cashRow($account, $date));

        $bills = Bill::query()
            ->where('status', BillStatus::Paid->value)
            ->whereDate('paid_on', $date)
            ->with(['supplier', 'account'])
            ->orderBy('id')
            ->get()
            ->map(fn (Bill $bill): array => [
                'supplier' => $bill->supplier?->name,
                'description' => $bill->titleLabel(),
                'account' => $bill->account?->name,
                'amount' => (float) $bill->paid_amount,
            ]);

        $total = round($received->sum('amount'), 2);
        $inCash = round($payments->filter(fn (InvoicePayment $payment): bool => $payment->payment_method === PaymentType::CASH)->sum('amount'), 2);

        return new ReportDocument(
            title: 'Fechamento do caixa',
            subtitle: $date->translatedFormat('l, d/m/Y'),
            highlights: [
                ['label' => 'Recebido no dia', 'value' => Support::money($total), 'hint' => $received->count().' recebimento(s)'],
                ['label' => 'Recebido em dinheiro', 'value' => Support::money($inCash)],
                ['label' => 'Deve haver no caixa físico', 'value' => Support::money(round($cash->sum('end'), 2)), 'hint' => 'Saldo ao fim do dia'],
                ['label' => 'Pago no dia', 'value' => Support::money(round($bills->sum('amount'), 2)), 'hint' => $bills->count().' conta(s)'],
            ],
            tables: [
                new ReportTable(
                    title: 'Por forma de pagamento',
                    columns: ['method' => 'Forma', 'count' => 'Quantidade', 'amount' => 'Total'],
                    rows: $byMethod->all(),
                    formats: ['count' => ReportTable::NUMBER, 'amount' => ReportTable::MONEY],
                    totals: ['method' => 'Total', 'count' => $received->count(), 'amount' => $total],
                    empty: 'Nenhum recebimento neste dia.',
                ),
                new ReportTable(
                    title: 'Caixa físico (dinheiro)',
                    columns: ['account' => 'Conta', 'start' => 'Início do dia', 'in' => 'Entradas', 'out' => 'Saídas', 'end' => 'Fim do dia'],
                    rows: $cash->all(),
                    formats: ['start' => ReportTable::MONEY, 'in' => ReportTable::MONEY, 'out' => ReportTable::MONEY, 'end' => ReportTable::MONEY],
                    description: 'Conte o dinheiro e compare com "Fim do dia". Entradas e saídas incluem transferências e ajustes.',
                    empty: 'Nenhuma conta do tipo caixa físico cadastrada.',
                ),
                new ReportTable(
                    title: 'Recebimentos',
                    columns: ['customer' => 'Responsável', 'student' => 'Aluno', 'reference' => 'Referência', 'method' => 'Forma', 'account' => 'Conta', 'amount' => 'Valor'],
                    rows: $received->all(),
                    formats: ['amount' => ReportTable::MONEY],
                    totals: ['customer' => 'Total', 'amount' => $total],
                    empty: 'Nenhum recebimento neste dia.',
                ),
                new ReportTable(
                    title: 'Contas pagas',
                    columns: ['supplier' => 'Fornecedor', 'description' => 'Conta', 'account' => 'Saiu de', 'amount' => 'Valor'],
                    rows: $bills->all(),
                    formats: ['amount' => ReportTable::MONEY],
                    totals: ['supplier' => 'Total', 'amount' => round($bills->sum('amount'), 2)],
                    empty: 'Nenhuma conta paga neste dia.',
                ),
            ],
            note: 'Cartão aparece no dia do pagamento; no saldo da conta da maquininha ele só entra no dia do repasse.',
        );
    }

    /** @return array{account: string, start: float, in: float, out: float, end: float} */
    private function cashRow(FinancialAccount $account, Carbon $date): array
    {
        $movements = $account->movements()->whereDate('date', $date)->get();
        $start = $date->lt($account->opening_date) ? 0.0
            : ($date->isSameDay($account->opening_date) ? (float) $account->opening_balance : $account->balance($date->copy()->subDay()));

        return [
            'account' => $account->name,
            'start' => round($start, 2),
            'in' => round((float) $movements->where('direction', MovementDirection::In)->sum('amount'), 2),
            'out' => round((float) $movements->where('direction', MovementDirection::Out)->sum('amount'), 2),
            'end' => $account->balance($date),
        ];
    }

    /** @param  array<string, mixed>  $filters */
    private function date(array $filters): Carbon
    {
        try {
            return Carbon::parse($filters['date'] ?? today())->startOfDay();
        } catch (\Throwable) {
            return today();
        }
    }
}
