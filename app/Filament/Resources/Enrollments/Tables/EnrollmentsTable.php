<?php

namespace App\Filament\Resources\Enrollments\Tables;

use App\Enums\EnrollmentStatus;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Enrollment;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class EnrollmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Enrollment $record): string => EnrollmentResource::getUrl('view', ['record' => $record]))
            ->modifyQueryUsing(fn ($query) => $query->with(['student.customer', 'classroom', 'academicYear']))
            ->searchPlaceholder('Buscar aluno ou responsável')
            ->emptyStateHeading('Nenhuma matrícula encontrada')
            ->emptyStateDescription('Cadastre uma matrícula ou ajuste os filtros da busca.')
            ->columns([
                TextColumn::make('student.name')
                    ->searchable()
                    ->label('Aluno'),
                TextColumn::make('student.customer.name')
                    ->label('Responsável')
                    ->searchable(),
                TextColumn::make('classroom.name')
                    ->label('Turma'),
                TextColumn::make('academicYear.description')
                    ->label('Ano letivo')
                    ->placeholder('Não informado'),
                TextColumn::make('enrollment_date')
                    ->label('Data da Matrícula')
                    ->date('d/m/Y'),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('academic_year_id')
                    ->label('Ano letivo')
                    ->options(fn (): array => AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all())
                    ->searchable(),
                SelectFilter::make('classroom_id')
                    ->label('Turma')
                    ->options(fn (): array => Classroom::query()->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('status')
                    ->label('Situação')
                    ->options(EnrollmentStatus::class),
                Filter::make('enrollment_date')
                    ->label('Período da matrícula')
                    ->schema([
                        DatePicker::make('from')->label('De'),
                        DatePicker::make('until')->label('Até')->afterOrEqual('from'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('enrollment_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('enrollment_date', '<=', $date))),
            ])
            ->defaultSort('enrollment_date', 'desc')
            ->recordActions([
                EditAction::make()->label('Editar')->color('gray'),
            ])
            ->toolbarActions([
                self::activateAction(),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Antes das aulas: as vagas reservadas passam a valer na chamada, nas notas, no boletim e no portal. */
    private static function activateAction(): BulkAction
    {
        return BulkAction::make('activate')
            ->label('Ativar matrículas')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (): bool => (bool) Auth::user()?->hasAnyRole(['admin', 'secretary']))
            ->requiresConfirmation()
            ->modalHeading('Ativar as matrículas selecionadas?')
            ->modalDescription(fn (Collection $records): string => self::activationSummary($records))
            ->modalSubmitActionLabel('Ativar')
            ->deselectRecordsAfterCompletion()
            ->action(fn (Collection $records) => self::activate($records));
    }

    private static function activationSummary(Collection $records): string
    {
        $reserved = $records->where('status', EnrollmentStatus::Reserved);
        $summary = "{$reserved->count()} de {$records->count()} selecionada(s) estão reservadas e passam para Ativa. As demais não mudam.";

        $notStarted = $reserved->pluck('academicYear')->filter(fn (?AcademicYear $year): bool => (bool) $year?->start_at && Carbon::parse($year->start_at)->isAfter(today()))->unique('id');

        foreach ($notStarted as $year) {
            $summary .= " Atenção: as aulas de {$year->description} só começam em ".Carbon::parse($year->start_at)->format('d/m/Y').'.';
        }

        return $summary;
    }

    private static function activate(Collection $records): void
    {
        $activated = 0;
        $failed = [];

        foreach ($records->where('status', EnrollmentStatus::Reserved) as $enrollment) {
            try {
                $enrollment->update(['status' => EnrollmentStatus::Active]);
                $activated++;
            } catch (ValidationException $exception) {
                $failed[] = "{$enrollment->student?->name}: {$exception->getMessage()}";
            }
        }

        $skipped = $records->count() - $activated - count($failed);

        Notification::make()
            ->title("{$activated} matrícula(s) ativada(s)")
            ->body(collect([
                $skipped ? "{$skipped} não estavam reservadas e ficaram como estavam." : null,
                $failed ? 'Não foi possível ativar: '.implode(' | ', $failed) : null,
            ])->filter()->implode(' '))
            ->status($failed ? 'warning' : 'success')
            ->persistent((bool) $failed)
            ->send();
    }
}
