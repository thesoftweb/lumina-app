<?php

namespace App\Reports;

/**
 * Uma tabela do relatório. As linhas guardam o valor cru (número, data em texto etc.); a formatação de
 * cada coluna fica em $formats, para a tela e a impressão mostrarem "R$ 1.234,50" e o Excel receber número.
 */
final class ReportTable
{
    public const MONEY = 'money';

    public const PERCENT = 'percent';

    public const NUMBER = 'number';

    /**
     * @param  array<string, string>  $columns  chave => título
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $formats  chave => MONEY | PERCENT | NUMBER
     * @param  array<string, mixed>|null  $totals  linha de total (mesmas chaves)
     * @param  list<int>  $alertRows  índices das linhas em destaque (ex.: frequência abaixo do mínimo)
     * @param  string|null  $sheet  aba do Excel; tabelas com a mesma aba viram uma planilha só
     * @param  string|null  $groupLabel  na aba compartilhada, coluna que recebe o título da tabela (ex.: "Turma")
     * @param  bool  $newPage  na impressão, começa numa página nova (ex.: uma turma por folha)
     */
    public function __construct(
        public ?string $title,
        public array $columns,
        public array $rows,
        public array $formats = [],
        public ?array $totals = null,
        public array $alertRows = [],
        public ?string $description = null,
        public ?string $sheet = null,
        public ?string $groupLabel = null,
        public bool $newPage = false,
        public string $empty = 'Nada encontrado.',
    ) {}

    public function isNumeric(string $key): bool
    {
        return isset($this->formats[$key]);
    }

    public function display(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($this->formats[$key] ?? null) {
            self::MONEY => 'R$ '.number_format((float) $value, 2, ',', '.'),
            self::PERCENT => number_format((float) $value * 100, 1, ',', '.').'%',
            self::NUMBER => number_format((float) $value, 0, ',', '.'),
            default => (string) $value,
        };
    }
}
