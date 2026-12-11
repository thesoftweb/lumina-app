<?php

namespace App\Models;

use App\Enums\Finance\SupplierKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Favorecido das contas a pagar: fornecedor, funcionário ou órgão público. */
class Supplier extends Model
{
    protected $guarded = [];

    protected $casts = [
        'kind' => SupplierKind::class,
    ];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function recurrences(): HasMany
    {
        return $this->hasMany(BillRecurrence::class);
    }
}
