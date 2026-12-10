<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Enrollment;
use App\Services\Admissions\PendingReenrollments;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Rematrículas pendentes: um aluno por linha, com o contato do responsável. "Rematricular" abre a matrícula
 * nova já com o aluno e o ano preenchidos; quando ela é salva, o aluno sai da lista.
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
            ->query(fn (): Builder => Enrollment::query()->with(['student.customer', 'classroom']))
            ->columns([
                TextColumn::make('student.name')->label('Aluno')->weight('semibold')->searchable()->sortable(),
                TextColumn::make('classroom.name')->label('Turma atual')->placeholder('-')->sortable(),
                TextColumn::make('student.customer.name')->label('Responsável')->placeholder('Não informado')->searchable(),
                TextColumn::make('phone')->label('Telefone')
                    ->state(fn (Enrollment $record): ?string => self::phone($record))
                    ->placeholder('Sem telefone'),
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
            ])
            ->emptyStateHeading('Nenhuma rematrícula pendente')
            ->emptyStateDescription('Todos os alunos do ano de origem já têm matrícula no ano novo, ou os anos não foram escolhidos no filtro.');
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
