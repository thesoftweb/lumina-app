<?php

namespace App\Filament\Pages\Reports;

use App\Enums\NavGroup;
use App\Reports\AttendanceReport;
use App\Reports\Support;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class AttendanceReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Academic;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Frequência';

    protected static ?string $title = 'Frequência';

    protected static ?string $slug = 'frequencia';

    protected ?string $subheading = 'Presenças ÷ chamadas registradas, por aluno. A LDB exige ao menos 75%.';

    protected static function report(): string
    {
        return AttendanceReport::class;
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('academic_year_id')
                ->label('Ano letivo')
                ->options(fn (): array => Support::yearOptions())
                ->native(false)
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('term_id', null);
                    $set('classroom_id', null);
                }),
            Select::make('term_id')
                ->label('Período')
                ->placeholder('Ano todo')
                ->options(fn (Get $get): array => AttendanceReport::termOptions($get('academic_year_id')))
                ->native(false)
                ->live(),
            Select::make('classroom_id')
                ->label('Turma')
                ->placeholder('Todas as turmas')
                ->options(fn (Get $get): array => Support::classroomOptions($get('academic_year_id')))
                ->native(false)
                ->live(),
            Toggle::make('only_below')
                ->label('Só quem está abaixo de 75%')
                ->inline(false)
                ->live(),
        ];
    }
}
