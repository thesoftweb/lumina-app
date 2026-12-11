<?php

namespace App\Filament\Resources\Teachers\Pages;

use App\Filament\Resources\Teachers\Actions\TeacherAccessActions;
use App\Filament\Resources\Teachers\TeacherResource;
use App\Services\Teachers\TeacherAccess;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditTeacher extends EditRecord
{
    protected static string $resource = TeacherResource::class;

    /** Confere o e-mail antes de salvar, para não gravar o cadastro e falhar no acesso. */
    protected function beforeSave(): void
    {
        $user = $this->getRecord()->user;

        if ($user || ($this->data['grant_access'] ?? false)) {
            app(TeacherAccess::class)->assertEmailAvailable($this->data['email'] ?? null, $user);
        }
    }

    protected function afterSave(): void
    {
        $access = app(TeacherAccess::class);
        $teacher = $this->getRecord()->refresh();
        $access->syncUser($teacher);

        if ($teacher->user_id === null && ($this->data['grant_access'] ?? false)) {
            TeacherAccessActions::notifyPassword($teacher, $access->grant($teacher), 'Acesso criado');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(TeacherAccessActions::all())
                ->label('Acesso')
                ->icon('heroicon-o-key')
                ->button()
                ->color('gray'),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
