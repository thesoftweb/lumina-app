<?php

namespace App\Filament\Resources\Events\Pages;

use App\Enums\PaymentType;
use App\Filament\Pages\Reports\EventContributionsReportPage;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Reports\EventContributionsReport;
use App\Services\Asaas\ChargeOperationException;
use App\Services\Asaas\ChargeOperations;
use App\Services\Events\EventContributions;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Quem contribuiu com o evento: um aluno por linha (irmãos separados), com a situação da contribuição.
 * A secretaria registra aqui o que recebeu em dinheiro.
 *
 * @property Event $record
 */
class EventParticipation extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = EventResource::class;

    protected string $view = 'filament.resources.events.participation';

    private ?Collection $participantsCache = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(EventResource::canView($this->getRecord()), 403);
    }

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    public function getSubheading(): ?string
    {
        $summary = app(EventContributions::class)->summary($this->getRecord());

        return "{$summary['paid']} de {$summary['eligible']} alunos contribuíram · "
            .'R$ '.number_format($summary['collected'], 2, ',', '.').' arrecadados'
            .($summary['pending'] > 0 ? " · {$summary['pending']} aguardando pagamento" : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Imprimir lista por turma')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->visible(fn (): bool => EventContributionsReportPage::canAccess())
                ->url(fn (): string => route('reports.print', ['report' => EventContributionsReport::key(), 'f' => [
                    'year' => ($this->getRecord()->agendaDate() ?? $this->getRecord()->created_at)->year,
                    'event_id' => $this->getRecord()->getKey(),
                    'classroom_id' => $this->tableFilters['classroom_id']['value'] ?? null,
                ]]))
                ->openUrlInNewTab(),
            EditAction::make()
                ->url(fn (): string => EventResource::getUrl('edit', ['record' => $this->getRecord()]))
                ->color('gray'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->getRecord()->eligibleEnrollments()->with(['student.customer', 'classroom']))
            ->columns([
                TextColumn::make('student.name')->label('Aluno')->weight('semibold')->searchable()->sortable(),
                TextColumn::make('classroom.name')->label('Turma')->sortable(),
                TextColumn::make('student.customer.name')
                    ->label('Responsável')
                    ->description(fn (Enrollment $record): ?string => $record->student?->customer?->phone)
                    ->searchable(),
                TextColumn::make('contribution_state')
                    ->label('Contribuição')
                    ->badge()
                    ->state(fn (Enrollment $record): string => EventParticipant::STATE_LABELS[$this->stateOf($record)])
                    ->color(fn (Enrollment $record): string => match ($this->stateOf($record)) {
                        EventParticipant::PAID => 'success',
                        EventParticipant::PENDING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('paid_on')
                    ->label('Pago em')
                    ->state(fn (Enrollment $record): ?string => $this->participantOf($record)?->paidOn()?->format('d/m/Y'))
                    ->description(fn (Enrollment $record): ?string => $this->participantOf($record)?->isPaid()
                        ? $this->participantOf($record)->invoice->payments->sortByDesc('payment_date')->first()?->payment_method?->getLabel()
                        : null)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label('Contribuição')
                    ->options(EventParticipant::STATE_LABELS)
                    ->query(fn (Builder $query, array $data): Builder => $this->filterByState($query, $data['value'] ?? null)),
                SelectFilter::make('classroom_id')
                    ->label('Turma')
                    ->options(fn (): array => $this->getRecord()->classrooms()->pluck('classrooms.name', 'classrooms.id')->all()),
            ])
            ->recordActions([
                Action::make('receive')
                    ->label('Registrar contribuição')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (Enrollment $record): bool => $this->stateOf($record) !== EventParticipant::PAID
                        && in_array($this->getRecord()->status, ['active', 'closed'], true))
                    ->modalHeading(fn (Enrollment $record): string => 'Contribuição de '.$record->student?->name)
                    ->modalDescription(fn (): string => 'Valor: R$ '.number_format((float) $this->getRecord()->amount, 2, ',', '.').'. Se a família já gerou um PIX, a cobrança é baixada no Asaas.')
                    ->schema([
                        Select::make('payment_method')
                            ->label('Forma de pagamento')
                            ->options(collect(ChargeOperations::RECEIVABLE_METHODS)->mapWithKeys(fn (PaymentType $type): array => [$type->value => $type->getLabel()])->all())
                            ->default(PaymentType::CASH->value)
                            ->required()
                            ->native(false),
                        DatePicker::make('payment_date')->label('Data do pagamento')->default(today())->maxDate(today())->required(),
                        Textarea::make('notes')->label('Observações')->rows(2),
                    ])
                    ->action(function (Enrollment $record, array $data, EventContributions $contributions): void {
                        try {
                            $contributions->receive(
                                $this->getRecord(),
                                $record,
                                PaymentType::from($data['payment_method']),
                                Carbon::parse($data['payment_date']),
                                $data['notes'] ?? null,
                            );
                        } catch (ValidationException|ChargeOperationException $exception) {
                            Notification::make()->title('Não foi possível registrar')
                                ->body($exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : $exception->getMessage())
                                ->danger()->send();

                            return;
                        }

                        $this->participantsCache = null;
                        Notification::make()->title('Contribuição registrada')->success()->send();
                    }),
                Action::make('invoice')
                    ->label('Fatura')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->visible(fn (Enrollment $record): bool => $this->participantOf($record)?->invoice_id !== null)
                    ->url(fn (Enrollment $record): string => InvoiceResource::getUrl('view', ['record' => $this->participantOf($record)->invoice_id])),
            ])
            ->defaultSort('classroom_id')
            ->emptyStateHeading('Nenhum aluno com matrícula ativa nas turmas do evento');
    }

    private function filterByState(Builder $query, ?string $state): Builder
    {
        if (! $state) {
            return $query;
        }

        $ids = $this->participants()->filter(fn (EventParticipant $participant): bool => $participant->state() === $state)->keys();

        return $state === EventParticipant::NOT_STARTED
            ? $query->whereNotIn('enrollments.id', $this->participants()->reject(fn (EventParticipant $participant): bool => $participant->state() === EventParticipant::NOT_STARTED)->keys())
            : $query->whereIn('enrollments.id', $ids);
    }

    private function stateOf(Enrollment $enrollment): string
    {
        return $this->participantOf($enrollment)?->state() ?? EventParticipant::NOT_STARTED;
    }

    private function participantOf(Enrollment $enrollment): ?EventParticipant
    {
        return $this->participants()->get($enrollment->id);
    }

    /** @return Collection<int, EventParticipant> por matrícula */
    private function participants(): Collection
    {
        return $this->participantsCache ??= $this->getRecord()->participants()
            ->whereNotNull('enrollment_id')
            ->with('invoice.payments')
            ->get()
            ->keyBy('enrollment_id');
    }
}
