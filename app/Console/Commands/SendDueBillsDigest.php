<?php

namespace App\Console\Commands;

use App\Filament\Resources\Bills\BillResource;
use App\Mail\DueBillsDigest;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendDueBillsDigest extends Command
{
    protected $signature = 'finance:due-bills-digest';

    protected $description = 'Envia para admin e secretaria o resumo das contas a pagar vencidas e a vencer em 7 dias';

    public function handle(): int
    {
        $with = ['supplier'];
        $overdue = Bill::query()->overdue()->with($with)->orderBy('due_date')->get();
        $today = Bill::query()->dueBetween(today(), today())->with($with)->get();
        $upcoming = Bill::query()->dueBetween(today()->addDay(), today()->addDays(7))->with($with)->orderBy('due_date')->get();

        if ($overdue->isEmpty() && $today->isEmpty() && $upcoming->isEmpty()) {
            $this->info('Nenhuma conta vencida ou a vencer nos próximos 7 dias.');

            return self::SUCCESS;
        }

        $recipients = User::role(['admin', 'secretary'])
            ->whereNull('blocked_at')
            ->whereNotNull('email')
            ->pluck('email')
            ->unique();

        $url = BillResource::getUrl(panel: 'admin');

        foreach ($recipients as $email) {
            Mail::to($email)->send(new DueBillsDigest($overdue, $today, $upcoming, $url));
        }

        $this->info('Resumo enviado para '.$recipients->count().' pessoa(s).');

        return self::SUCCESS;
    }
}
