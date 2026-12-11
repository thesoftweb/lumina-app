<?php

namespace App\Enums\Finance;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SupplierKind: string implements HasColor, HasLabel
{
    case Supplier = 'supplier';
    case Employee = 'employee';
    case Government = 'government';

    public function getLabel(): string
    {
        return match ($this) {
            self::Supplier => 'Fornecedor',
            self::Employee => 'Funcionário',
            self::Government => 'Órgão público',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Supplier => 'gray',
            self::Employee => 'info',
            self::Government => 'warning',
        };
    }
}
