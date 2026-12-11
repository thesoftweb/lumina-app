<?php

namespace App\Services\Finance;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\RecurrenceFrequency;
use App\Models\Bill;
use App\Models\BillRecurrence;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Contas fixas: mantém geradas as contas a pagar até o fim do 3º mês à frente. Quem gera é o comando diário
 * finance:generate-recurring e o salvamento da conta fixa. Mudança na conta fixa vale para as contas em aberto
 * de hoje em diante; as vencidas e as pagas ficam como estão.
 */
class Recurrences
{
    public const HORIZON_MONTHS = 3;

    public static function horizon(): Carbon
    {
        return today()->addMonthsNoOverflow(self::HORIZON_MONTHS)->endOfMonth()->startOfDay();
    }

    /** @return int quantas contas foram criadas */
    public function generate(?BillRecurrence $only = null): int
    {
        $horizon = self::horizon();
        $created = 0;

        $recurrences = $only ? collect([$only]) : BillRecurrence::query()->where('is_active', true)->get();

        foreach ($recurrences as $recurrence) {
            if (! $recurrence->is_active) {
                continue;
            }

            $from = $recurrence->generated_until
                ? $recurrence->generated_until->copy()->addDay()
                : $recurrence->starts_on->copy();

            DB::transaction(function () use ($recurrence, $from, $horizon, &$created): void {
                foreach ($this->occurrences($recurrence, $from, $horizon) as $date) {
                    $exists = $recurrence->bills()->whereDate('due_date', $date)->exists();

                    if (! $exists) {
                        Bill::create(['bill_recurrence_id' => $recurrence->id, 'status' => BillStatus::Open]
                            + $this->billAttributes($recurrence, $date));
                        $created++;
                    }
                }

                $recurrence->forceFill(['generated_until' => $horizon->toDateString()])->saveQuietly();
            });
        }

        return $created;
    }

    /** Leva as mudanças da conta fixa para as contas em aberto de hoje em diante e gera o que faltar. */
    public function sync(BillRecurrence $recurrence): void
    {
        DB::transaction(function () use ($recurrence): void {
            $future = $recurrence->bills()->open()->whereDate('due_date', '>=', today())->get();

            foreach ($future as $bill) {
                $date = $recurrence->is_active ? $this->occurrenceInMonth($recurrence, $bill->due_date) : null;

                if (! $date || $date->lt(today())) {
                    $bill->delete();

                    continue;
                }

                $bill->update($this->billAttributes($recurrence, $date));
            }

            // Gera de novo a partir de hoje: o que já existe no mês é mantido (mesma data de vencimento)
            $recurrence->forceFill([
                'generated_until' => $recurrence->is_active ? today()->subDay()->max($recurrence->starts_on->copy()->subDay())->toDateString() : null,
            ])->saveQuietly();
        });

        if ($recurrence->is_active) {
            $this->generate($recurrence->refresh());
        }
    }

    /**
     * Vencimentos entre as datas (inclusive), respeitando início e fim da conta fixa.
     * Dia 31 em mês de 30 dias vence no último dia do mês.
     *
     * @return Collection<int, Carbon>
     */
    public function occurrences(BillRecurrence $recurrence, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $dates = collect();
        $start = Carbon::parse($from)->max($recurrence->starts_on)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        if ($recurrence->ends_on) {
            $end = $end->min($recurrence->ends_on);
        }

        for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonthNoOverflow()) {
            $date = $this->occurrenceInMonth($recurrence, $month);

            if ($date && $date->betweenIncluded($start, $end)) {
                $dates->push($date);
            }
        }

        return $dates;
    }

    /** Vencimento da conta fixa no mês da data informada (null se ela não vence naquele mês). */
    public function occurrenceInMonth(BillRecurrence $recurrence, CarbonInterface $anyDayOfMonth): ?Carbon
    {
        $month = Carbon::parse($anyDayOfMonth)->startOfMonth();

        if ($recurrence->frequency === RecurrenceFrequency::Yearly && $month->month !== (int) $recurrence->due_month) {
            return null;
        }

        $date = $month->copy()->day(min((int) $recurrence->due_day, $month->daysInMonth));

        if ($date->lt($recurrence->starts_on) || ($recurrence->ends_on && $date->gt($recurrence->ends_on))) {
            return null;
        }

        return $date;
    }

    /** @return array<string, mixed> */
    private function billAttributes(BillRecurrence $recurrence, CarbonInterface $date): array
    {
        return [
            'supplier_id' => $recurrence->supplier_id,
            'account_plan_id' => $recurrence->account_plan_id,
            'financial_account_id' => $recurrence->financial_account_id,
            'description' => $recurrence->description,
            'amount' => $recurrence->amount,
            'due_date' => $date->toDateString(),
            'competence' => Carbon::parse($date)->startOfMonth()->toDateString(),
        ];
    }
}
