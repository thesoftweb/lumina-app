<?php

namespace App\Models;

use App\Enums\AssessmentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Classroom extends Model
{
    protected $fillable = [
        'academic_year_id',
        'name',
        'grade_label',
        'school_days',
        'level_id',
        'assessment_mode',
    ];

    protected $casts = [
        'assessment_mode' => AssessmentMode::class,
    ];

    protected static function booted()
    {
        static::addGlobalScope('ordered', function ($query) {
            $query->orderBy('name');
        });

        static::deleting(function (Classroom $classroom): void {
            $hasHistory = $classroom->enrollments()->exists()
                || DB::table('attendances')->where('classroom_id', $classroom->id)->exists()
                || DB::table('class_diaries')->where('classroom_id', $classroom->id)->exists()
                || DB::table('lesson_plans')->where('classroom_id', $classroom->id)->exists();

            if ($hasHistory) {
                throw ValidationException::withMessages([
                    'classroom' => 'Esta turma possui matrículas, frequência ou diário e não pode ser excluída.',
                ]);
            }
        });

        static::updating(function (Classroom $classroom): void {
            if ($classroom->isDirty('assessment_mode') && $classroom->enrollments()->whereHas('grade')->exists()) {
                throw ValidationException::withMessages([
                    'assessment_mode' => 'O modo de avaliação não pode ser alterado após o lançamento de resultados.',
                ]);
            }
        });
    }

    /** Turmas sem ano letivo são as anteriores à separação por ano (legado) e valem como antes. */
    public function scopeForAcademicYear($query, ?int $academicYearId)
    {
        return $query->where(fn ($query) => $query->whereNull('classrooms.academic_year_id')->orWhere('classrooms.academic_year_id', $academicYearId));
    }

    /** Turmas do ano letivo marcado como padrão (com as sem ano). Sem ano padrão, todas. */
    public function scopeCurrent($query)
    {
        $yearId = AcademicYear::query()->where('is_default', true)->value('id');

        return $yearId ? $query->forAcademicYear($yearId) : $query;
    }

    /**
     * Turmas em que o professor dá aula: como regente (todas as disciplinas) ou numa disciplina específica.
     */
    public function scopeTaughtBy($query, ?int $teacherId)
    {
        return $query->where(fn ($query) => $query
            ->whereHas('teachers', fn ($query) => $query->whereKey($teacherId ?? 0))
            ->orWhereHas('classroomSubjects.teachers', fn ($query) => $query->whereKey($teacherId ?? 0)));
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function level()
    {
        return $this->belongsTo(Level::class);
    }

    public function teachers()
    {
        return $this->belongsToMany(Teacher::class, 'classroom_teacher', 'classroom_id', 'teacher_id')->withTimestamps();
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function subjects()
    {
        return $this->belongsToMany(Subject::class)->using(ClassroomSubject::class);
    }

    public function classroomSubjects()
    {
        return $this->hasMany(ClassroomSubject::class);
    }

    public function plans()
    {
        return $this->belongsToMany(Plan::class)->using(ClassroomPlan::class);
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function schedules()
    {
        return $this->belongsToMany(Schedule::class, 'classroom_schedule')->withTimestamps();
    }
}
