<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplierInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Favorecido')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Nome')->weight('semibold'),
                        TextEntry::make('kind')->label('Tipo')->badge(),
                        TextEntry::make('description')->label('Nome fantasia ou função')->placeholder('—'),
                        TextEntry::make('document')->label('CPF / CNPJ')->placeholder('—'),
                        TextEntry::make('pix_key')->label('Chave PIX')->placeholder('—')->copyable(),
                        TextEntry::make('phone')->label('Telefone')->placeholder('—'),
                        TextEntry::make('email')->label('E-mail')->placeholder('—'),
                        TextEntry::make('details')->label('Observações')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }
}
