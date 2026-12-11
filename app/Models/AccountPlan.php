<?php

namespace App\Models;

use App\Enums\Finance\AccountPlanType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Categoria do plano de contas, em dois níveis (ex.: Pessoal › Salários). */
class AccountPlan extends Model
{
    protected $guarded = [];

    protected $casts = [
        'type' => AccountPlanType::class,
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function fullName(): string
    {
        return $this->parent ? $this->parent->name.' › '.$this->name : $this->name;
    }

    public static function idForKey(string $key): ?int
    {
        return self::query()->where('key', $key)->value('id');
    }

    /**
     * Opções agrupadas pelo grupo (nível 1). Grupo sem subcategorias aparece como opção própria.
     *
     * @return array<string, array<int, string>>
     */
    public static function groupedOptions(?AccountPlanType $type = null, ?int $include = null): array
    {
        $plans = self::query()
            ->where(fn (Builder $query) => $query->where('is_active', true)->when($include, fn (Builder $query) => $query->orWhere('id', $include)))
            ->when($type, fn (Builder $query) => $query->where('type', $type))
            ->orderBy('sort')->orderBy('name')
            ->get();

        $options = [];
        foreach ($plans->whereNull('parent_id') as $parent) {
            $children = $plans->where('parent_id', $parent->id);
            $options[$parent->name] = $children->isEmpty()
                ? [$parent->id => $parent->name]
                : $children->pluck('name', 'id')->all();
        }

        // Subcategoria ativa de um grupo inativo continua escolhível
        foreach ($plans->whereNotNull('parent_id')->whereNotIn('parent_id', $plans->pluck('id')) as $orphan) {
            $options['Outras'][$orphan->id] = $orphan->name;
        }

        return $options;
    }
}
