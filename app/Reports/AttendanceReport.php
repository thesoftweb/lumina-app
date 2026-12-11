<?php

namespace App\Reports;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\Term;
use Carbon\Carbon;

/**
 * Frequência por aluno num período (bimestre ou ano): presenças ÷ chamadas registradas.
 * A LDB exige 75%; quem está abaixo aparece em destaque. Falta justificada continua sendo falta.
 */
class AttendanceReport extends Report
{
    public const MINIMUM = 0.75;

    public static function key(): string
    {
        return 'frequencia';
    }

    public function defaults(): array
    {
        return ['academic_year_id' => Support::defaultYearId(), 'term_id' => null, 'classroom_id' => null, 'only_below' => true];
    }

    public function normalize(array $filters): array
    {
        $filters = parent::normalize($filters);
        $filters['only_below'] = filter_var($filters['only_below'], FILTER_VALIDATE_BOOLEAN);

        return $filters;
    }

    public function filename(array $filters): string
    {
        return 'frequencia-'.str(Support::classroomLabel($filters['classroom_id']))->slug();
    }

    /** @return array<int, string> */
    public static function termOptions(mixed $yearId): array
    {
        $year = filled($yearId) ? AcademicYear::query()->find($yearId) : null;

        return $year ? Term::query()->where('year', $year->year)->orderBy('order')->pluck('name', 'id')->all() : [];
    }

    public function build(array $filters): ReportDocument
    {
        $year = filled($filters['academic_year_id']) ? AcademicYear::query()->find($filters['academic_year_id']) : null;
        $term = filled($filters['term_id']) ? Term::query()->find($filters['term_id']) : null;

        if (! $year) {
            return new ReportDocument('Frequência', emptyMessage: 'Escolha o ano letivo.');
        }

        $from = Carbon::parse($term?->start_date ?? $year->start_at ?? $year->year.'-01-01')->startOfDay();
        $until = Carbon::parse($term?->end_date ?? $year->end_at ?? $year->year.'-12-31')->startOfDay()->min(today());
        $period = $term ? $term->name : 'Ano todo';
        $subtitle = Support::subtitle([$year->description, $period, Support::classroomLabel($filters['classroom_id']), $from->format('d/m/Y').' a '.$until->format('d/m/Y')]);

        $counts = Attendance::query()
            ->join('enrollments', 'enrollments.id', '=', 'attendances.enrollment_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->when(filled($filters['classroom_id']), fn ($query) => $query->where('attendances.classroom_id', $filters['classroom_id']))
            ->whereDate('attendances.date', '>=', $from)
            ->whereDate('attendances.date', '<=', $until)
            ->groupBy('attendances.enrollment_id')
            ->selectRaw('attendances.enrollment_id as enrollment_id, count(*) as total')
            ->selectRaw('sum(case when attendances.present = 1 then 1 else 0 end) as present')
            ->selectRaw('sum(case when attendances.present = 0 and attendances.justified = 1 then 1 else 0 end) as justified')
            ->toBase()
            ->get()
            ->keyBy('enrollment_id');

        $enrollments = Enrollment::query()->whereKey($counts->keys())->with(['student', 'classroom'])->get();

        $all = $enrollments->toBase()->map(function (Enrollment $enrollment) use ($counts): array {
            $count = $counts[$enrollment->id];
            $total = (int) $count->total;
            $present = (int) $count->present;

            return [
                'student' => $enrollment->student?->name,
                'classroom' => $enrollment->classroom?->name,
                'total' => $total,
                'present' => $present,
                'absent' => $total - $present,
                'justified' => (int) $count->justified,
                'rate' => $total > 0 ? round($present / $total, 4) : null,
            ];
        })->sortBy([['rate', 'asc'], ['student', 'asc']])->values();

        $below = $all->filter(fn (array $row): bool => $row['rate'] !== null && $row['rate'] < self::MINIMUM);
        $rows = ($filters['only_below'] ? $below : $all)->values();

        $table = new ReportTable(
            title: $filters['only_below'] ? 'Alunos abaixo de 75%' : 'Frequência por aluno',
            columns: ['student' => 'Aluno', 'classroom' => 'Turma', 'total' => 'Chamadas', 'present' => 'Presenças', 'absent' => 'Faltas', 'justified' => 'Justificadas', 'rate' => 'Frequência'],
            rows: $rows->all(),
            formats: ['total' => ReportTable::NUMBER, 'present' => ReportTable::NUMBER, 'absent' => ReportTable::NUMBER, 'justified' => ReportTable::NUMBER, 'rate' => ReportTable::PERCENT],
            alertRows: $rows->keys()->filter(fn (int $index): bool => $rows[$index]['rate'] !== null && $rows[$index]['rate'] < self::MINIMUM)->values()->all(),
            sheet: 'Frequência',
            empty: $filters['only_below'] ? 'Nenhum aluno abaixo de 75% no período.' : 'Nenhuma chamada no período.',
        );

        return new ReportDocument(
            title: 'Frequência',
            subtitle: $subtitle,
            highlights: [
                ['label' => 'Alunos com chamada', 'value' => (string) $all->count()],
                ['label' => 'Abaixo de 75%', 'value' => (string) $below->count(), 'alert' => $below->isNotEmpty()],
                ['label' => 'Frequência média', 'value' => Support::percent($all->isEmpty() ? null : $all->avg('rate'))],
            ],
            tables: $all->isEmpty() ? [] : [$table],
            note: 'Frequência = presenças ÷ chamadas registradas no período. Falta justificada conta como falta. A LDB exige ao menos 75% de frequência. Alunos sem nenhuma chamada no período não aparecem.',
            emptyMessage: $all->isEmpty() ? 'Nenhuma chamada registrada no período.' : null,
        );
    }
}
