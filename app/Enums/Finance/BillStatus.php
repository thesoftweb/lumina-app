<?php

namespace App\Enums\Finance;

enum BillStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Canceled = 'canceled';
}
