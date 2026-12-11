<?php

namespace App\Console\Commands;

use App\Services\Finance\Recurrences;
use Illuminate\Console\Command;

class GenerateRecurringBills extends Command
{
    protected $signature = 'finance:generate-recurring';

    protected $description = 'Gera as contas a pagar das contas fixas até o fim do 3º mês à frente';

    public function handle(Recurrences $recurrences): int
    {
        $created = $recurrences->generate();
        $this->info("Contas criadas: {$created}");

        return self::SUCCESS;
    }
}
