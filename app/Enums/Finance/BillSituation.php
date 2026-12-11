<?php

namespace App\Enums\Finance;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Situação mostrada na tela: a vencida e a "vence hoje" saem da data, não ficam gravadas. */
enum BillSituation: string implements HasColor, HasLabel
{
    case Overdue = 'overdue';
    case DueToday = 'due_today';
    case Upcoming = 'upcoming';
    case Paid = 'paid';
    case Canceled = 'canceled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Overdue => 'Vencida',
            self::DueToday => 'Vence hoje',
            self::Upcoming => 'A vencer',
            self::Paid => 'Paga',
            self::Canceled => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Overdue => 'danger',
            self::DueToday => 'warning',
            self::Upcoming => 'info',
            self::Paid => 'success',
            self::Canceled => 'gray',
        };
    }
}
