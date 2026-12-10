<?php

namespace App\Models;

use App\Enums\KnowledgeCategory;
use Illuminate\Database\Eloquent\Model;

/** Pergunta frequente com a resposta da secretaria, usada pelo assistente do WhatsApp. */
class KnowledgeItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'category' => KnowledgeCategory::class,
        'level_ids' => 'array',
        'valid_until' => 'date',
        'is_active' => 'boolean',
    ];

    /** Ativos e dentro da validade: o que o assistente pode usar hoje. */
    public function scopeCurrent($query)
    {
        return $query->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()));
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
