<?php

namespace App\Filament\Resources\Teachers\Tables;

use App\Filament\Resources\Teachers\Actions\TeacherAccessActions;
use App\Models\Classroom;
use App\Models\Teacher;
use App\Services\Teachers\TeacherAccess;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TeachersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->weight('semibold')
                    ->description(fn (Teacher $record): ?string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('Telefone')
                    ->searchable(),
                TextColumn::make('current_classrooms')
                    ->label('Turmas no ano atual')
                    ->state(fn (Teacher $record): array => Classroom::query()->current()->taughtBy($record->id)->pluck('name')->all())
                    ->badge()
                    ->placeholder('Sem turma atribuída')
                    ->limitList(3),
                TextColumn::make('access')
                    ->label('Acesso ao painel')
                    ->state(fn (Teacher $record): string => TeacherAccess::status($record))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Ativo' => 'success',
                        'Bloqueado' => 'danger',
                        'Sem acesso' => 'gray',
                        default => 'warning',
                    }),
            ])
            ->filters([
                Filter::make('without_classroom')
                    ->label('Sem turma no ano atual')
                    ->query(fn (Builder $query): Builder => $query->whereNotIn(
                        'teachers.id',
                        Classroom::query()->current()->withoutGlobalScope('ordered')
                            ->join('classroom_teacher', 'classroom_teacher.classroom_id', '=', 'classrooms.id')
                            ->select('classroom_teacher.teacher_id')
                    )->whereDoesntHave('classroomSubjects', fn (Builder $query) => $query->whereIn(
                        'classroom_subject.classroom_id',
                        Classroom::query()->current()->withoutGlobalScope('ordered')->select('classrooms.id')
                    ))),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make(TeacherAccessActions::all())->label('Acesso')->icon('heroicon-o-key'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }
}
