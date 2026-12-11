<?php

namespace App\Filament\Resources\Teachers\Pages;

use App\Filament\Resources\Teachers\Actions\TeacherAccessActions;
use App\Filament\Resources\Teachers\TeacherResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTeacher extends ViewRecord
{
    protected static string $resource = TeacherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(TeacherAccessActions::all())
                ->label('Acesso')
                ->icon('heroicon-o-key')
                ->button()
                ->color('gray'),
            EditAction::make(),
        ];
    }
}
