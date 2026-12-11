<?php

namespace App\Console\Commands;

use App\Services\Finance\InvoicePaymentLedger;
use Illuminate\Console\Command;

class SyncInvoicePaymentsToCash extends Command
{
    protected $signature = 'finance:sync-invoice-payments';

    protected $description = 'Lança no caixa as baixas de faturas que ainda não têm entrada nas contas financeiras';

    public function handle(InvoicePaymentLedger $ledger): int
    {
        $count = $ledger->syncMissing();
        $this->info("Recebimentos lançados no caixa: {$count}");

        return self::SUCCESS;
    }
}
