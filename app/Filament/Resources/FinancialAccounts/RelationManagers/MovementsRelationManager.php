<?php

namespace App\Filament\Resources\FinancialAccounts\RelationManagers;

use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Filament\Resources\FinancialAccounts\Actions\CashActions;
use App\Models\FinancialMovement;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Extrato';

    /** A exclusão de lançamentos manuais também funciona na tela de consulta da conta. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category.parent'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('date')->label('Data')->date('d/m/Y')->sortable()
                    ->description(fn (FinancialMovement $record): ?string => $record->date->isFuture() ? 'Previsto' : null),
                TextColumn::make('description')->label('Descrição')->wrap()->searchable()
                    ->description(fn (FinancialMovement $record): string => $record->kind->getLabel()),
                TextColumn::make('category.name')->label('Categoria')->placeholder('—')
                    ->formatStateUsing(fn (FinancialMovement $record): string => $record->category?->fullName() ?? '—'),
                TextColumn::make('amount')->label('Valor')->alignEnd()->weight('semibold')
                    ->formatStateUsing(fn (FinancialMovement $record): string => ($record->direction === MovementDirection::In ? '+ ' : '− ').'R$ '.number_format((float) $record->amount, 2, ',', '.'))
                    ->color(fn (FinancialMovement $record): string => $record->direction->getColor()),
            ])
            ->filters([
                SelectFilter::make('direction')->label('Entrada ou saída')->options(MovementDirection::class),
                SelectFilter::make('kind')->label('Origem')->options(MovementKind::class),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('De'),
                        DatePicker::make('until')->label('Até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('date', '<=', $date))),
            ])
            ->recordActions([
                CashActions::deleteMovement(),
            ])
            ->emptyStateHeading('Nenhuma movimentação');
    }
}
