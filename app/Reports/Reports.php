<?php

namespace App\Reports;

use App\Filament\Pages\Reports\AttendanceReportPage;
use App\Filament\Pages\Reports\CashClosingReportPage;
use App\Filament\Pages\Reports\EventContributionsReportPage;
use App\Filament\Pages\Reports\StudentListReportPage;

/** Relatórios com impressão: chave da URL => [relatório, página que define quem pode abrir]. */
final class Reports
{
    /** @var array<string, array{0: class-string<Report>, 1: class-string}> */
    private const MAP = [
        'lista-de-alunos' => [StudentListReport::class, StudentListReportPage::class],
        'frequencia' => [AttendanceReport::class, AttendanceReportPage::class],
        'contribuicoes-de-eventos' => [EventContributionsReport::class, EventContributionsReportPage::class],
        'fechamento-de-caixa' => [CashClosingReport::class, CashClosingReportPage::class],
    ];

    /** @return array{0: class-string<Report>, 1: class-string}|null */
    public static function find(string $key): ?array
    {
        return self::MAP[$key] ?? null;
    }
}
