<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Assuntos da base de conhecimento da secretaria. */
enum KnowledgeCategory: string implements HasLabel
{
    case Enrollment = 'enrollment';
    case Financial = 'financial';
    case Routine = 'routine';
    case Pedagogical = 'pedagogical';
    case Documents = 'documents';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Enrollment => 'Matrícula e rematrícula',
            self::Financial => 'Financeiro',
            self::Routine => 'Rotina escolar',
            self::Pedagogical => 'Pedagógico',
            self::Documents => 'Documentos',
            self::Other => 'Outros',
        };
    }
}
