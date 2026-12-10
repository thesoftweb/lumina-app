<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Celular ou e-mail novo informado pela família no portal. Só vale depois que a secretaria aplica. */
class ContactUpdateRequest extends Model
{
    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const DISCARDED = 'discarded';

    protected $guarded = [];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    /** Grava no cadastro só o que a família informou e encerra o pedido. */
    public function apply(?User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->customer->update(array_filter([
                'phone' => $this->phone,
                'email' => $this->email,
            ], 'filled'));

            $this->close(self::APPLIED, $user);
        });
    }

    public function discard(?User $user): void
    {
        $this->close(self::DISCARDED, $user);
    }

    private function close(string $status, ?User $user): void
    {
        $this->update(['status' => $status, 'reviewed_by' => $user?->getKey(), 'reviewed_at' => now()]);
    }
}
