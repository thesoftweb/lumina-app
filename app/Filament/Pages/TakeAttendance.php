<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Support\AttendanceRules;
use App\Support\TeacherPanel;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class TakeAttendance extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Classroom;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Fazer chamada';

    protected static ?string $title = 'Fazer chamada';

    protected string $view = 'filament.pages.take-attendance';

    public ?int $classroomId = null;

    public string $date = '';

    public array $attendance = [];

    /** Data fora do período permitido: não mostra a lista. */
    public ?string $dateError = null;

    /** Bimestre fechado: mostra a lista só para consulta. */
    public ?string $readOnlyReason = null;

    public static function canAccess(): bool
    {
        return Auth::user()?->hasRole('teacher')
            && Auth::user()?->can('create_attendance')
            && (bool) Auth::user()?->teacher;
    }

    public function mount(): void
    {
        $this->date = now()->toDateString();

        // Professor de uma turma só: já abre nela
        $classrooms = $this->getClassrooms();

        if ($classrooms->count() === 1) {
            $this->classroomId = $classrooms->first()->id;
            $this->loadStudents();
        }
    }

    public function updatedClassroomId(): void
    {
        $this->loadStudents();
    }

    public function updatedDate(): void
    {
        $this->loadStudents();
    }

    public function getClassrooms()
    {
        return TeacherPanel::classrooms(Auth::user());
    }

    public function loadStudents(): void
    {
        $this->attendance = [];
        $this->dateError = null;
        $this->readOnlyReason = null;

        if (! $this->classroomId || ! $this->date) {
            return;
        }

        $classroom = TeacherPanel::ensureClassroom(Auth::user(), $this->classroomId);

        if ($this->dateError = AttendanceRules::invalidDateReason($classroom, $this->date)) {
            return;
        }

        $this->readOnlyReason = AttendanceRules::teacherCannotSaveReason($classroom, $this->date);

        Enrollment::query()
            ->with('student')
            ->where('classroom_id', $this->classroomId)
            ->where('status', 'active')
            ->coveringDate($this->date)
            ->get()
            ->sortBy('student.name')
            ->each(function (Enrollment $enrollment): void {
                $record = Attendance::withTrashed()
                    ->where('enrollment_id', $enrollment->id)
                    ->where('classroom_id', $this->classroomId)
                    ->whereDate('date', $this->date)
                    ->first();

                $this->attendance[$enrollment->id] = [
                    'name' => $enrollment->student->name,
                    'present' => $record?->present ?? true,
                    'justified' => $record?->justified ?? false,
                    'justification' => $record?->justification ?? '',
                ];
            });
    }

    public function save(): void
    {
        $this->validate([
            'classroomId' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'attendance.*.present' => ['boolean'],
            'attendance.*.justified' => ['boolean'],
            'attendance.*.justification' => ['nullable', 'string', 'max:1000'],
        ]);

        $teacher = TeacherPanel::teacher(Auth::user());
        $classroom = TeacherPanel::ensureClassroom(Auth::user(), $this->classroomId);

        if ($reason = AttendanceRules::teacherCannotSaveReason($classroom, $this->date)) {
            Notification::make()->title('Chamada não salva')->body($reason)->danger()->send();

            return;
        }
        $validIds = Enrollment::where('classroom_id', $this->classroomId)
            ->where('status', 'active')
            ->coveringDate($this->date)
            ->pluck('id');

        DB::transaction(function () use ($teacher, $validIds): void {
            foreach ($this->attendance as $enrollmentId => $state) {
                abort_unless($validIds->contains((int) $enrollmentId), 403);
                $record = Attendance::withTrashed()->firstOrNew([
                    'enrollment_id' => $enrollmentId,
                    'classroom_id' => $this->classroomId,
                    'date' => $this->date,
                ]);
                $present = (bool) ($state['present'] ?? false);
                $justified = ! $present && (bool) ($state['justified'] ?? false);
                $record->fill([
                    'teacher_id' => $teacher->id,
                    'present' => $present,
                    'justified' => $justified,
                    'justification' => $justified ? ($state['justification'] ?? null) : null,
                ]);
                $record->deleted_at = null;
                $record->save();
            }
        });

        Notification::make()->title('Frequência registrada')->success()->send();
    }
}
