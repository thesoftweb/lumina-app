<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('participation')
                ->label('Participação')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn (): string => EventResource::getUrl('participation', ['record' => $this->getRecord()])),
            // Com contribuições geradas, o evento é encerrado ou cancelado, não excluído
            DeleteAction::make()
                ->visible(fn (Event $record): bool => ! $record->participants()->exists()),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return EventResource::getUrl('participation', ['record' => $this->getRecord()]);
    }
}
