<?php

namespace App\Filament\Pages\Reports;

use App\Models\Event;
use App\Reports\EventContributionsReport;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class EventContributionsReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Eventos';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Contribuições de eventos';

    protected static ?string $title = 'Contribuições de eventos';

    protected static ?string $slug = 'contribuicoes-de-eventos';

    protected ?string $subheading = 'Quem contribuiu em cada evento ou festa. Escolha um evento para imprimir a lista de cada turma.';

    protected static function report(): string
    {
        return EventContributionsReport::class;
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('year')
                ->label('Ano')
                ->options(fn (): array => $this->years())
                ->native(false)
                ->selectablePlaceholder(false)
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('event_id', null);
                    $set('classroom_id', null);
                }),
            Select::make('event_id')
                ->label('Evento')
                ->placeholder('Todos os eventos do ano')
                ->options(fn (Get $get): array => EventContributionsReport::eventOptions($get('year')))
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('classroom_id', null)),
            Select::make('classroom_id')
                ->label('Turma')
                ->placeholder('Todas as turmas')
                ->options(fn (Get $get): array => EventContributionsReport::classroomOptions($get('year'), $get('event_id')))
                ->native(false)
                ->live(),
        ];
    }

    /** @return array<int, int> */
    private function years(): array
    {
        $years = Event::query()->get()->toBase()
            ->map(fn (Event $event): int => (int) ($event->agendaDate() ?? $event->created_at)->year)
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        return $years->combine($years)->all();
    }
}
