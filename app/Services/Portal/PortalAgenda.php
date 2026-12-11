<?php

namespace App\Services\Portal;

use App\Http\Controllers\Portal\PortalController;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Schedule;
use App\Services\AgendaService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Comunicados e eventos das turmas da família, numa linha do tempo só. */
class PortalAgenda
{
    /** Comunicado publicado há menos de tantos dias ganha o selo "Novo". */
    public const NEW_DAYS = 7;

    public function __construct(private AgendaService $agendas) {}

    /**
     * @return Collection<int, array{kind: string, id: int, title: string, date: CarbonInterface, url: string, isNew: bool, amount: ?float}>
     */
    public function items(Customer $customer): Collection
    {
        $classroomIds = PortalController::activeClassroomIds($customer);

        $schedules = $this->agendas->getStudentAgendasForClassrooms($classroomIds)
            ->map(fn (Schedule $schedule): array => [
                'kind' => 'schedule',
                'id' => $schedule->id,
                'title' => $schedule->title,
                'date' => $schedule->date,
                'url' => route('portal.agendas.show', $schedule->id),
                'isNew' => $schedule->created_at?->gt(now()->subDays(self::NEW_DAYS)) ?? false,
                'amount' => null,
            ]);

        $events = Event::query()->visibleForClassrooms($classroomIds)->get()
            ->filter(fn (Event $event): bool => $event->agendaDate() !== null)
            ->map(fn (Event $event): array => [
                'kind' => 'event',
                'id' => $event->id,
                'title' => $event->name,
                'date' => $event->agendaDate(),
                'url' => route('portal.events.show', $event),
                'isNew' => $event->created_at?->gt(now()->subDays(self::NEW_DAYS)) ?? false,
                'amount' => (float) $event->amount,
            ]);

        return $schedules->concat($events)->values();
    }

    /** Próximos (do mais perto ao mais longe) e anteriores (do mais recente ao mais antigo). */
    public function split(Collection $items): array
    {
        $today = today();

        return [
            'upcoming' => $items->filter(fn (array $item): bool => $item['date']->gte($today))->sortBy(fn (array $item) => $item['date']->getTimestamp())->values(),
            'past' => $items->filter(fn (array $item): bool => $item['date']->lt($today))->sortByDesc(fn (array $item) => $item['date']->getTimestamp())->values(),
        ];
    }
}
