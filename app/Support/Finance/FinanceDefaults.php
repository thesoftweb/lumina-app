<?php

namespace App\Support\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Plano de contas padrão de escola e as contas financeiras da escola (Caixa, Asaas, Cora, PagBank).
 * Roda na migração e pode rodar de novo: só cria o que falta (pela chave da categoria e pelo nome da conta).
 */
class FinanceDefaults
{
    /**
     * Categorias com chave são usadas pelo sistema (ex.: a baixa de uma mensalidade cai em "tuition").
     *
     * @var array<string, array{type: string, code: string, children: array<string, string>}>
     */
    public const CHART = [
        'Receitas' => ['type' => 'income', 'code' => '1', 'children' => [
            'tuition' => 'Mensalidades',
            'enrollment' => 'Matrículas e rematrículas',
            'material' => 'Material escolar',
            'event' => 'Eventos e contribuições',
            'uniform' => 'Uniformes',
            'other_income' => 'Outras receitas',
        ]],
        'Pessoal' => ['type' => 'expense', 'code' => '2', 'children' => [
            'salaries' => 'Salários',
            'payroll_taxes' => 'Encargos (INSS, FGTS)',
            'thirteenth_vacation' => '13º e férias',
            'benefits' => 'Benefícios (vale-transporte, alimentação)',
            'owner_draw' => 'Pró-labore',
        ]],
        'Estrutura' => ['type' => 'expense', 'code' => '3', 'children' => [
            'rent' => 'Aluguel',
            'electricity' => 'Energia',
            'water' => 'Água',
            'internet' => 'Internet e telefone',
            'maintenance' => 'Manutenção',
            'cleaning' => 'Limpeza e higiene',
        ]],
        'Pedagógico' => ['type' => 'expense', 'code' => '4', 'children' => [
            'teaching_material' => 'Material pedagógico',
            'school_events' => 'Eventos escolares',
            'food' => 'Alimentação',
        ]],
        'Administrativo' => ['type' => 'expense', 'code' => '5', 'children' => [
            'accounting' => 'Contabilidade',
            'software' => 'Sistemas e assinaturas',
            'office' => 'Material de escritório',
            'marketing' => 'Marketing',
        ]],
        'Impostos e taxas' => ['type' => 'expense', 'code' => '6', 'children' => [
            'taxes' => 'Impostos (DAS / Simples)',
            'bank_fees' => 'Taxas bancárias e do Asaas',
            'card_fees' => 'Taxas de cartão',
        ]],
        'Outras despesas' => ['type' => 'expense', 'code' => '7', 'children' => [
            'other_expense' => 'Outras despesas',
        ]],
    ];

    /** @var list<array{name: string, kind: string, settings: ?array<string, mixed>}> */
    public const ACCOUNTS = [
        ['name' => 'Caixa (dinheiro)', 'kind' => 'cash', 'settings' => null],
        ['name' => 'Asaas', 'kind' => 'gateway', 'settings' => null],
        ['name' => 'Cora', 'kind' => 'bank', 'settings' => null],
        ['name' => 'PagBank (cartão)', 'kind' => 'card_machine', 'settings' => [
            'debit_fee' => 0, 'debit_days' => 1, 'credit_fee' => 0, 'credit_days' => 30,
        ]],
    ];

    public static function install(): void
    {
        $now = now();
        $parentSort = 0;

        foreach (self::CHART as $parentName => $group) {
            $parentKey = 'group_'.$group['code'];
            $parentId = DB::table('account_plans')->where('key', $parentKey)->value('id')
                ?? DB::table('account_plans')->insertGetId([
                    'name' => $parentName, 'code' => $group['code'], 'key' => $parentKey, 'type' => $group['type'],
                    'is_active' => true, 'sort' => ++$parentSort, 'created_at' => $now, 'updated_at' => $now,
                ]);

            $childSort = 0;
            foreach ($group['children'] as $key => $name) {
                $childSort++;
                if (DB::table('account_plans')->where('key', $key)->exists()) {
                    continue;
                }

                DB::table('account_plans')->insert([
                    'parent_id' => $parentId, 'name' => $name, 'code' => $group['code'].'.'.str_pad((string) $childSort, 2, '0', STR_PAD_LEFT),
                    'key' => $key, 'type' => $group['type'], 'is_active' => true, 'sort' => $childSort,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (self::ACCOUNTS as $sort => $account) {
            if (DB::table('financial_accounts')->where('kind', $account['kind'])->exists()) {
                continue;
            }

            DB::table('financial_accounts')->insert([
                'name' => $account['name'], 'kind' => $account['kind'], 'opening_balance' => 0,
                'opening_date' => $now->toDateString(), 'is_active' => true,
                'settings' => $account['settings'] ? json_encode($account['settings']) : null,
                'sort' => $sort + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
