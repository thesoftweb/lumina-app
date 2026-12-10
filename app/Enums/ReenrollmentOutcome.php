<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Como ficou a conversa sobre a rematrícula. A situação do aluno é a do último contato. */
enum ReenrollmentOutcome: string implements HasColor, HasLabel
{
    case NoAnswer = 'no_answer';
    case Talking = 'talking';
    case Wants = 'wants';
    case Declined = 'declined';

    public function getLabel(): string
    {
        return match ($this) {
            self::NoAnswer => 'Não respondeu',
            self::Talking => 'Em conversa',
            self::Wants => 'Quer rematricular',
            self::Declined => 'Não vai continuar',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NoAnswer => 'gray',
            self::Talking => 'info',
            self::Wants => 'success',
            self::Declined => 'danger',
        };
    }
}
