<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turmas e disciplinas do professor logado.
 *
 * O professor é regente das turmas marcadas no cadastro dele (lança todas as disciplinas da turma,
 * menos as que têm um professor específico) ou dá uma disciplina específica numa turma. No dia a dia
 * valem só as turmas do ano letivo padrão; boletins consultam também os anos anteriores.
 */
class TeacherPanel
{
    public static function teacher(User $user): Teacher
    {
        $teacher = $user->teacher;

        if (! $teacher) {
            throw ValidationException::withMessages([
                'teacher' => 'O usuário não possui um professor vinculado.',
            ]);
        }

        return $teacher;
    }

    /** @return Builder<Classroom> */
    public static function classroomsQuery(User $user, bool $currentYearOnly = true): Builder
    {
        return Classroom::query()
            ->taughtBy($user->teacher?->id)
            ->when($currentYearOnly, fn (Builder $query) => $query->current());
    }

    /** @return array<int, int> */
    public static function classroomIds(User $user, bool $currentYearOnly = true): array
    {
        return self::classroomsQuery($user, $currentYearOnly)->pluck('classrooms.id')->all();
    }

    public static function classrooms(User $user): Collection
    {
        self::teacher($user);

        return self::classroomsQuery($user)->with('level')->get();
    }

    public static function ensureClassroom(User $user, int $classroomId): Classroom
    {
        return self::classroomsQuery($user)->whereKey($classroomId)->firstOrFail();
    }

    /**
     * Disciplinas que o professor lança: as atribuídas a ele e, nas turmas em que é regente, as que não
     * têm professor específico.
     */
    public static function classroomSubjects(User $user, ?int $classroomId = null): Builder
    {
        $teacherId = self::teacher($user)->id;
        $regentClassroomIds = Classroom::query()->current()
            ->whereHas('teachers', fn (Builder $query) => $query->whereKey($teacherId))
            ->pluck('classrooms.id');

        return ClassroomSubject::query()
            ->with(['classroom', 'subject'])
            ->whereIn('classroom_id', Classroom::query()->current()->select('classrooms.id'))
            ->where(fn (Builder $query) => $query
                ->whereHas('teachers', fn (Builder $query) => $query->whereKey($teacherId))
                ->orWhere(fn (Builder $query) => $query
                    ->whereIn('classroom_id', $regentClassroomIds)
                    ->whereDoesntHave('teachers')))
            ->when($classroomId, fn (Builder $query) => $query->where('classroom_id', $classroomId));
    }

    public static function ensureClassroomSubject(User $user, int $classroomSubjectId): ClassroomSubject
    {
        return self::classroomSubjects($user)->whereKey($classroomSubjectId)->firstOrFail();
    }

    /** O professor pode registrar aula/plano desta disciplina nesta turma? */
    public static function teachesSubject(User $user, int $classroomId, int $subjectId): bool
    {
        return self::classroomSubjects($user, $classroomId)->where('subject_id', $subjectId)->exists();
    }
}
