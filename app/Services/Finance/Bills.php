<?php

namespace App\Services\Finance;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Models\Bill;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Lançar, parcelar, dar baixa, desfazer baixa e cancelar contas a pagar. */
class Bills
{
    /**
     * Cria a conta. Parcelada: o valor total é dividido (centavos que sobram vão na 1ª parcela)
     * e cada parcela vence um mês depois da anterior.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Bill>
     */
    public function create(array $data, int $installments = 1): Collection
    {
        $installments = max(1, $installments);
        $total = round((float) $data['amount'], 2);

        if ($total <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
        }

        $firstDue = Carbon::parse($data['due_date']);
        $competence = filled($data['competence'] ?? null) ? Carbon::parse($data['competence'])->startOfMonth() : $firstDue->copy()->startOfMonth();
        $cents = (int) round($total * 100);
        $base = intdiv($cents, $installments);
        $group = $installments > 1 ? (string) Str::uuid() : null;

        return DB::transaction(function () use ($data, $installments, $firstDue, $competence, $cents, $base, $group): Collection {
            $bills = collect();

            for ($i = 0; $i < $installments; $i++) {
                $amountCents = $base + ($i === 0 ? $cents - $base * $installments : 0);

                $bills->push(Bill::create([
                    ...collect($data)->only([
                        'supplier_id', 'account_plan_id', 'financial_account_id', 'description', 'document_number',
                        'payment_code', 'notes', 'bill_recurrence_id',
                    ])->all(),
                    // Anexo (boleto, nota) só na 1ª parcela: o mesmo arquivo em várias contas some ao excluir uma delas
                    'attachment_path' => $i === 0 ? ($data['attachment_path'] ?? null) : null,
                    'due_date' => $firstDue->copy()->addMonthsNoOverflow($i)->toDateString(),
                    'competence' => $competence->copy()->addMonthsNoOverflow($i)->toDateString(),
                    'amount' => $amountCents / 100,
                    'installment_number' => $installments > 1 ? $i + 1 : null,
                    'installment_count' => $installments > 1 ? $installments : null,
                    'installment_group' => $group,
                    'status' => BillStatus::Open,
                    'created_by' => Auth::id(),
                ]));
            }

            return $bills;
        });
    }

    /**
     * Baixa: grava quanto foi pago, de qual conta saiu e a saída de dinheiro no caixa.
     *
     * @param  array{paid_on: string, financial_account_id: int, interest?: float|string|null, discount?: float|string|null, receipt_path?: ?string, notes?: ?string}  $data
     */
    public function pay(Bill $bill, array $data): Bill
    {
        if (! $bill->isOpen()) {
            throw ValidationException::withMessages(['paid_on' => 'Só dá para dar baixa numa conta em aberto.']);
        }

        $interest = round((float) ($data['interest'] ?? 0), 2);
        $discount = round((float) ($data['discount'] ?? 0), 2);
        $paid = round((float) $bill->amount + $interest - $discount, 2);

        if ($interest < 0 || $discount < 0) {
            throw ValidationException::withMessages(['interest' => 'Juros e desconto não podem ser negativos.']);
        }

        if ($paid <= 0) {
            throw ValidationException::withMessages(['discount' => 'O desconto não pode ser maior que o valor da conta.']);
        }

        return DB::transaction(function () use ($bill, $data, $interest, $discount, $paid): Bill {
            $bill->update([
                'status' => BillStatus::Paid,
                'paid_on' => $data['paid_on'],
                'financial_account_id' => $data['financial_account_id'],
                'interest' => $interest,
                'discount' => $discount,
                'paid_amount' => $paid,
                'receipt_path' => $data['receipt_path'] ?? $bill->receipt_path,
            ]);

            $bill->movement()->create([
                'financial_account_id' => $data['financial_account_id'],
                'date' => $data['paid_on'],
                'direction' => MovementDirection::Out,
                'amount' => $paid,
                'account_plan_id' => $bill->account_plan_id,
                'description' => $this->movementDescription($bill),
                'kind' => MovementKind::BillPayment,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            return $bill->refresh();
        });
    }

    public function undoPayment(Bill $bill): Bill
    {
        if ($bill->status !== BillStatus::Paid) {
            throw ValidationException::withMessages(['status' => 'Esta conta não está paga.']);
        }

        return DB::transaction(function () use ($bill): Bill {
            $bill->movement?->delete();

            if ($bill->receipt_path) {
                Storage::disk(Bill::DISK)->delete($bill->receipt_path);
            }

            $bill->update([
                'status' => BillStatus::Open, 'paid_on' => null, 'interest' => 0, 'discount' => 0,
                'paid_amount' => null, 'receipt_path' => null,
            ]);

            return $bill->refresh();
        });
    }

    public function cancel(Bill $bill, ?string $reason = null): Bill
    {
        if (! $bill->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Só dá para cancelar uma conta em aberto.']);
        }

        $bill->update([
            'status' => BillStatus::Canceled,
            'notes' => trim(($bill->notes ? $bill->notes."\n" : '').'Cancelada em '.now()->format('d/m/Y').($reason ? ": {$reason}" : '.')),
        ]);

        return $bill;
    }

    public function reopen(Bill $bill): Bill
    {
        if ($bill->status !== BillStatus::Canceled) {
            throw ValidationException::withMessages(['status' => 'Só dá para reabrir uma conta cancelada.']);
        }

        $bill->update(['status' => BillStatus::Open]);

        return $bill;
    }

    private function movementDescription(Bill $bill): string
    {
        $supplier = $bill->supplier?->name;

        return Str::limit(($supplier ? "{$supplier} — " : '').$bill->titleLabel(), 250);
    }
}
