<?php

namespace App\Filament\Resources\ClassDiaries\Pages;

use App\Filament\Resources\ClassDiaries\ClassDiaryResource;
use App\Support\TeacherPanel;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditClassDiary extends EditRecord
{
    protected static string $resource = ClassDiaryResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (Auth::user()->hasRole('teacher')) {
            $teacher = Auth::user()->teacher;
            abort_unless($teacher && TeacherPanel::teachesSubject(Auth::user(), (int) $data['classroom_id'], (int) $data['subject_id']), 403);
            $data['teacher_id'] = $teacher->id;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
