<?php

namespace App\Models;

use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Entrada ou saída real de dinheiro numa conta. Valor sempre positivo; o sentido diz se soma ou subtrai. */
class FinancialMovement extends Model
{
    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
        'direction' => MovementDirection::class,
        'kind' => MovementKind::class,
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AccountPlan::class, 'account_plan_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signedAmount(): float
    {
        return $this->direction->sign() * (float) $this->amount;
    }
}
