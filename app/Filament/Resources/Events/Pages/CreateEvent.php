<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Company;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateEvent extends CreateRecord
{
    protected static string $resource = EventResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['company_id'] = Auth::user()?->company_id ?? Company::current()?->id;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return EventResource::getUrl('participation', ['record' => $this->getRecord()]);
    }
}
