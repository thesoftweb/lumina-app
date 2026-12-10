<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Contribuição de um aluno (matrícula) num evento. A situação segue a fatura: paga pelo portal, pelo
 * webhook do Asaas ou recebida em dinheiro na secretaria, é sempre a fatura que diz se foi paga.
 */
class EventParticipant extends Model
{
    public const PAID = 'paid';

    public const PENDING = 'pending';

    public const NOT_STARTED = 'not_started';

    public const STATE_LABELS = [
        self::PAID => 'Pago',
        self::PENDING => 'Aguardando pagamento',
        self::NOT_STARTED => 'Não iniciou',
    ];

    protected $fillable = [
        'event_id',
        'customer_id',
        'enrollment_id',
        'invoice_id',
        'status',
        'paid_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isPaid(): bool
    {
        return $this->state() === self::PAID;
    }

    /** paid, pending (cobrança gerada e em aberto) ou not_started (sem cobrança, ou cobrança cancelada). */
    public function state(): string
    {
        return match ($this->invoice?->status) {
            InvoiceStatus::Paid => self::PAID,
            InvoiceStatus::Open, InvoiceStatus::Partial, InvoiceStatus::Overdue => self::PENDING,
            default => self::NOT_STARTED,
        };
    }

    /** Data do pagamento: a do último recebimento da fatura. */
    public function paidOn()
    {
        return $this->isPaid() ? ($this->invoice->payments->max('payment_date') ?? $this->paid_at) : null;
    }
}
