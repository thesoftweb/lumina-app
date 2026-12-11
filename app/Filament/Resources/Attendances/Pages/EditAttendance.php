<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Filament\Resources\Attendances\AttendanceResource;
use App\Support\AttendanceRules;
use App\Support\TeacherPanel;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class EditAttendance extends EditRecord
{
    protected static string $resource = AttendanceResource::class;

    /** Professor: mesmas travas da chamada (data futura, antes do ano letivo, bimestre fechado). */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (Auth::user()->hasRole('teacher')) {
            $classroom = TeacherPanel::ensureClassroom(Auth::user(), (int) $data['classroom_id']);
            $reason = AttendanceRules::teacherCannotSaveReason($classroom, (string) $data['date'])
                ?? AttendanceRules::teacherCannotSaveReason($classroom, $this->getRecord()->date->toDateString());

            if ($reason) {
                throw ValidationException::withMessages(['data.date' => $reason]);
            }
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
