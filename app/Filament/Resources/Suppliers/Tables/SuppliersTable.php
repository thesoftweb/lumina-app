<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Enums\Finance\SupplierKind;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->description(fn ($record) => $record->description)
                    ->weight('semibold')
                    ->searchable(['name', 'description', 'document'])
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Tipo')
                    ->badge(),
                TextColumn::make('document')
                    ->label('CPF / CNPJ')
                    ->placeholder('—'),
                TextColumn::make('phone')
                    ->label('Telefone')
                    ->placeholder('—'),
                TextColumn::make('bills_count')
                    ->label('Contas em aberto')
                    ->counts(['bills' => fn ($query) => $query->open()])
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Tipo')
                    ->options(SupplierKind::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
