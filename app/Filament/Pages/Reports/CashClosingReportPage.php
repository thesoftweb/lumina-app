<?php

namespace App\Filament\Pages\Reports;

use App\Enums\NavGroup;
use App\Reports\CashClosingReport;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class CashClosingReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Fechamento do caixa';

    protected static ?string $title = 'Fechamento do caixa';

    protected static ?string $slug = 'fechamento-de-caixa';

    protected ?string $subheading = 'O que entrou e saiu no dia e quanto dinheiro deve haver no caixa físico.';

    protected static function report(): string
    {
        return CashClosingReport::class;
    }

    protected function filterComponents(): array
    {
        return [
            DatePicker::make('date')
                ->label('Dia')
                ->maxDate(today())
                ->required()
                ->live(),
        ];
    }
}
