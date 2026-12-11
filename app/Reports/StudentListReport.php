<?php

namespace App\Reports;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\StudentPickupAuthorization;
use Illuminate\Support\Collection;

/**
 * Lista de alunos por turma (matrículas ativas), com as colunas escolhidas. Serve para passeio, porta da
 * sala, professor substituto, lista de presença em papel e, no Excel, para os contatos dos responsáveis.
 */
class StudentListReport extends Report
{
    public const COLUMNS = [
        'birth' => 'Nascimento e idade',
        'guardian' => 'Responsável',
        'phone' => 'Telefones',
        'email' => 'E-mail do responsável',
        'pickup' => 'Autorizados a buscar',
        'address' => 'Endereço',
        'blank' => 'Coluna em branco (assinatura ou anotação)',
    ];

    public static function key(): string
    {
        return 'lista-de-alunos';
    }

    public function defaults(): array
    {
        return ['academic_year_id' => Support::defaultYearId(), 'classroom_id' => null, 'columns' => ['birth', 'guardian', 'phone']];
    }

    public function normalize(array $filters): array
    {
        $filters = parent::normalize($filters);
        $filters['columns'] = array_values(array_intersect(array_keys(self::COLUMNS), (array) $filters['columns']));

        return $filters;
    }

    public function filename(array $filters): string
    {
        return 'alunos-'.str(Support::classroomLabel($filters['classroom_id']))->slug();
    }

    public function build(array $filters): ReportDocument
    {
        $chosen = array_flip($filters['columns']);
        $enrollments = Enrollment::query()
            ->where('status', EnrollmentStatus::Active->value)
            ->when(filled($filters['academic_year_id']), fn ($query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(filled($filters['classroom_id']), fn ($query) => $query->where('classroom_id', $filters['classroom_id']))
            ->with([
                'classroom.teachers',
                'student.customer',
                'student.pickupAuthorizations' => fn ($query) => $query->whereNull('revoked_at')->orderBy('name'),
            ])
            ->get()
            ->sortBy(fn (Enrollment $enrollment): string => mb_strtolower($enrollment->student?->name ?? ''));

        $columns = ['n' => 'Nº', 'student' => 'Aluno'];
        $columns += isset($chosen['birth']) ? ['birth' => 'Nascimento', 'age' => 'Idade'] : [];
        $columns += isset($chosen['guardian']) ? ['guardian' => 'Responsável'] : [];
        $columns += isset($chosen['phone']) ? ['phone' => 'Telefones'] : [];
        $columns += isset($chosen['email']) ? ['email' => 'E-mail'] : [];
        $columns += isset($chosen['pickup']) ? ['pickup' => 'Autorizados a buscar'] : [];
        $columns += isset($chosen['address']) ? ['address' => 'Endereço'] : [];
        $columns += isset($chosen['blank']) ? ['blank' => 'Assinatura / anotação'] : [];

        $tables = $enrollments
            ->groupBy('classroom_id')
            ->sortBy(fn (Collection $group): string => $group->first()->classroom?->name ?? '')
            ->map(function (Collection $group) use ($columns): ReportTable {
                $classroom = $group->first()->classroom;
                $teachers = $classroom?->teachers->pluck('name')->implode(', ');

                return new ReportTable(
                    title: $classroom?->name ?? 'Sem turma',
                    columns: $columns,
                    rows: $group->values()->map(fn (Enrollment $enrollment, int $index): array => $this->row($enrollment, $index + 1))->all(),
                    formats: ['n' => ReportTable::NUMBER, 'age' => ReportTable::NUMBER],
                    description: $group->count().' aluno(s)'.($teachers ? ' · Professor(a): '.$teachers : ''),
                    sheet: 'Alunos',
                    groupLabel: 'Turma',
                    newPage: true,
                );
            })
            ->values()
            ->all();

        return new ReportDocument(
            title: 'Lista de alunos',
            subtitle: Support::subtitle([Support::yearLabel($filters['academic_year_id']), Support::classroomLabel($filters['classroom_id'])]),
            highlights: [
                ['label' => 'Turmas', 'value' => (string) count($tables)],
                ['label' => 'Alunos ativos', 'value' => (string) $enrollments->count()],
            ],
            tables: $tables,
            landscape: count($columns) > 6 || isset($chosen['pickup']) || isset($chosen['address']),
            emptyMessage: $tables ? null : 'Nenhum aluno com matrícula ativa nesta seleção.',
        );
    }

    /** @return array<string, mixed> */
    private function row(Enrollment $enrollment, int $number): array
    {
        $student = $enrollment->student;
        $customer = $student?->customer;
        $kinship = filled($student?->degree_of_kinship) ? ' ('.mb_strtolower((string) $student->degree_of_kinship).')' : '';
        $address = collect([
            trim(($customer?->address ?? '').($customer?->address_number ? ', '.$customer->address_number : '')),
            $customer?->address_complement,
            $customer?->neighborhood,
        ])->filter()->implode(' - ');

        return [
            'n' => $number,
            'student' => $student?->name,
            'birth' => $student?->date_of_birth?->format('d/m/Y'),
            'age' => $student?->date_of_birth?->age,
            'guardian' => $customer ? $customer->name.$kinship : null,
            'phone' => collect([$customer?->phone, $student?->phone_primary, $student?->phone_secondary])->filter()->unique()->implode(' / ') ?: null,
            'email' => $customer?->email,
            'pickup' => $student?->pickupAuthorizations
                ->map(fn (StudentPickupAuthorization $person): string => $person->name.' ('.$person->relationship.')')
                ->implode('; ') ?: null,
            'address' => $address ?: null,
            'blank' => '',
        ];
    }
}
