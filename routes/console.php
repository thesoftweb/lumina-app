<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Conciliação diária com o Asaas: cobranças que vencem do último ano em diante, para pegar baixas
// em dinheiro e pagamentos atrasados que o webhook não trouxe.
Schedule::command('asaas:reconcile', ['--since' => now()->subYear()->toDateString()])
    ->dailyAt('03:00')
    ->withoutOverlapping();

// Contribuição de evento é opcional: o que não foi pago até o prazo é cancelado, para não virar dívida.
Schedule::command('events:cancel-expired')
    ->dailyAt('01:00')
    ->withoutOverlapping();

// Contas fixas (aluguel, salários...): mantém geradas as contas a pagar dos próximos 3 meses.
Schedule::command('finance:generate-recurring')
    ->dailyAt('00:30')
    ->withoutOverlapping();

// Resumo das contas a pagar vencidas e a vencer, por e-mail, para admin e secretaria (só se houver alguma).
Schedule::command('finance:due-bills-digest')
    ->dailyAt('07:00')
    ->withoutOverlapping();
