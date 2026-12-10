<?php

namespace App\Filament\Pages;

use App\Enums\CollectionChannel;
use App\Enums\NavGroup;
use App\Enums\ReenrollmentOutcome;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Enrollment;
use App\Models\ReenrollmentContact;
use App\Services\Admissions\PendingReenrollments;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Rematrículas pendentes: um aluno por linha, com o contato do responsável e o que já foi conversado.
 * "Rematricular" abre a matrícula nova já com o aluno e o ano preenchidos; quando ela é salva, o aluno sai da
 * lista. Quem não vai continuar fica fora da lista "Em aberto".
 */
class Reenrollments extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Academic;

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Rematrículas';

    protected static ?string $title = 'Rematrículas pendentes';

    protected static ?string $slug = 'rematriculas';

    protected string $view = 'filament.pages.reenrollments';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']);
    }

    public function getSubheading(): ?string
    {
        [$source, $target] = $this->years();

        return $source && $target
            ? "Alunos de {$source->description} que ainda não têm matrícula em {$target->description}."
            : 'Cadastre o ano letivo seguinte e marque o atual como padrão em Configurações › Ano letivo.';
    }

    public function table(Table $table): Table
    {
        $years = fn (): array => AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all();

        return $table
            ->query(fn (): Builder => Enrollment::query()->with(['student.customer', 'classroom', 'reenrollmentContacts.user']))
            ->columns([
                TextColumn::make('student.name')->label('Aluno')->weight('semibold')->searchable()->sortable(),
                TextColumn::make('classroom.name')->label('Turma atual')->placeholder('-')->sortable(),
                TextColumn::make('student.customer.name')->label('Responsável')->placeholder('Não informado')->searchable(),
                TextColumn::make('phone')->label('Telefone')
                    ->state(fn (Enrollment $record): ?string => self::phone($record))
                    ->placeholder('Sem telefone'),
                TextColumn::make('situation')->label('Situação')->badge()
                    ->state(fn (Enrollment $record): ?ReenrollmentOutcome => $this->latestContact($record)?->outcome)
                    ->placeholder('Sem contato'),
                TextColumn::make('last_contact')->label('Último contato')
                    ->state(fn (Enrollment $record) => $this->latestContact($record)?->created_at)
                    ->date('d/m/Y')
                    ->description(fn (Enrollment $record): ?string => $this->latestContact($record)?->channel->getLabel())
                    ->placeholder('-'),
                TextColumn::make('next_contact')->label('Retornar em')
                    ->state(fn (Enrollment $record) => $this->latestContact($record)?->next_contact_at)
                    ->date('d/m/Y')
                    ->color(fn (Enrollment $record): ?string => $this->latestContact($record)?->next_contact_at?->lte(today()) ? 'danger' : null)
                    ->placeholder('-'),
            ])
            ->filters([
                Filter::make('years')
                    ->schema([
                        Select::make('source')->label('Alunos de')->options($years)
                            ->default(fn () => app(PendingReenrollments::class)->defaultSource()?->getKey()),
                        Select::make('target')->label('Rematrícula para')->options($years)
                            ->default(fn () => app(PendingReenrollments::class)->nextYear(app(PendingReenrollments::class)->defaultSource())?->getKey()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $source = AcademicYear::query()->find($data['source'] ?? null);
                        $target = AcademicYear::query()->find($data['target'] ?? null);

                        // Sem os dois anos, ou com o destino antes da origem, não há o que listar
                        if (! $source || ! $target || $target->year <= $source->year) {
                            return $query->whereRaw('1 = 0');
                        }

                        return $query->whereIn($query->getModel()->getQualifiedKeyName(),
                            app(PendingReenrollments::class)->query($source, $target)->select('enrollments.id'));
                    }),
                SelectFilter::make('situation')->label('Situação')
                    ->options([
                        'open' => 'Em aberto (sem quem não vai continuar)',
                        'none' => 'Sem contato',
                        'due' => 'Retornar hoje ou atrasado',
                        ...collect(ReenrollmentOutcome::cases())->mapWithKeys(fn (ReenrollmentOutcome $outcome): array => [$outcome->value => $outcome->getLabel()])->all(),
                    ])
                    ->default('open')
                    ->query(fn (Builder $query, array $data): Builder => $this->filterBySituation($query, $data['value'] ?? null)),
                SelectFilter::make('classroom_id')->label('Turma atual')
                    ->options(fn (): array => Classroom::query()->forAcademicYear($this->years()[0]?->getKey())->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('reenroll')->label('Rematricular')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->url(fn (Enrollment $record): string => EnrollmentResource::getUrl('create', [
                        'student_id' => $record->student_id,
                        'academic_year_id' => $this->years()[1]?->getKey(),
                    ])),
                Action::make('whatsapp')->label('WhatsApp')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('success')
                    ->visible(fn (Enrollment $record): bool => $this->whatsAppUrl($record) !== null)
                    ->url(fn (Enrollment $record): ?string => $this->whatsAppUrl($record), shouldOpenInNewTab: true),
                $this->contactAction(),
            ])
            ->emptyStateHeading('Nenhuma rematrícula pendente')
            ->emptyStateDescription('Todos os alunos do ano de origem já têm matrícula no ano novo, ou nenhum corresponde aos filtros.');
    }

    private function contactAction(): Action
    {
        return Action::make('contact')->label('Registrar contato')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading(fn (Enrollment $record): string => "Contato sobre {$record->student?->name}")
            ->modalSubmitActionLabel('Registrar')
            ->modalContent(function (Enrollment $record): ?View {
                $contacts = $record->reenrollmentContacts->where('academic_year_id', $this->years()[1]?->getKey());

                return $contacts->isEmpty() ? null : view('filament.pages.reenrollment-history', ['contacts' => $contacts]);
            })
            ->schema([
                Select::make('channel')->label('Por onde')
                    ->options(CollectionChannel::class)
                    ->default(CollectionChannel::WhatsApp)
                    ->required(),
                Select::make('outcome')->label('Como ficou')
                    ->options(ReenrollmentOutcome::class)
                    ->required()
                    ->live(),
                DatePicker::make('next_contact_at')->label('Retornar em')
                    ->minDate(today())
                    ->visible(fn (Get $get): bool => ! self::isDeclined($get('outcome'))),
                Textarea::make('notes')->label('Observações')
                    ->rows(3)
                    ->required(fn (Get $get): bool => self::isDeclined($get('outcome')))
                    ->helperText(fn (Get $get): ?string => self::isDeclined($get('outcome')) ? 'Anote o motivo.' : null),
            ])
            ->action(function (Enrollment $record, array $data): void {
                $record->reenrollmentContacts()->create([
                    'academic_year_id' => $this->years()[1]?->getKey(),
                    'user_id' => Auth::id(),
                    'channel' => $data['channel'],
                    'outcome' => $data['outcome'],
                    'next_contact_at' => $data['next_contact_at'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                Notification::make()->success()->title('Contato registrado')->send();
            });
    }

    private static function isDeclined(ReenrollmentOutcome|string|null $outcome): bool
    {
        return ($outcome instanceof ReenrollmentOutcome ? $outcome->value : $outcome) === ReenrollmentOutcome::Declined->value;
    }

    /** O último contato sobre a rematrícula para o ano escolhido no filtro. */
    private function latestContact(Enrollment $enrollment): ?ReenrollmentContact
    {
        return $enrollment->reenrollmentContacts->firstWhere('academic_year_id', $this->years()[1]?->getKey());
    }

    private function filterBySituation(Builder $query, ?string $situation): Builder
    {
        if (blank($situation)) {
            return $query;
        }

        $target = $this->years()[1]?->getKey();
        $latest = ReenrollmentContact::query()
            ->whereIn('id', ReenrollmentContact::query()->selectRaw('max(id)')->where('academic_year_id', $target)->groupBy('enrollment_id'))
            ->select('enrollment_id');
        $key = $query->getModel()->getQualifiedKeyName();

        return match ($situation) {
            'open' => $query->whereNotIn($key, $latest->where('outcome', ReenrollmentOutcome::Declined->value)),
            'none' => $query->whereNotIn($key, $latest),
            'due' => $query->whereIn($key, $latest->whereDate('next_contact_at', '<=', today())),
            default => $query->whereIn($key, $latest->where('outcome', $situation)),
        };
    }

    /** @return array{0: ?AcademicYear, 1: ?AcademicYear} origem e destino escolhidos no filtro */
    public function years(): array
    {
        $pending = app(PendingReenrollments::class);
        $source = AcademicYear::query()->find($this->tableFilters['years']['source'] ?? null) ?? $pending->defaultSource();
        $target = AcademicYear::query()->find($this->tableFilters['years']['target'] ?? null) ?? $pending->nextYear($source);

        return [$source, $target];
    }

    private static function phone(Enrollment $enrollment): ?string
    {
        return $enrollment->student?->customer?->phone ?: $enrollment->student?->phone_primary;
    }

    /** Conversa com o responsável com a mensagem pronta; nada é enviado sem a secretaria confirmar. */
    private function whatsAppUrl(Enrollment $enrollment): ?string
    {
        $phone = preg_replace('/\D/', '', (string) self::phone($enrollment));

        if (strlen($phone) < 10) {
            return null;
        }

        $phone = strlen($phone) <= 11 ? '55'.$phone : $phone;
        $guardian = Str::before((string) $enrollment->student?->customer?->name, ' ');
        $school = Company::current(Auth::user())?->name ?? 'escola';
        $message = trim("Olá, {$guardian}")."! Aqui é da {$school}. A rematrícula de {$enrollment->student?->name} para {$this->years()[1]?->year} está aberta. Podemos garantir a vaga?";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
    }
}
