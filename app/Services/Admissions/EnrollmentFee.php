<?php

namespace App\Services\Admissions;

use App\Enums\SchoolItemKind;
use App\Models\Enrollment;
use App\Models\SchoolItem;

/**
 * Taxa de matrícula: a cadastrada em "Valores padrão" do ano letivo, para o nível e a série da turma.
 * Para aluno novato ela é fixa (sem desconto); na rematrícula serve de sugestão e pode ser negociada.
 */
class EnrollmentFee
{
    public function configured(Enrollment $enrollment): ?float
    {
        if (! $enrollment->academic_year_id) {
            return null;
        }

        $fee = SchoolItem::query()
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->where('kind', SchoolItemKind::EnrollmentFee->value)
            ->where('is_active', true)
            ->get()
            ->filter(fn (SchoolItem $item): bool => $item->appliesTo($enrollment->classroom))
            // O valor da série vale mais que o do nível, que vale mais que o geral
            ->sortByDesc(fn (SchoolItem $item): int => (filled($item->grade_label) ? 2 : 0) + ($item->level_id ? 1 : 0))
            ->first();

        return $fee ? (float) $fee->amount : null;
    }

    public function isFixed(Enrollment $enrollment): bool
    {
        return $enrollment->new_student && $this->configured($enrollment) !== null;
    }

    /** Valor a cobrar: o configurado quando a taxa é fixa, senão o informado pela secretaria. */
    public function resolve(Enrollment $enrollment, float $informed): float
    {
        return $this->isFixed($enrollment) ? $this->configured($enrollment) : $informed;
    }
}
