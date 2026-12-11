<?php

namespace App\Models;

use App\Enums\Finance\BillSituation;
use App\Enums\Finance\BillStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Storage;

/** Conta a pagar. A baixa grava a saída de dinheiro em financial_movements. */
class Bill extends Model
{
    public const DISK = 'local';

    public const DIRECTORY = 'bills';

    protected $guarded = [];

    protected $casts = [
        'competence' => 'date',
        'due_date' => 'date',
        'paid_on' => 'date',
        'amount' => 'decimal:2',
        'interest' => 'decimal:2',
        'discount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'status' => BillStatus::class,
    ];

    protected static function booted(): void
    {
        static::deleting(function (Bill $bill): void {
            $bill->movement?->delete();
        });

        static::deleted(function (Bill $bill): void {
            foreach (array_filter([$bill->attachment_path, $bill->receipt_path]) as $path) {
                Storage::disk(self::DISK)->delete($path);
            }
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AccountPlan::class, 'account_plan_id');
    }

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(BillRecurrence::class, 'bill_recurrence_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movement(): MorphOne
    {
        return $this->morphOne(FinancialMovement::class, 'source');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', BillStatus::Open);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereDate('due_date', '<', today());
    }

    public function scopeDueBetween(Builder $query, \DateTimeInterface $from, \DateTimeInterface $to): Builder
    {
        return $query->open()->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to);
    }

    /** Filtro da tela pela situação mostrada (vencida, vence hoje, a vencer, paga, cancelada). */
    public function scopeInSituation(Builder $query, BillSituation $situation): Builder
    {
        return match ($situation) {
            BillSituation::Overdue => $query->overdue(),
            BillSituation::DueToday => $query->open()->whereDate('due_date', today()),
            BillSituation::Upcoming => $query->open()->whereDate('due_date', '>', today()),
            BillSituation::Paid => $query->where('status', BillStatus::Paid),
            BillSituation::Canceled => $query->where('status', BillStatus::Canceled),
        };
    }

    public function situation(): BillSituation
    {
        return match (true) {
            $this->status === BillStatus::Paid => BillSituation::Paid,
            $this->status === BillStatus::Canceled => BillSituation::Canceled,
            $this->due_date->isToday() => BillSituation::DueToday,
            $this->due_date->isPast() => BillSituation::Overdue,
            default => BillSituation::Upcoming,
        };
    }

    public function isOpen(): bool
    {
        return $this->status === BillStatus::Open;
    }

    public function installmentLabel(): ?string
    {
        return $this->installment_count > 1 ? "{$this->installment_number}/{$this->installment_count}" : null;
    }

    public function titleLabel(): string
    {
        $installment = $this->installmentLabel();

        return $this->description.($installment ? " ({$installment})" : '');
    }
}
