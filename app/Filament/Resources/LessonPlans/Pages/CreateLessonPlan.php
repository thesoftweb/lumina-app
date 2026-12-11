<?php

namespace App\Filament\Resources\LessonPlans\Pages;

use App\Filament\Resources\LessonPlans\LessonPlanResource;
use App\Support\TeacherPanel;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateLessonPlan extends CreateRecord
{
    protected static string $resource = LessonPlanResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // If user is a teacher, automatically set teacher_id
        if (Auth::user()->hasRole('teacher')) {
            $teacher = Auth::user()->teacher;
            abort_unless($teacher && TeacherPanel::teachesSubject(Auth::user(), (int) $data['classroom_id'], (int) $data['subject_id']), 403);
            $data['teacher_id'] = $teacher->id;
        }

        return $data;
    }
}
