<?php

namespace App\Enums\Finance;

use Filament\Support\Contracts\HasLabel;

enum FinancialAccountKind: string implements HasLabel
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Gateway = 'gateway';
    case CardMachine = 'card_machine';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'Caixa físico (dinheiro)',
            self::Bank => 'Banco',
            self::Gateway => 'Cobrança online (Asaas)',
            self::CardMachine => 'Maquininha de cartão',
        };
    }
}
