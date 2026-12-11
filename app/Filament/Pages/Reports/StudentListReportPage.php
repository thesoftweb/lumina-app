<?php

namespace App\Filament\Pages\Reports;

use App\Enums\NavGroup;
use App\Reports\StudentListReport;
use App\Reports\Support;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class StudentListReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Academic;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Lista de alunos';

    protected static ?string $title = 'Lista de alunos';

    protected static ?string $slug = 'lista-de-alunos';

    protected ?string $subheading = 'Por turma, com as colunas que você escolher. No Excel, serve como lista de contatos dos responsáveis.';

    protected static function report(): string
    {
        return StudentListReport::class;
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('academic_year_id')
                ->label('Ano letivo')
                ->options(fn (): array => Support::yearOptions())
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('classroom_id', null)),
            Select::make('classroom_id')
                ->label('Turma')
                ->placeholder('Todas as turmas')
                ->options(fn (Get $get): array => Support::classroomOptions($get('academic_year_id')))
                ->native(false)
                ->live(),
            CheckboxList::make('columns')
                ->label('Colunas')
                ->options(StudentListReport::COLUMNS)
                ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                ->columnSpanFull()
                ->live(),
        ];
    }
}
