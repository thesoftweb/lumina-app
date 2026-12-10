<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipo dos valores padrão do ano: o que a família costuma perguntar além da mensalidade. */
enum SchoolItemKind: string implements HasLabel
{
    case EnrollmentFee = 'enrollment_fee';
    case Book = 'book';
    case Uniform = 'uniform';
    case Material = 'material';
    case Fee = 'fee';

    public function getLabel(): string
    {
        return match ($this) {
            self::EnrollmentFee => 'Taxa de matrícula',
            self::Book => 'Livros',
            self::Uniform => 'Fardamento',
            self::Material => 'Material',
            self::Fee => 'Taxa',
        };
    }
}
