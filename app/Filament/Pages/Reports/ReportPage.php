<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Clusters\ReportsCluster;
use App\Reports\Report;
use App\Reports\ReportDocument;
use App\Reports\Spreadsheet;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tela de um relatório: filtros no topo (atualizam na hora), o relatório abaixo, e as ações
 * "Imprimir" (versão A4 em outra aba) e "Exportar Excel". Os dados vêm sempre do mesmo Report.
 */
abstract class ReportPage extends Page
{
    protected static ?string $cluster = ReportsCluster::class;

    protected string $view = 'filament.pages.reports.report';

    /** @var array<string, mixed> */
    public array $data = [];

    /** @return class-string<Report> */
    abstract protected static function report(): string;

    /** @return array<int, Component|Field> */
    abstract protected function filterComponents(): array;

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    public function mount(): void
    {
        $this->form->fill(app(static::report())->defaults());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->schema($this->filterComponents())])
            ->statePath('data');
    }

    public function document(): ReportDocument
    {
        return app(static::report())->document($this->data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Imprimir')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('reports.print', ['report' => static::report()::key(), 'f' => $this->data]))
                ->openUrlInNewTab(),
            Action::make('export')
                ->label('Exportar Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        $report = app(static::report());
        $filters = $report->normalize($this->data);

        return Spreadsheet::download($report->build($filters), $report->filename($filters));
    }
}
