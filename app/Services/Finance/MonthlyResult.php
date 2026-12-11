<?php

namespace App\Services\Finance;

use App\Enums\Finance\AccountPlanType;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Models\AccountPlan;
use App\Models\Enrollment;
use App\Models\FinancialMovement;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Resultado do mês (DRE simples, regime de caixa): receitas menos despesas por categoria, pela data em que o
 * dinheiro entrou ou saiu. Transferências entre contas e ajustes de saldo não são receita nem despesa.
 */
class MonthlyResult
{
    public function __construct(private DelinquencyRate $delinquency) {}

    /**
     * @return array{
     *     year: int,
     *     sections: array<string, array{label: string, rows: list<array{label: string, level: int, months: array<int, float>, total: float, previous: float}>, months: array<int, float>, total: float, previous: float}>,
     *     result: array{months: array<int, float>, total: float, previous: float}
     * }
     */
    public function forYear(int $year): array
    {
        $current = $this->sums(Carbon::create($year, 1, 1), Carbon::create($year, 12, 31));
        $previous = $this->sums(Carbon::create($year - 1, 1, 1), Carbon::create($year - 1, 12, 31));
        $plans = AccountPlan::query()->orderBy('sort')->orderBy('name')->get()->keyBy('id');
        $sections = [];

        foreach ([AccountPlanType::Income, AccountPlanType::Expense] as $type) {
            $rows = [];
            $sectionMonths = array_fill(1, 12, 0.0);
            $sectionPrevious = 0.0;

            $groups = $plans->filter(fn (AccountPlan $plan): bool => $plan->parent_id === null && $plan->type === $type);

            foreach ($groups as $group) {
                $members = $plans->filter(fn (AccountPlan $plan): bool => $plan->parent_id === $group->id)->prepend($group, $group->id);
                $groupMonths = array_fill(1, 12, 0.0);
                $groupPrevious = 0.0;
                $children = [];

                foreach ($members as $plan) {
                    $months = $this->signedMonths($current, $plan->id, $type);
                    $prev = array_sum($this->signedMonths($previous, $plan->id, $type));

                    if (array_sum(array_map('abs', $months)) == 0 && $prev == 0) {
                        continue;
                    }

                    foreach ($months as $month => $value) {
                        $groupMonths[$month] += $value;
                    }
                    $groupPrevious += $prev;

                    if ($plan->id !== $group->id) {
                        $children[] = ['label' => $plan->name, 'level' => 1, 'months' => $months, 'total' => array_sum($months), 'previous' => $prev];
                    } elseif ($plan->children()->exists()) {
                        $children[] = ['label' => $plan->name.' (sem subcategoria)', 'level' => 1, 'months' => $months, 'total' => array_sum($months), 'previous' => $prev];
                    }
                }

                if (array_sum(array_map('abs', $groupMonths)) == 0 && $groupPrevious == 0) {
                    continue;
                }

                $rows[] = ['label' => $group->name, 'level' => 0, 'months' => $groupMonths, 'total' => array_sum($groupMonths), 'previous' => $groupPrevious];
                array_push($rows, ...$children);

                foreach ($groupMonths as $month => $value) {
                    $sectionMonths[$month] += $value;
                }
                $sectionPrevious += $groupPrevious;
            }

            // Sem categoria (ou categoria de outro tipo usada no sentido contrário)
            $uncategorized = $this->signedMonths($current, null, $type);
            $uncategorizedPrevious = array_sum($this->signedMonths($previous, null, $type));
            if (array_sum(array_map('abs', $uncategorized)) > 0 || $uncategorizedPrevious != 0) {
                $rows[] = ['label' => 'Sem categoria', 'level' => 0, 'months' => $uncategorized, 'total' => array_sum($uncategorized), 'previous' => $uncategorizedPrevious];
                foreach ($uncategorized as $month => $value) {
                    $sectionMonths[$month] += $value;
                }
                $sectionPrevious += $uncategorizedPrevious;
            }

            $sections[$type->value] = [
                'label' => $type === AccountPlanType::Income ? 'Receitas' : 'Despesas',
                'rows' => $this->rounded($rows),
                'months' => array_map(fn (float $value): float => round($value, 2), $sectionMonths),
                'total' => round(array_sum($sectionMonths), 2),
                'previous' => round($sectionPrevious, 2),
            ];
        }

        $resultMonths = [];
        foreach (range(1, 12) as $month) {
            $resultMonths[$month] = round($sections['income']['months'][$month] - $sections['expense']['months'][$month], 2);
        }

        return [
            'year' => $year,
            'sections' => $sections,
            'result' => [
                'months' => $resultMonths,
                'total' => round(array_sum($resultMonths), 2),
                'previous' => round($sections['income']['previous'] - $sections['expense']['previous'], 2),
            ],
        ];
    }

    /**
     * @return array{
     *     delinquency: array{rate: float, due: float, unpaid: float, from: Carbon, until: Carbon},
     *     cost_per_student: array{value: ?float, month: string, students: int},
     *     payroll_share: ?float,
     *     growing: list<array{label: string, before: float, after: float, change: float}>
     * }
     */
    public function indicators(): array
    {
        $lastMonth = today()->subMonthNoOverflow();
        $monthStart = $lastMonth->copy()->startOfMonth();
        $monthEnd = $lastMonth->copy()->endOfMonth();
        $students = Enrollment::query()->where('status', 'active')->count();

        $expensesLastMonth = $this->totalOf(MovementDirection::Out, $monthStart, $monthEnd)
            - $this->totalOf(MovementDirection::In, $monthStart, $monthEnd, AccountPlanType::Expense);

        $yearStart = $monthEnd->copy()->subYear()->addDay();
        $income = $this->totalOf(MovementDirection::In, $yearStart, $monthEnd, AccountPlanType::Income);
        $payrollIds = $this->payrollCategoryIds();
        $payroll = $payrollIds->isEmpty() ? 0.0 : (float) $this->movements($yearStart, $monthEnd)
            ->where('direction', MovementDirection::Out)
            ->whereIn('account_plan_id', $payrollIds)
            ->sum('amount');

        return [
            'delinquency' => $this->delinquency->summary(),
            'cost_per_student' => [
                'value' => $students > 0 ? round($expensesLastMonth / $students, 2) : null,
                'month' => CashFlow::monthLabel($lastMonth),
                'students' => $students,
            ],
            'payroll_share' => $income > 0 ? round($payroll / $income, 4) : null,
            'growing' => $this->growingExpenses(),
        ];
    }

    /**
     * Despesas que mais cresceram: média dos últimos 3 meses fechados contra a dos 3 meses anteriores.
     *
     * @return list<array{label: string, before: float, after: float, change: float}>
     */
    public function growingExpenses(int $limit = 3): array
    {
        $end = today()->subMonthNoOverflow()->endOfMonth();
        $middle = $end->copy()->subMonthsNoOverflow(3)->endOfMonth();
        $start = $middle->copy()->subMonthsNoOverflow(3)->endOfMonth()->addDay();

        $sum = fn (Carbon $from, Carbon $to): Collection => $this->movements($from, $to)
            ->where('direction', MovementDirection::Out)
            ->whereNotNull('account_plan_id')
            ->selectRaw('account_plan_id, SUM(amount) AS total')
            ->groupBy('account_plan_id')
            ->pluck('total', 'account_plan_id');

        $before = $sum($start, $middle);
        $after = $sum($middle->copy()->addDay(), $end);
        $plans = AccountPlan::query()->with('parent')->whereIn('id', $after->keys())->get()->keyBy('id');

        return $after
            ->map(fn ($total, $planId): array => [
                'label' => $plans->get($planId)?->fullName() ?? '—',
                'before' => round((float) ($before[$planId] ?? 0) / 3, 2),
                'after' => round((float) $total / 3, 2),
            ])
            ->filter(fn (array $row): bool => $row['before'] > 0 && $row['after'] > $row['before'])
            ->map(fn (array $row): array => $row + ['change' => round($row['after'] / $row['before'] - 1, 4)])
            ->sortByDesc(fn (array $row): float => $row['after'] - $row['before'])
            ->take($limit)
            ->values()
            ->all();
    }

    /** @return Collection<int, object{account_plan_id: ?int, direction: string, month: int, total: float}> */
    private function sums(Carbon $from, Carbon $to): Collection
    {
        return $this->movements($from, $to)
            ->get(['account_plan_id', 'direction', 'date', 'amount'])
            ->groupBy(fn (FinancialMovement $movement): string => ($movement->account_plan_id ?? 'none').'|'.$movement->direction->value.'|'.$movement->date->month)
            ->map(function (Collection $items): object {
                $first = $items->first();

                return (object) [
                    'account_plan_id' => $first->account_plan_id,
                    'direction' => $first->direction->value,
                    'month' => $first->date->month,
                    'total' => (float) $items->sum('amount'),
                ];
            })
            ->values();
    }

    /**
     * Receita: entradas menos saídas na categoria (ex.: estorno). Despesa: saídas menos entradas.
     * Sem categoria: entradas contam como receita e saídas como despesa.
     *
     * @return array<int, float>
     */
    private function signedMonths(Collection $sums, ?int $planId, AccountPlanType $type): array
    {
        $months = array_fill(1, 12, 0.0);
        $positive = $type === AccountPlanType::Income ? 'in' : 'out';

        foreach ($sums as $sum) {
            if ($sum->account_plan_id !== $planId) {
                continue;
            }

            if ($planId === null) {
                $months[$sum->month] += $sum->direction === $positive ? $sum->total : 0;

                continue;
            }

            $months[$sum->month] += $sum->direction === $positive ? $sum->total : -$sum->total;
        }

        return $months;
    }

    private function movements(Carbon $from, Carbon $to)
    {
        return FinancialMovement::query()
            ->whereNotIn('kind', [MovementKind::Transfer, MovementKind::Adjustment])
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);
    }

    private function totalOf(MovementDirection $direction, Carbon $from, Carbon $to, ?AccountPlanType $type = null): float
    {
        return (float) $this->movements($from, $to)
            ->where('direction', $direction)
            ->when($type, fn ($query) => $query->whereIn('account_plan_id', AccountPlan::query()->where('type', $type)->select('id')))
            ->sum('amount');
    }

    /** Categorias do grupo Pessoal (salários, encargos, 13º e férias, benefícios, pró-labore). */
    private function payrollCategoryIds(): Collection
    {
        $group = AccountPlan::query()->where('key', 'group_2')->value('id');

        return $group
            ? AccountPlan::query()->where('id', $group)->orWhere('parent_id', $group)->pluck('id')
            : collect();
    }

    private function rounded(array $rows): array
    {
        return array_map(fn (array $row): array => [
            ...$row,
            'months' => array_map(fn (float $value): float => round($value, 2), $row['months']),
            'total' => round($row['total'], 2),
            'previous' => round($row['previous'], 2),
        ], $rows);
    }
}
