<?php

namespace App\Reports;

use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\Events\EventContributions;
use Illuminate\Support\Collection;

/**
 * Contribuições de eventos e festas.
 * - Sem evento escolhido: resumo de todos os eventos do ano e, com uma turma, quem contribuiu em cada evento.
 * - Com um evento: resumo por turma e a lista de cada turma (uma por folha na impressão).
 * A contribuição é opcional: quem não contribuiu não está em débito.
 */
class EventContributionsReport extends Report
{
    public function __construct(private EventContributions $contributions) {}

    public static function key(): string
    {
        return 'contribuicoes-de-eventos';
    }

    public function defaults(): array
    {
        return ['year' => (int) now()->year, 'event_id' => null, 'classroom_id' => null];
    }

    public function filename(array $filters): string
    {
        $event = filled($filters['event_id']) ? Event::query()->find($filters['event_id']) : null;

        return 'contribuicoes-'.($event ? str($event->name)->slug() : $filters['year']);
    }

    /** @return Collection<int, Event> eventos do ano (pela data do evento ou, sem ela, pelo prazo), sem os cancelados */
    public static function eventsOf(mixed $year): Collection
    {
        return Event::query()->where('status', '!=', 'canceled')->with('classrooms')->get()
            ->filter(fn (Event $event): bool => (int) ($event->agendaDate() ?? $event->created_at)->year === (int) $year)
            ->sortBy(fn (Event $event) => $event->agendaDate() ?? $event->created_at)
            ->values();
    }

    /** @return array<int, string> */
    public static function eventOptions(mixed $year): array
    {
        return self::eventsOf($year)->mapWithKeys(fn (Event $event): array => [$event->id => $event->name])->all();
    }

    /** @return array<int, string> */
    public static function classroomOptions(mixed $year, mixed $eventId): array
    {
        if (filled($eventId) && $event = Event::query()->find($eventId)) {
            return $event->classrooms()->pluck('classrooms.name', 'classrooms.id')->all();
        }

        return self::eventsOf($year)->toBase()->flatMap->classrooms->unique('id')->sortBy('name')->pluck('name', 'id')->all();
    }

    public function build(array $filters): ReportDocument
    {
        $event = filled($filters['event_id']) ? Event::query()->find($filters['event_id']) : null;

        return $event ? $this->forEvent($event, $filters) : $this->forYear($filters);
    }

    private function forYear(array $filters): ReportDocument
    {
        $classroomId = filled($filters['classroom_id']) ? (int) $filters['classroom_id'] : null;
        $events = self::eventsOf($filters['year'])
            ->when($classroomId, fn (Collection $events) => $events->filter(fn (Event $event): bool => $event->classrooms->contains('id', $classroomId)))
            ->values();
        $rosters = $events->mapWithKeys(fn (Event $event): array => [$event->id => $this->roster($event, $classroomId)]);

        $rows = $events->map(fn (Event $event): array => [
            'event' => $event->name,
            'date' => $event->agendaDate()?->format('d/m/Y'),
            'amount' => (float) $event->amount,
            ...$this->totals($rosters[$event->id]),
        ]);

        $tables = [new ReportTable(
            title: 'Eventos de '.$filters['year'],
            columns: ['event' => 'Evento', 'date' => 'Data', 'amount' => 'Valor', 'students' => 'Alunos', 'paid' => 'Contribuíram', 'rate' => 'Adesão', 'collected' => 'Arrecadado', 'pending' => 'Aguardando'],
            rows: $rows->all(),
            formats: ['amount' => ReportTable::MONEY, 'students' => ReportTable::NUMBER, 'paid' => ReportTable::NUMBER, 'rate' => ReportTable::PERCENT, 'collected' => ReportTable::MONEY, 'pending' => ReportTable::NUMBER],
            totals: ['event' => 'Total', 'paid' => $rows->sum('paid'), 'collected' => round($rows->sum('collected'), 2), 'pending' => $rows->sum('pending')],
            sheet: 'Eventos',
            empty: 'Nenhum evento neste ano.',
        )];

        if ($classroomId && $events->isNotEmpty()) {
            $tables[] = $this->matrix($events, $rosters, Classroom::query()->find($classroomId));
        }

        $students = $rows->sum('students');

        return new ReportDocument(
            title: 'Contribuições de eventos',
            subtitle: Support::subtitle([(string) $filters['year'], Support::classroomLabel($classroomId)]),
            highlights: [
                ['label' => 'Eventos', 'value' => (string) $events->count()],
                ['label' => 'Arrecadado', 'value' => Support::money(round($rows->sum('collected'), 2))],
                ['label' => 'Adesão geral', 'value' => Support::percent($students > 0 ? $rows->sum('paid') / $students : null), 'hint' => 'Contribuições pagas ÷ alunos que podiam contribuir'],
            ],
            tables: $tables,
            landscape: $classroomId !== null && $events->count() > 4,
            note: $classroomId ? null : 'Escolha uma turma para ver quem contribuiu em cada evento, ou um evento para a lista por turma.',
        );
    }

    private function forEvent(Event $event, array $filters): ReportDocument
    {
        $classroomId = filled($filters['classroom_id']) ? (int) $filters['classroom_id'] : null;
        $roster = $this->roster($event, $classroomId);
        $byClassroom = $roster->groupBy(fn (array $row): string => $row['enrollment']->classroom?->name ?? 'Sem turma')->sortKeys();

        $summary = $byClassroom->map(fn (Collection $rows, string $classroom): array => ['classroom' => $classroom, ...$this->totals($rows)])->values();
        $totals = $this->totals($roster);

        $tables = [new ReportTable(
            title: 'Resumo por turma',
            columns: ['classroom' => 'Turma', 'students' => 'Alunos', 'paid' => 'Contribuíram', 'rate' => 'Adesão', 'collected' => 'Arrecadado', 'pending' => 'Aguardando'],
            rows: $summary->all(),
            formats: ['students' => ReportTable::NUMBER, 'paid' => ReportTable::NUMBER, 'rate' => ReportTable::PERCENT, 'collected' => ReportTable::MONEY, 'pending' => ReportTable::NUMBER],
            totals: ['classroom' => 'Total', ...$totals],
            sheet: 'Resumo',
        )];

        foreach ($byClassroom as $classroom => $rows) {
            $tables[] = new ReportTable(
                title: $classroom,
                columns: ['n' => 'Nº', 'student' => 'Aluno', 'guardian' => 'Responsável', 'phone' => 'Telefone', 'state' => 'Contribuição', 'paid_on' => 'Pago em', 'method' => 'Forma'],
                rows: $rows->values()->map(fn (array $row, int $index): array => $this->studentRow($row, $index + 1))->all(),
                formats: ['n' => ReportTable::NUMBER],
                description: $this->totals($rows)['paid'].' de '.$rows->count().' contribuíram',
                sheet: 'Lista',
                groupLabel: 'Turma',
                newPage: true,
            );
        }

        return new ReportDocument(
            title: 'Contribuições: '.$event->name,
            subtitle: Support::subtitle([
                $event->agendaDate()?->format('d/m/Y'),
                'Valor '.Support::money((float) $event->amount),
                Support::classroomLabel($classroomId),
            ]),
            highlights: [
                ['label' => 'Alunos', 'value' => (string) $totals['students']],
                ['label' => 'Contribuíram', 'value' => $totals['paid'].' ('.Support::percent($totals['rate']).')'],
                ['label' => 'Arrecadado', 'value' => Support::money($totals['collected'])],
                ['label' => 'Aguardando pagamento', 'value' => (string) $totals['pending']],
            ],
            tables: $tables,
            note: 'A contribuição é opcional: quem não contribuiu não está em débito.',
            emptyMessage: $roster->isEmpty() ? 'Nenhum aluno ativo nas turmas deste evento.' : null,
        );
    }

    /**
     * @param  Collection<int, Event>  $events
     * @param  Collection<int, Collection>  $rosters
     */
    private function matrix(Collection $events, Collection $rosters, ?Classroom $classroom): ReportTable
    {
        $columns = ['student' => 'Aluno'];
        foreach ($events as $event) {
            $columns['e'.$event->id] = $event->name;
        }
        $columns['total'] = 'Total pago';

        $students = [];
        foreach ($events as $event) {
            foreach ($rosters[$event->id] as $row) {
                $enrollment = $row['enrollment'];
                $students[$enrollment->id] ??= ['student' => $enrollment->student?->name, 'total' => 0.0];
                $students[$enrollment->id]['e'.$event->id] = match ($row['state']) {
                    EventParticipant::PAID => 'Pago',
                    EventParticipant::PENDING => 'Aguardando',
                    default => '—',
                };
                $students[$enrollment->id]['total'] += $this->paidAmount($row);
            }
        }

        $rows = collect($students)->sortBy(fn (array $row): string => mb_strtolower($row['student'] ?? ''))->values();

        return new ReportTable(
            title: 'Por aluno: '.($classroom?->name ?? 'turma'),
            columns: $columns,
            rows: $rows->all(),
            formats: ['total' => ReportTable::MONEY],
            totals: ['student' => 'Total', 'total' => round($rows->sum('total'), 2)],
            sheet: 'Por aluno',
            empty: 'Nenhum aluno ativo nesta turma.',
        );
    }

    /** @return Collection<int, array{enrollment: Enrollment, participant: ?EventParticipant, state: string}> */
    private function roster(Event $event, ?int $classroomId): Collection
    {
        return $this->contributions->roster($event)
            ->when($classroomId, fn (Collection $rows) => $rows->filter(fn (array $row): bool => (int) $row['enrollment']->classroom_id === $classroomId))
            ->values();
    }

    /** @return array{students: int, paid: int, rate: float|null, collected: float, pending: int} */
    private function totals(Collection $rows): array
    {
        $paid = $rows->where('state', EventParticipant::PAID);

        return [
            'students' => $rows->count(),
            'paid' => $paid->count(),
            'rate' => $rows->isEmpty() ? null : round($paid->count() / $rows->count(), 4),
            'collected' => round($paid->sum(fn (array $row): float => $this->paidAmount($row)), 2),
            'pending' => $rows->where('state', EventParticipant::PENDING)->count(),
        ];
    }

    private function paidAmount(array $row): float
    {
        return $row['state'] === EventParticipant::PAID ? (float) $row['participant']->invoice?->payments->sum('amount') : 0.0;
    }

    /** @return array<string, mixed> */
    private function studentRow(array $row, int $number): array
    {
        $student = $row['enrollment']->student;
        $participant = $row['participant'];
        $paid = $row['state'] === EventParticipant::PAID;

        return [
            'n' => $number,
            'student' => $student?->name,
            'guardian' => $student?->customer?->name,
            'phone' => $student?->customer?->phone,
            'state' => EventParticipant::STATE_LABELS[$row['state']],
            'paid_on' => $paid ? $participant->paidOn()?->format('d/m/Y') : null,
            'method' => $paid ? $participant->invoice?->payments->sortByDesc('payment_date')->first()?->payment_method?->getLabel() : null,
        ];
    }
}
