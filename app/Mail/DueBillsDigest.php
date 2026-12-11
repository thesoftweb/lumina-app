<?php

namespace App\Mail;

use App\Models\Bill;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** Resumo diário das contas a pagar vencidas, que vencem hoje e nos próximos 7 dias. */
class DueBillsDigest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, Bill>  $overdue
     * @param  Collection<int, Bill>  $today
     * @param  Collection<int, Bill>  $upcoming
     */
    public function __construct(
        public Collection $overdue,
        public Collection $today,
        public Collection $upcoming,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        $parts = array_filter([
            $this->overdue->isNotEmpty() ? $this->overdue->count().' vencida(s)' : null,
            $this->today->isNotEmpty() ? $this->today->count().' vence(m) hoje' : null,
            $this->upcoming->isNotEmpty() ? $this->upcoming->count().' nos próximos 7 dias' : null,
        ]);

        return new Envelope(subject: 'Contas a pagar: '.implode(', ', $parts));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.finance.due-bills');
    }
}
