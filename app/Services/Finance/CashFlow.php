<?php

namespace App\Services\Finance;

use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Bill;
use App\Models\BillRecurrence;
use App\Models\Enrollment;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use App\Models\Invoice;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Fluxo de caixa: o que entrou e saiu (realizado) e a previsão do saldo dia a dia.
 *
 * Previsão, a partir do saldo de hoje de todas as contas ativas:
 * - entradas: faturas em aberto (no vencimento), mensalidades ainda sem fatura das matrículas ativas (estimadas pelo
 *   valor da última mensalidade) e entradas já lançadas com data futura (repasse da maquininha);
 * - saídas: contas a pagar em aberto e as contas fixas além das já lançadas;
 * - duas linhas: "se todos pagarem" e "esperado", que desconta a inadimplência histórica das faturas a vencer e não
 *   conta as já vencidas. Contas a pagar vencidas entram hoje nas duas.
 */
class CashFlow
{
    public function __construct(
        private DelinquencyRate $delinquency,
        private Recurrences $recurrences,
    ) {}

    /**
     * @return array{
     *     opening: float, rate: float, end: Carbon,
     *     points: list<array{date: Carbon, full: float, expected: float}>,
     *     months: array<string, array{label: string, in_full: float, in_expected: float, out: float, end_full: float, end_expected: float}>,
     *     lowest_expected: array{date: Carbon, value: float}, lowest_full: array{date: Carbon, value: float},
     *     first_negative_expected: ?Carbon, first_negative_full: ?Carbon,
     *     overdue_receivable: float, overdue_bills: float, estimated_tuition: float
     * }
     */
    public function projection(int $months = 6): array
    {
        $start = today();
        $end = $start->copy()->addMonthsNoOverflow($months)->endOfMonth()->startOfDay();
        $rate = $this->delinquency->rate();
        $events = [];
        $totals = ['overdue_receivable' => 0.0, 'overdue_bills' => 0.0, 'estimated_tuition' => 0.0];

        $add = function (CarbonInterface $date, float $full, float $expected, float $out) use (&$events, $start): void {
            $key = ($date->lt($start) ? $start : $date)->toDateString();
            $events[$key] ??= ['full' => 0.0, 'expected' => 0.0, 'out' => 0.0];
            $events[$key]['full'] += $full;
            $events[$key]['expected'] += $expected;
            $events[$key]['out'] += $out;
        };

        $accounts = FinancialAccount::query()->active()->get();
        $opening = round($accounts->sum(fn (FinancialAccount $account): float => $account->balance($start)), 2);

        // Já lançado com data futura (ex.: repasse do cartão e a taxa)
        FinancialMovement::query()
            ->whereIn('financial_account_id', $accounts->modelKeys())
            ->whereDate('date', '>', $start)
            ->whereDate('date', '<=', $end)
            ->get(['date', 'direction', 'amount'])
            ->each(fn (FinancialMovement $movement) => $movement->direction === MovementDirection::In
                ? $add($movement->date, (float) $movement->amount, (float) $movement->amount, 0)
                : $add($movement->date, 0, 0, (float) $movement->amount));

        // Faturas em aberto
        Invoice::query()->unpaid()
            ->where('balance', '>', 0)
            ->whereDate('due_date', '<=', $end)
            ->get(['id', 'due_date', 'balance'])
            ->each(function (Invoice $invoice) use ($add, $start, $rate, &$totals): void {
                $balance = (float) $invoice->balance;

                if ($invoice->due_date->lt($start)) {
                    $totals['overdue_receivable'] += $balance;
                    $add($start, $balance, 0, 0);

                    return;
                }

                $add($invoice->due_date, $balance, $balance * (1 - $rate), 0);
            });

        // Mensalidades que ainda não têm fatura
        foreach ($this->estimatedTuitions($start, $end) as [$date, $amount]) {
            $totals['estimated_tuition'] += $amount;
            $add($date, $amount, $amount * (1 - $rate), 0);
        }

        // Contas a pagar em aberto (vencidas entram hoje)
        Bill::query()->open()
            ->whereDate('due_date', '<=', $end)
            ->get(['id', 'due_date', 'amount'])
            ->each(function (Bill $bill) use ($add, $start, &$totals): void {
                if ($bill->due_date->lt($start)) {
                    $totals['overdue_bills'] += (float) $bill->amount;
                }

                $add($bill->due_date, 0, 0, (float) $bill->amount);
            });

        // Contas fixas além do que já foi lançado
        BillRecurrence::query()->where('is_active', true)->get()->each(function (BillRecurrence $recurrence) use ($add, $start, $end): void {
            $from = $recurrence->generated_until ? $recurrence->generated_until->copy()->addDay() : $recurrence->starts_on->copy();

            foreach ($this->recurrences->occurrences($recurrence, $from->max($start), $end) as $date) {
                $add($date, 0, 0, (float) $recurrence->amount);
            }
        });

        return $this->series($opening, $rate, $start, $end, $events) + array_map(fn (float $value): float => round($value, 2), $totals);
    }

    /**
     * Entradas e saídas realizadas por mês (transferências entre contas não contam).
     *
     * @return array<string, array{label: string, in: float, out: float, net: float}>
     */
    public function realizedByMonth(CarbonInterface $from, CarbonInterface $to): array
    {
        $months = [];
        for ($month = Carbon::parse($from)->startOfMonth(); $month->lte($to); $month->addMonthNoOverflow()) {
            $months[$month->format('Y-m')] = ['label' => self::monthLabel($month), 'in' => 0.0, 'out' => 0.0, 'net' => 0.0];
        }

        FinancialMovement::query()
            ->where('kind', '!=', MovementKind::Transfer)
            ->whereDate('date', '>=', Carbon::parse($from)->startOfMonth())
            ->whereDate('date', '<=', $to)
            ->get(['date', 'direction', 'amount'])
            ->each(function (FinancialMovement $movement) use (&$months): void {
                $key = $movement->date->format('Y-m');
                $months[$key][$movement->direction === MovementDirection::In ? 'in' : 'out'] += (float) $movement->amount;
                $months[$key]['net'] += $movement->signedAmount();
            });

        return array_map(fn (array $month): array => [
            'label' => $month['label'], 'in' => round($month['in'], 2), 'out' => round($month['out'], 2), 'net' => round($month['net'], 2),
        ], $months);
    }

    /** @return list<array{0: Carbon, 1: float}> vencimento e valor das mensalidades ainda sem fatura */
    public function estimatedTuitions(CarbonInterface $start, CarbonInterface $end): array
    {
        $enrollments = Enrollment::query()
            ->where('status', 'active')
            ->with('academicYear:id,year,end_at')
            ->get(['id', 'academic_year_id', 'day_of_payment']);

        if ($enrollments->isEmpty()) {
            return [];
        }

        $invoices = Invoice::query()
            ->where('billing_type', InvoiceType::TUITION)
            ->where('status', '!=', InvoiceStatus::Canceled)
            ->whereIn('enrollment_id', $enrollments->modelKeys())
            ->orderBy('billing_period_start')->orderBy('due_date')
            ->get(['enrollment_id', 'billing_period_start', 'due_date', 'amount', 'final_amount'])
            ->groupBy('enrollment_id');

        $estimates = [];

        foreach ($enrollments as $enrollment) {
            $own = $invoices->get($enrollment->id);

            if (! $own || $own->isEmpty()) {
                continue;
            }

            $covered = $own->map(fn (Invoice $invoice): string => ($invoice->billing_period_start ?? $invoice->due_date)->format('Y-m'))->flip();
            $last = $own->last();
            $amount = (float) ($last->final_amount ?? $last->amount);
            $yearEnd = $enrollment->academicYear?->end_at
                ?? Carbon::create($enrollment->academicYear?->year ?? $start->year, 12, 31);

            for ($month = Carbon::parse($start)->startOfMonth(); $month->lte($end) && $month->lte($yearEnd); $month->addMonthNoOverflow()) {
                if ($amount <= 0 || $covered->has($month->format('Y-m'))) {
                    continue;
                }

                $due = $month->copy()->day(min((int) ($enrollment->day_of_payment ?: 10), $month->daysInMonth));

                if ($due->gt($start) && $due->lte($end) && $due->lte($yearEnd)) {
                    $estimates[] = [$due, $amount];
                }
            }
        }

        return $estimates;
    }

    public static function monthLabel(CarbonInterface $month): string
    {
        return ucfirst(Carbon::parse($month)->locale('pt_BR')->translatedFormat('M/Y'));
    }

    /** @param  array<string, array{full: float, expected: float, out: float}>  $events */
    private function series(float $opening, float $rate, Carbon $start, Carbon $end, array $events): array
    {
        $points = [];
        $months = [];
        $full = $opening;
        $expected = $opening;
        $lowestExpected = ['date' => $start->copy(), 'value' => $opening];
        $lowestFull = ['date' => $start->copy(), 'value' => $opening];
        $firstNegativeExpected = $opening < 0 ? $start->copy() : null;
        $firstNegativeFull = $opening < 0 ? $start->copy() : null;

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $event = $events[$day->toDateString()] ?? ['full' => 0.0, 'expected' => 0.0, 'out' => 0.0];
            $full += $event['full'] - $event['out'];
            $expected += $event['expected'] - $event['out'];

            $key = $day->format('Y-m');
            $months[$key] ??= ['label' => self::monthLabel($day), 'in_full' => 0.0, 'in_expected' => 0.0, 'out' => 0.0, 'end_full' => 0.0, 'end_expected' => 0.0];
            $months[$key]['in_full'] += $event['full'];
            $months[$key]['in_expected'] += $event['expected'];
            $months[$key]['out'] += $event['out'];
            $months[$key]['end_full'] = $full;
            $months[$key]['end_expected'] = $expected;

            $points[] = ['date' => $day->copy(), 'full' => round($full, 2), 'expected' => round($expected, 2)];

            if ($expected < $lowestExpected['value']) {
                $lowestExpected = ['date' => $day->copy(), 'value' => $expected];
            }
            if ($full < $lowestFull['value']) {
                $lowestFull = ['date' => $day->copy(), 'value' => $full];
            }
            if ($expected < 0 && ! $firstNegativeExpected) {
                $firstNegativeExpected = $day->copy();
            }
            if ($full < 0 && ! $firstNegativeFull) {
                $firstNegativeFull = $day->copy();
            }
        }

        $lowestExpected['value'] = round($lowestExpected['value'], 2);
        $lowestFull['value'] = round($lowestFull['value'], 2);

        return [
            'opening' => $opening,
            'rate' => $rate,
            'end' => $end,
            'points' => $points,
            'months' => array_map(fn (array $month): array => array_map(fn ($value) => is_float($value) ? round($value, 2) : $value, $month), $months),
            'lowest_expected' => $lowestExpected,
            'lowest_full' => $lowestFull,
            'first_negative_expected' => $firstNegativeExpected,
            'first_negative_full' => $firstNegativeFull,
        ];
    }
}
