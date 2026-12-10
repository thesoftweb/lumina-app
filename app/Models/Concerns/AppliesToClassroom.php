<?php

namespace App\Models\Concerns;

use App\Models\Classroom;
use Illuminate\Support\Str;

/**
 * Registro que vale para um nível e uma série (`level_id` e `grade_label`), ou para todos quando vazios.
 * A turma da matrícula diz qual nível e série a família tem.
 */
trait AppliesToClassroom
{
    public function appliesTo(?Classroom $classroom): bool
    {
        if ($this->level_id && $this->level_id !== $classroom?->level_id) {
            return false;
        }

        return blank($this->grade_label)
            || Str::lower(Str::squish((string) $this->grade_label)) === Str::lower(Str::squish((string) $classroom?->grade_label));
    }

    /** "Todos", "Fundamental I", "Fundamental I · 3º ano". */
    public function audienceLabel(): string
    {
        return collect([$this->level?->name, $this->grade_label])->filter()->implode(' · ') ?: 'Todos';
    }
}
