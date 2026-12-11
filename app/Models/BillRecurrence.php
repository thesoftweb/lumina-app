<?php

namespace App\Models;

use App\Enums\Finance\RecurrenceFrequency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conta fixa (aluguel, salário, internet): modelo que gera as contas a pagar dos próximos meses. */
class BillRecurrence extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'frequency' => RecurrenceFrequency::class,
        'starts_on' => 'date',
        'ends_on' => 'date',
        'generated_until' => 'date',
        'is_active' => 'boolean',
        'due_day' => 'integer',
        'due_month' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (BillRecurrence $recurrence): void {
            if ($recurrence->frequency === RecurrenceFrequency::Monthly) {
                $recurrence->due_month = null;
            }
        });

        // Contas em aberto que ainda vão vencer saem junto; pagas e vencidas ficam como histórico
        static::deleting(function (BillRecurrence $recurrence): void {
            $recurrence->bills()->open()->whereDate('due_date', '>=', today())->get()->each->delete();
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

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function scheduleLabel(): string
    {
        if ($this->frequency === RecurrenceFrequency::Yearly) {
            $month = now()->setDate(2000, (int) $this->due_month, 1)->locale('pt_BR')->translatedFormat('F');

            return "Todo dia {$this->due_day} de {$month}";
        }

        return "Todo dia {$this->due_day}";
    }
}
