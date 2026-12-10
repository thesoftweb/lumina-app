<?php

namespace App\Filament\Resources\AssistantDocuments\Pages;

use App\Filament\Resources\AssistantDocuments\AssistantDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAssistantDocuments extends ManageRecords
{
    protected static string $resource = AssistantDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo documento'),
        ];
    }
}
