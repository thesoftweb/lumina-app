<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\Term;
use Carbon\Carbon;

/** Quando o professor pode lançar ou alterar a chamada de uma data. */
class AttendanceRules
{
    /** Motivo para não lançar chamada nesta data (nem consultar), ou null. */
    public static function invalidDateReason(Classroom $classroom, string $date): ?string
    {
        $day = Carbon::parse($date)->startOfDay();

        if ($day->isFuture()) {
            return 'Não é possível lançar chamada em data futura.';
        }

        $start = $classroom->academicYear?->start_at;

        if ($start && $day->lt($start)) {
            return 'A data é anterior ao início do ano letivo ('.$start->format('d/m/Y').').';
        }

        return null;
    }

    /** Bimestre fechado que contém a data: a chamada fica só para consulta do professor. */
    public static function closedTerm(string $date): ?Term
    {
        $day = Carbon::parse($date)->toDateString();

        return Term::query()
            ->whereNotNull('closed_at')
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->first();
    }

    /** Motivo para o professor não poder salvar a chamada desta data, ou null. */
    public static function teacherCannotSaveReason(Classroom $classroom, string $date): ?string
    {
        if ($reason = self::invalidDateReason($classroom, $date)) {
            return $reason;
        }

        $term = self::closedTerm($date);

        return $term ? "O {$term->name} está fechado: a chamada fica só para consulta. Para corrigir, fale com a secretaria." : null;
    }
}
