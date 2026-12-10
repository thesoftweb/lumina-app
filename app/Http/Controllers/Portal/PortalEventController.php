<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\Events\EventContributions;
use App\Services\Portal\PortalPix;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Evento com contribuição no portal: uma linha e um pagamento por filho. */
class PortalEventController extends Controller
{
    public function show(Request $request, Event $event)
    {
        $customer = $this->customer($request);
        $this->authorizeEvent($customer, $event);

        $participants = $event->participants()->with('invoice.payments')->get()->keyBy('enrollment_id');

        $children = $event->eligibleEnrollments()
            ->whereIn('student_id', $customer->students()->select('id'))
            ->with(['student', 'classroom'])
            ->get()
            ->sortBy('student.name')
            ->map(fn (Enrollment $enrollment): array => [
                'enrollment' => $enrollment,
                'participant' => $participant = $participants->get($enrollment->id),
                'state' => $participant?->state() ?? EventParticipant::NOT_STARTED,
            ])
            ->values();

        return view('portal.events.show', [
            'event' => $event,
            'children' => $children,
            'pendingIds' => $children->pluck('participant.invoice_id')->filter()->values(),
        ]);
    }

    /** Gera (ou reabre) a cobrança da contribuição de um filho e devolve o PIX. */
    public function pay(Request $request, Event $event, Enrollment $enrollment, EventContributions $contributions, PortalPix $pix): JsonResponse
    {
        $customer = $this->customer($request);
        $this->authorizeEvent($customer, $event);

        if ((int) $enrollment->student?->customer_id !== (int) $customer->id) {
            return response()->json(['success' => false, 'message' => 'Aluno não encontrado.'], 404);
        }

        try {
            $invoice = $contributions->invoiceFor($event, $enrollment);
        } catch (ValidationException $exception) {
            return response()->json(['success' => false, 'message' => collect($exception->errors())->flatten()->first()], 422);
        }

        return $pix->respond($invoice);
    }

    /** Evento de outra turma (ou encerrado) responde como inexistente. */
    private function authorizeEvent(Customer $customer, Event $event): void
    {
        abort_unless(
            Event::query()->visibleForClassrooms(PortalController::activeClassroomIds($customer))->whereKey($event->id)->exists(),
            404,
        );
    }

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('portalCustomer');
    }
}
