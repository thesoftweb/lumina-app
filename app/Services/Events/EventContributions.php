<?php

namespace App\Services\Events;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentType;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\Asaas\ChargeOperations;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Contribuições de eventos, uma por aluno. A fatura (tipo "evento") é criada só quando a família decide
 * pagar, ou quando a secretaria recebe em dinheiro; a contribuição é opcional e não vira dívida: fatura
 * não paga até o prazo é cancelada.
 */
class EventContributions
{
    public function __construct(private ChargeOperations $operations) {}

    /**
     * Fatura da contribuição do aluno: a que já está em aberto ou uma nova. A secretaria pode receber
     * mesmo depois do prazo ($afterDeadline); a família, não.
     */
    public function invoiceFor(Event $event, Enrollment $enrollment, bool $afterDeadline = false): Invoice
    {
        if ($event->status !== 'active' && ! ($afterDeadline && $event->status === 'closed')) {
            throw ValidationException::withMessages(['event' => 'Este evento não está recebendo contribuições.']);
        }

        if (! $afterDeadline && ! $event->acceptsPayments()) {
            throw ValidationException::withMessages(['event' => 'O prazo para contribuir com este evento terminou.']);
        }

        if (! $event->isEligible($enrollment)) {
            throw ValidationException::withMessages(['enrollment' => 'Este aluno não participa deste evento.']);
        }

        return DB::transaction(function () use ($event, $enrollment): Invoice {
            $enrollment->loadMissing('student');

            $participant = EventParticipant::query()->lockForUpdate()->firstOrCreate(
                ['event_id' => $event->id, 'enrollment_id' => $enrollment->id],
                ['customer_id' => $enrollment->student->customer_id, 'status' => EventParticipant::PENDING],
            );

            if ($participant->isPaid()) {
                throw ValidationException::withMessages(['event' => 'A contribuição deste aluno já foi paga.']);
            }

            if ($participant->state() === EventParticipant::PENDING) {
                return $participant->invoice;
            }

            // Sem fatura, ou a anterior foi cancelada: começa uma nova
            $amount = (float) $event->amount;
            $invoice = Invoice::create([
                'company_id' => $event->company_id,
                'customer_id' => $enrollment->student->customer_id,
                'enrollment_id' => $enrollment->id,
                'number' => self::nextNumber(),
                'reference' => $event->name,
                'issue_date' => today()->toDateString(),
                'due_date' => ($event->due_date ?? today())->toDateString(),
                'amount' => $amount,
                'original_amount' => $amount,
                'final_amount' => $amount,
                'balance' => $amount,
                'status' => InvoiceStatus::Open->value,
                'billing_type' => InvoiceType::EVENT->value,
                'notes' => "Contribuição: {$event->name} - {$enrollment->student->name}",
            ]);

            $participant->update(['invoice_id' => $invoice->id, 'status' => EventParticipant::PENDING, 'paid_at' => null]);

            return $invoice;
        });
    }

    /** Contribuição recebida na secretaria (dinheiro, PIX direto etc.). */
    public function receive(Event $event, Enrollment $enrollment, PaymentType $method, CarbonInterface $date, ?string $notes = null): InvoicePayment
    {
        $invoice = $this->invoiceFor($event, $enrollment, afterDeadline: true);

        return $this->operations->receive(
            invoice: $invoice,
            amount: (float) $invoice->balance,
            method: $method,
            date: $date,
            notes: $notes,
        );
    }

    /**
     * Cancela as faturas de contribuição não pagas cujo prazo já passou, aqui e no Asaas: a contribuição
     * é opcional e não pode virar dívida nem aparecer como vencida.
     *
     * @return int quantas faturas foram canceladas
     */
    public function cancelExpired(): int
    {
        $canceled = 0;

        Invoice::query()
            ->where('billing_type', InvoiceType::EVENT->value)
            ->whereIn('status', [InvoiceStatus::Open->value, InvoiceStatus::Overdue->value])
            ->whereDate('due_date', '<', today())
            ->whereNotExists(fn ($query) => $query->from('invoice_payments')->whereColumn('invoice_payments.invoice_id', 'invoices.id'))
            ->whereIn('id', EventParticipant::query()->whereNotNull('invoice_id')->select('invoice_id'))
            ->each(function (Invoice $invoice) use (&$canceled): void {
                try {
                    $this->operations->cancel($invoice, 'Contribuição de evento não paga até o prazo.');
                    $canceled++;
                } catch (\Throwable $exception) {
                    Log::warning('Eventos: não foi possível cancelar a contribuição vencida', ['invoice_id' => $invoice->id, 'error' => $exception->getMessage()]);
                }
            });

        return $canceled;
    }

    /**
     * Situação de cada aluno que pode contribuir.
     *
     * @return Collection<int, array{enrollment: Enrollment, participant: ?EventParticipant, state: string}>
     */
    public function roster(Event $event): Collection
    {
        $participants = $event->participants()->with('invoice.payments')->get()->keyBy('enrollment_id');

        return $event->eligibleEnrollments()->with(['student.customer', 'classroom'])->get()
            ->map(fn (Enrollment $enrollment): array => [
                'enrollment' => $enrollment,
                'participant' => $participant = $participants->get($enrollment->id),
                'state' => $participant?->state() ?? EventParticipant::NOT_STARTED,
            ])
            ->sortBy(fn (array $row): string => ($row['enrollment']->classroom?->name ?? '').' '.$row['enrollment']->student?->name)
            ->values();
    }

    /** @return array{eligible: int, paid: int, pending: int, collected: float} */
    public function summary(Event $event): array
    {
        $participants = $event->participants()->with('invoice.payments')->get();
        $paid = $participants->filter->isPaid();

        return [
            'eligible' => $event->eligibleEnrollments()->count(),
            'paid' => $paid->count(),
            'pending' => $participants->filter(fn (EventParticipant $participant): bool => $participant->state() === EventParticipant::PENDING)->count(),
            'collected' => (float) $paid->sum(fn (EventParticipant $participant): float => (float) $participant->invoice->payments->sum('amount')),
        ];
    }

    private static function nextNumber(): string
    {
        $last = Invoice::query()->latest('id')->value('number');

        return str_pad((string) ((int) $last + 1), 6, '0', STR_PAD_LEFT);
    }
}
