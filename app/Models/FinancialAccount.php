<?php

namespace App\Models;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\Finance\MovementDirection;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Onde o dinheiro fica: Caixa, Asaas, Cora, PagBank. O saldo é o inicial mais as movimentações. */
class FinancialAccount extends Model
{
    protected $guarded = [];

    protected $casts = [
        'kind' => FinancialAccountKind::class,
        'opening_balance' => 'decimal:2',
        'opening_date' => 'date',
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(FinancialMovement::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('name');
    }

    /** Saldo no fim do dia informado (hoje, se vazio). Movimentações antes do saldo inicial não contam. */
    public function balance(?CarbonInterface $on = null): float
    {
        $on ??= today();

        if ($on->lt($this->opening_date)) {
            return 0.0;
        }

        return round((float) $this->opening_balance + self::netOf(
            $this->movements()->whereDate('date', '>=', $this->opening_date)->whereDate('date', '<=', $on)
        ), 2);
    }

    /** Entradas com data futura (ex.: repasse da maquininha), ainda não disponíveis. */
    public function pendingIncoming(): float
    {
        return round((float) $this->movements()
            ->where('direction', MovementDirection::In)
            ->whereDate('date', '>', today())
            ->sum('amount'), 2);
    }

    public static function netOf(Builder|Relation $query): float
    {
        $sums = (clone $query)->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS total_out")
            ->first();

        return (float) $sums->total_in - (float) $sums->total_out;
    }

    public static function options(?int $include = null): array
    {
        return self::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->when($include, fn (Builder $query) => $query->orWhere('id', $include)))
            ->ordered()
            ->pluck('name', 'id')
            ->all();
    }

    public static function firstOfKind(FinancialAccountKind $kind): ?self
    {
        return self::query()->active()->where('kind', $kind)->ordered()->first();
    }
}
