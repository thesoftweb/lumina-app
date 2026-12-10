<?php

namespace App\Models;

use App\Enums\SchoolItemKind;
use App\Models\Concerns\AppliesToClassroom;
use Illuminate\Database\Eloquent\Model;

/** Valor padrão do ano letivo: kit de livros, peça do fardamento, material ou taxa. Só informativo. */
class SchoolItem extends Model
{
    use AppliesToClassroom;

    protected $guarded = [];

    protected $casts = [
        'kind' => SchoolItemKind::class,
        'amount' => 'decimal:2',
        'sizes' => 'array',
        'required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn ($query) => $query->orderBy('sort_order')->orderBy('name'));
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function level()
    {
        return $this->belongsTo(Level::class);
    }
}
