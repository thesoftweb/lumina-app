<?php

namespace App\Filament\Resources\BillRecurrences\Pages;

use App\Filament\Resources\BillRecurrences\BillRecurrenceResource;
use App\Models\BillRecurrence;
use App\Services\Finance\Recurrences;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBillRecurrences extends ManageRecords
{
    protected static string $resource = BillRecurrenceResource::class;

    protected ?string $subheading = 'O que se paga todo mês ou todo ano. As contas a pagar dos próximos 3 meses são lançadas sozinhas.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nova conta fixa')
                ->after(fn (BillRecurrence $record) => app(Recurrences::class)->generate($record)),
        ];
    }
}
