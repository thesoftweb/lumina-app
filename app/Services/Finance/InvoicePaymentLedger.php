<?php

namespace App\Services\Finance;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Enums\InvoiceType;
use App\Enums\PaymentType;
use App\Models\AccountPlan;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use App\Models\InvoicePayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cada baixa de fatura vira entrada de dinheiro na conta certa (e a taxa, quando há, vira saída).
 *
 * - Dinheiro: Caixa.
 * - PIX, boleto ou cartão pagos pelo Asaas: Asaas, com a taxa do Asaas (valor - valor líquido).
 * - Cartão na maquininha: PagBank, com a taxa e o dia do repasse configurados na conta.
 * - PIX direto, transferência, cheque e outros: o primeiro banco (Cora).
 * A secretaria pode escolher outra conta na hora de receber; a escolha fica gravada no pagamento.
 */
class InvoicePaymentLedger
{
    public function sync(InvoicePayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $this->remove($payment);

            $account = $this->accountFor($payment);

            if (! $account || (float) $payment->amount <= 0) {
                return;
            }

            $date = $this->availableOn($payment, $account);
            $fee = $this->feeFor($payment, $account);
            $invoice = $payment->invoice;

            $common = [
                'financial_account_id' => $account->id,
                'date' => $date->toDateString(),
                'source_type' => $payment->getMorphClass(),
                'source_id' => $payment->getKey(),
            ];

            FinancialMovement::create($common + [
                'direction' => MovementDirection::In,
                'amount' => $payment->amount,
                'account_plan_id' => AccountPlan::idForKey($this->categoryKeyFor($invoice?->billing_type)),
                'description' => $this->description($payment),
                'kind' => MovementKind::InvoicePayment,
            ]);

            if ($fee > 0) {
                FinancialMovement::create($common + [
                    'direction' => MovementDirection::Out,
                    'amount' => $fee,
                    'account_plan_id' => AccountPlan::idForKey($account->kind === FinancialAccountKind::CardMachine ? 'card_fees' : 'bank_fees'),
                    'description' => 'Taxa — '.$this->description($payment),
                    'kind' => MovementKind::Fee,
                ]);
            }
        });
    }

    public function remove(InvoicePayment $payment): void
    {
        FinancialMovement::query()
            ->where('source_type', $payment->getMorphClass())
            ->where('source_id', $payment->getKey())
            ->delete();
    }

    /** @return int quantos pagamentos foram lançados (os que já tinham entrada não mudam) */
    public function syncMissing(): int
    {
        $count = 0;

        InvoicePayment::query()
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('financial_movements')
                ->whereColumn('financial_movements.source_id', 'invoice_payments.id')
                ->where('financial_movements.source_type', (new InvoicePayment)->getMorphClass()))
            ->with('invoice.customer')
            ->chunkById(200, function ($payments) use (&$count): void {
                foreach ($payments as $payment) {
                    $this->sync($payment);
                    $count++;
                }
            });

        return $count;
    }

    public function accountFor(InvoicePayment $payment): ?FinancialAccount
    {
        if ($payment->financial_account_id) {
            return FinancialAccount::find($payment->financial_account_id);
        }

        return self::defaultAccountFor($payment->payment_method, self::cameThroughAsaas($payment));
    }

    /**
     * Pago pela cobrança do Asaas (o dinheiro está no Asaas). A baixa feita pela secretaria também guarda o id da
     * cobrança, mas o dinheiro veio por fora; essas baixas têm a conta escolhida na hora ou a nota "Recebido no sistema".
     */
    public static function cameThroughAsaas(InvoicePayment $payment): bool
    {
        return filled($payment->asaas_payment_id)
            && $payment->payment_method !== PaymentType::CASH
            && ! str_starts_with((string) $payment->notes, 'Recebido no sistema');
    }

    /** Conta sugerida para a forma de pagamento (também usada na tela de receber). */
    public static function defaultAccountFor(?PaymentType $method, bool $viaAsaas = false): ?FinancialAccount
    {
        $kind = match (true) {
            $method === PaymentType::CASH => FinancialAccountKind::Cash,
            $viaAsaas => FinancialAccountKind::Gateway,
            in_array($method, [PaymentType::CREDIT_CARD, PaymentType::DEBIT_CARD], true) => FinancialAccountKind::CardMachine,
            in_array($method, [PaymentType::BOLETO, PaymentType::ONLINE_PAYMENT], true) => FinancialAccountKind::Gateway,
            default => FinancialAccountKind::Bank,
        };

        return FinancialAccount::firstOfKind($kind)
            ?? FinancialAccount::firstOfKind(FinancialAccountKind::Bank)
            ?? FinancialAccount::query()->active()->ordered()->first();
    }

    /** Dia em que o dinheiro fica disponível: na maquininha, o repasse cai D+X; no resto, no dia do pagamento. */
    public function availableOn(InvoicePayment $payment, FinancialAccount $account): Carbon
    {
        $date = Carbon::parse($payment->payment_date)->startOfDay();

        if ($account->kind !== FinancialAccountKind::CardMachine) {
            return $date;
        }

        $days = $payment->payment_method === PaymentType::DEBIT_CARD
            ? ($account->settings['debit_days'] ?? 1)
            : ($account->settings['credit_days'] ?? 30);

        return $date->addDays((int) $days);
    }

    public function feeFor(InvoicePayment $payment, FinancialAccount $account): float
    {
        if ((float) $payment->fee_amount > 0) {
            return round((float) $payment->fee_amount, 2);
        }

        if ($account->kind !== FinancialAccountKind::CardMachine) {
            return 0.0;
        }

        $percent = $payment->payment_method === PaymentType::DEBIT_CARD
            ? ($account->settings['debit_fee'] ?? 0)
            : ($account->settings['credit_fee'] ?? 0);

        return round((float) $payment->amount * (float) $percent / 100, 2);
    }

    public function categoryKeyFor(?InvoiceType $type): string
    {
        return match ($type?->value) {
            'tuition' => 'tuition',
            'enrollment' => 'enrollment',
            'material' => 'material',
            'event' => 'event',
            default => 'other_income',
        };
    }

    private function description(InvoicePayment $payment): string
    {
        $invoice = $payment->invoice;
        $type = $invoice?->billing_type?->getLabel();
        $competence = $invoice?->competenceLabel();

        return Str::limit(collect([
            $type ? $type.($competence ? ' '.$competence : '') : 'Recebimento',
            $invoice?->customer?->name,
        ])->filter()->implode(' — '), 250);
    }
}
