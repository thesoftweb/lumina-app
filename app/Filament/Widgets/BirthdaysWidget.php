<?php

namespace App\Filament\Widgets;

use App\Models\Student;
use App\Support\TeacherPanel;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class BirthdaysWidget extends Widget
{
    protected string $view = 'filament.widgets.birthdays-widget';

    public function getStudents()
    {
        $classroomIds = Auth::user()->teacher ? TeacherPanel::classroomIds(Auth::user()) : [];

        return Student::query()
            ->whereMonth('date_of_birth', now()->month)
            ->whereHas('enrollments', fn ($query) => $query
                ->where('status', 'active')
                ->whereIn('classroom_id', $classroomIds))
            ->with(['enrollments' => fn ($query) => $query->where('status', 'active')->with('classroom')])
            ->get()
            ->sortBy(fn (Student $student) => $student->date_of_birth->day)
            ->values();
    }
}
