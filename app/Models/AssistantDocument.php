<?php

namespace App\Models;

use App\Models\Concerns\AppliesToClassroom;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Arquivo que a escola envia às famílias: lista de material, calendário, manual. Fica em disco privado e
 * só sai por rota autenticada. Os marcados "no kit" acompanham o guia do aluno na matrícula.
 */
class AssistantDocument extends Model
{
    use AppliesToClassroom;

    public const DISK = 'local';

    public const DIRECTORY = 'assistant-documents';

    protected $guarded = [];

    protected $casts = [
        'include_in_kit' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('ordered', fn ($query) => $query->orderBy('sort_order')->orderBy('title'));

        // Trocar ou excluir o documento apaga o arquivo antigo do disco
        static::updated(function (AssistantDocument $document): void {
            if ($document->wasChanged('file_path') && ($previous = $document->getOriginal('file_path'))) {
                Storage::disk(self::DISK)->delete($previous);
            }
        });

        static::deleted(fn (AssistantDocument $document) => Storage::disk(self::DISK)->delete($document->file_path));
    }

    public function downloadName(): string
    {
        $extension = pathinfo((string) ($this->file_name ?: $this->file_path), PATHINFO_EXTENSION);

        return str($this->title)->slug().($extension ? '.'.strtolower($extension) : '');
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
