<?php

namespace App\Services\Admissions;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Builder;

/** Quem falta rematricular: matrículas de um ano cujo aluno ainda não tem matrícula no ano novo. */
class PendingReenrollments
{
    /** Matrículas do ano de origem. Cancelada e reservada não contam como aluno que está estudando. */
    public function query(AcademicYear $source, AcademicYear $target): Builder
    {
        return Enrollment::query()
            ->where('academic_year_id', $source->getKey())
            ->whereIn('status', [EnrollmentStatus::Active->value, EnrollmentStatus::Started->value, EnrollmentStatus::Completed->value])
            ->whereHas('student')
            ->whereDoesntHave('student.enrollments', fn (Builder $query) => $query
                ->where('academic_year_id', $target->getKey())
                ->where('status', '!=', EnrollmentStatus::Canceled->value));
    }

    /** O ano atual (padrão), de onde partem as rematrículas. */
    public function defaultSource(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_default', true)->first();
    }

    /** O ano seguinte ao de origem, quando já está cadastrado. */
    public function nextYear(?AcademicYear $source): ?AcademicYear
    {
        return $source ? AcademicYear::query()->where('year', '>', $source->year)->orderBy('year')->orderBy('id')->first() : null;
    }
}
