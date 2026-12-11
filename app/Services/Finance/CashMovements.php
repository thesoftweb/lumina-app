<?php

namespace App\Services\Finance;

use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Lançamentos feitos à mão no caixa: receita avulsa, transferência entre contas e ajuste de saldo. */
class CashMovements
{
    /** @param  array{financial_account_id: int, date: string, account_plan_id: int, description: string, amount: float|string, notes?: ?string}  $data */
    public function income(array $data): FinancialMovement
    {
        $amount = $this->positive($data['amount']);

        return FinancialMovement::create([
            'financial_account_id' => $data['financial_account_id'],
            'date' => $data['date'],
            'direction' => MovementDirection::In,
            'amount' => $amount,
            'account_plan_id' => $data['account_plan_id'],
            'description' => Str::limit($data['description'], 250),
            'kind' => MovementKind::Income,
            'notes' => $data['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);
    }

    /** Saída de uma conta e entrada na outra, no mesmo dia (ex.: saque do Asaas para a Cora). */
    public function transfer(int $fromId, int $toId, string $date, float|string $amount, ?string $notes = null): string
    {
        if ($fromId === $toId) {
            throw ValidationException::withMessages(['to_account_id' => 'Escolha contas diferentes.']);
        }

        $amount = $this->positive($amount);
        $from = FinancialAccount::findOrFail($fromId);
        $to = FinancialAccount::findOrFail($toId);
        $group = (string) Str::uuid();

        DB::transaction(function () use ($from, $to, $date, $amount, $notes, $group): void {
            foreach ([[$from, MovementDirection::Out, "Transferência para {$to->name}"], [$to, MovementDirection::In, "Transferência de {$from->name}"]] as [$account, $direction, $description]) {
                FinancialMovement::create([
                    'financial_account_id' => $account->id,
                    'date' => $date,
                    'direction' => $direction,
                    'amount' => $amount,
                    'description' => $description,
                    'kind' => MovementKind::Transfer,
                    'transfer_group' => $group,
                    'notes' => $notes,
                    'created_by' => Auth::id(),
                ]);
            }
        });

        return $group;
    }

    /** Acerta o saldo da conta no dia para o valor do extrato, lançando a diferença com o motivo. */
    public function adjust(FinancialAccount $account, string $date, float|string $correctBalance, string $reason): ?FinancialMovement
    {
        $day = Carbon::parse($date);

        if ($day->lt($account->opening_date)) {
            throw ValidationException::withMessages(['date' => 'A data é anterior ao saldo inicial da conta. Mude o saldo inicial.']);
        }

        $difference = round((float) $correctBalance - $account->balance($day), 2);

        if ($difference == 0.0) {
            return null;
        }

        return FinancialMovement::create([
            'financial_account_id' => $account->id,
            'date' => $day->toDateString(),
            'direction' => $difference > 0 ? MovementDirection::In : MovementDirection::Out,
            'amount' => abs($difference),
            'description' => 'Ajuste de saldo: '.Str::limit($reason, 200),
            'kind' => MovementKind::Adjustment,
            'notes' => $reason,
            'created_by' => Auth::id(),
        ]);
    }

    /** Só os lançamentos feitos à mão saem por aqui; os automáticos mudam pela origem (fatura ou conta a pagar). */
    public function delete(FinancialMovement $movement): void
    {
        if ($movement->kind->isAutomatic()) {
            throw ValidationException::withMessages(['movement' => 'Este lançamento vem de uma fatura ou conta a pagar: corrija pela origem.']);
        }

        DB::transaction(function () use ($movement): void {
            if ($movement->transfer_group) {
                FinancialMovement::query()->where('transfer_group', $movement->transfer_group)->delete();

                return;
            }

            $movement->delete();
        });
    }

    private function positive(float|string $amount): float
    {
        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
        }

        return $amount;
    }
}
