<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Clusters\ReportsCluster;
use App\Models\FinancialMovement;
use App\Services\Finance\MonthlyResult;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Resultado do mês (DRE simples, regime de caixa) e indicadores do financeiro. */
class MonthlyResultPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 6;

    protected static ?string $cluster = ReportsCluster::class;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?string $navigationLabel = 'Resultado do mês';

    protected static ?string $title = 'Resultado do mês';

    protected static ?string $slug = 'resultado-do-mes';

    protected string $view = 'filament.pages.finance.monthly-result';

    public int $year;

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    public function mount(): void
    {
        $this->year = today()->year;
    }

    public function getSubheading(): ?string
    {
        return 'Receitas menos despesas por categoria, pela data em que o dinheiro entrou ou saiu. Transferências e ajustes de saldo não entram.';
    }

    public function setYear(int $year): void
    {
        $this->year = $year;
    }

    /** @return list<int> anos com movimentação, mais o atual */
    public function years(): array
    {
        $first = FinancialMovement::query()->min('date');
        $from = $first ? min((int) substr((string) $first, 0, 4), today()->year) : today()->year;

        return range(today()->year, max($from, today()->year - 10));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        $result = app(MonthlyResult::class)->forYear($this->year);

        return response()->streamDownload(function () use ($result): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->setFontBold();
            $months = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

            $writer->addRow(Row::fromValues(["Resultado do mês — {$result['year']}"], $bold));
            $writer->addRow(Row::fromValues(['Categoria', ...$months, 'Total', 'Ano anterior'], $bold));

            foreach ($result['sections'] as $section) {
                $writer->addRow(Row::fromValues([$section['label'], ...array_values($section['months']), $section['total'], $section['previous']], $bold));

                foreach ($section['rows'] as $row) {
                    $writer->addRow(Row::fromValues([
                        ($row['level'] ? '    ' : '').$row['label'], ...array_values($row['months']), $row['total'], $row['previous'],
                    ], $row['level'] ? null : $bold));
                }

                $writer->addRow(Row::fromValues([]));
            }

            $writer->addRow(Row::fromValues(['Resultado', ...array_values($result['result']['months']), $result['result']['total'], $result['result']['previous']], $bold));
            $writer->close();
        }, "resultado-{$result['year']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    protected function getViewData(): array
    {
        $service = app(MonthlyResult::class);

        return [
            'result' => $service->forYear($this->year),
            'indicators' => $service->indicators(),
            'years' => $this->years(),
        ];
    }
}
