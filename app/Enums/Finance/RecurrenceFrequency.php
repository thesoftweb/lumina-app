<?php

namespace App\Enums\Finance;

use Filament\Support\Contracts\HasLabel;

enum RecurrenceFrequency: string implements HasLabel
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function getLabel(): string
    {
        return match ($this) {
            self::Monthly => 'Todo mês',
            self::Yearly => 'Uma vez por ano',
        };
    }
}
