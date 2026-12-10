<?php

namespace App\Console\Commands;

use App\Services\Events\EventContributions;
use Illuminate\Console\Command;

class CancelExpiredEventContributions extends Command
{
    protected $signature = 'events:cancel-expired';

    protected $description = 'Cancela as contribuições de eventos não pagas cujo prazo já passou (aqui e no Asaas)';

    public function handle(EventContributions $contributions): int
    {
        $canceled = $contributions->cancelExpired();
        $this->info("{$canceled} contribuição(ões) vencida(s) cancelada(s).");

        return self::SUCCESS;
    }
}
