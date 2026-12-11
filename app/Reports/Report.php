<?php

namespace App\Reports;

/**
 * Um relatório: recebe os filtros (da tela ou da URL de impressão) e devolve o documento.
 * Os filtros chegam como vieram do usuário; cada relatório valida e completa os seus em normalize().
 */
abstract class Report
{
    /** Identificador na URL de impressão (relatorios/{key}/imprimir). */
    abstract public static function key(): string;

    /** @return array<string, mixed> */
    abstract public function defaults(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normalize(array $filters): array
    {
        return array_merge($this->defaults(), array_intersect_key($filters, $this->defaults()));
    }

    /** @param  array<string, mixed>  $filters  já normalizados */
    abstract public function build(array $filters): ReportDocument;

    /** @param  array<string, mixed>  $filters */
    public function filename(array $filters): string
    {
        return static::key().'-'.now()->format('Y-m-d');
    }

    /** @param  array<string, mixed>  $filters */
    public function document(array $filters): ReportDocument
    {
        return $this->build($this->normalize($filters));
    }
}
