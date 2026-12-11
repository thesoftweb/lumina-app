<?php

namespace App\Reports;

/** O relatório pronto: o mesmo objeto alimenta a tela, a impressão em A4 e o Excel. */
final class ReportDocument
{
    /**
     * @param  string|null  $subtitle  filtros usados, em texto (ex.: "Ano letivo 2027 · Turma 1º A")
     * @param  list<array{label: string, value: string, hint?: string|null, alert?: bool}>  $highlights
     * @param  list<ReportTable>  $tables
     */
    public function __construct(
        public string $title,
        public ?string $subtitle = null,
        public array $highlights = [],
        public array $tables = [],
        public ?string $note = null,
        public bool $landscape = false,
        public ?string $emptyMessage = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->emptyMessage !== null;
    }
}
