<?php

namespace App\Filament\Resources\Events\Tables;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'participants as paid_count' => fn (Builder $query) => $query->whereHas('invoice', fn (Builder $query) => $query->where('status', 'paid')),
            ]))
            ->recordUrl(fn (Event $record): string => EventResource::getUrl('participation', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Evento')
                    ->weight('semibold')
                    ->description(fn (Event $record): string => $record->typeLabel())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('classrooms.name')
                    ->label('Turmas')
                    ->badge()
                    ->limitList(3),
                TextColumn::make('starts_at')
                    ->label('Data do evento')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Por aluno')
                    ->money('BRL')
                    ->sortable(),
                TextColumn::make('due_date')
                    ->label('Contribuições até')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('paid_count')
                    ->label('Pagos')
                    ->badge()
                    ->color('success')
                    ->alignCenter(),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Event::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'closed' => 'gray',
                        default => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(Event::STATUSES),
                SelectFilter::make('type')->label('Tipo')->options(Event::TYPES),
                SelectFilter::make('classrooms')->label('Turma')->relationship('classrooms', 'name')->preload(),
            ])
            ->recordActions([
                Action::make('participation')
                    ->label('Participação')
                    ->icon('heroicon-o-users')
                    ->url(fn (Event $record): string => EventResource::getUrl('participation', ['record' => $record])),
                EditAction::make()->color('gray'),
            ])
            ->defaultSort('due_date', 'desc');
    }
}
