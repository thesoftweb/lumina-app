<?php

namespace App\Filament\Resources\Teachers\Pages;

use App\Filament\Resources\Teachers\Actions\TeacherAccessActions;
use App\Filament\Resources\Teachers\TeacherResource;
use App\Services\Teachers\TeacherAccess;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateTeacher extends CreateRecord
{
    protected static string $resource = TeacherResource::class;

    protected function beforeCreate(): void
    {
        if ($this->data['grant_access'] ?? false) {
            app(TeacherAccess::class)->assertEmailAvailable($this->data['email'] ?? null);
        }
    }

    protected function afterCreate(): void
    {
        if ($this->data['grant_access'] ?? false) {
            $password = app(TeacherAccess::class)->grant($this->getRecord());
            TeacherAccessActions::notifyPassword($this->getRecord(), $password, 'Professor cadastrado com acesso ao painel');
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return ($this->data['grant_access'] ?? false) ? null : parent::getCreatedNotification();
    }
}
