<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Enums\Finance\SupplierKind;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SupplierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Favorecido')
                    ->description('Quem recebe os pagamentos da escola: fornecedor, funcionário (salário) ou órgão público (impostos e guias).')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema(self::fields()),
            ]);
    }

    /** Campos do cadastro, também usados no "novo favorecido" dentro da conta a pagar. */
    public static function fields(): array
    {
        return [
            ToggleButtons::make('kind')
                ->label('Tipo')
                ->options(SupplierKind::class)
                ->default(SupplierKind::Supplier)
                ->inline()
                ->required()
                ->columnSpanFull(),
            TextInput::make('name')
                ->label('Nome')
                ->required()
                ->maxLength(255),
            TextInput::make('description')
                ->label('Nome fantasia ou função')
                ->placeholder('Ex.: Papelaria Central, Auxiliar de limpeza')
                ->maxLength(255),
            Radio::make('document_type')
                ->label('Documento')
                ->live()
                ->options(['F' => 'CPF', 'J' => 'CNPJ'])
                ->default('F')
                ->inline(),
            TextInput::make('document')
                ->label(fn (Get $get): string => $get('document_type') === 'J' ? 'CNPJ' : 'CPF')
                ->mask(fn (Get $get): string => $get('document_type') === 'J' ? '99.999.999/9999-99' : '999.999.999-99'),
            TextInput::make('pix_key')
                ->label('Chave PIX')
                ->maxLength(255),
            TextInput::make('phone')
                ->label('Telefone')
                ->mask('(99) 99999-9999'),
            TextInput::make('email')
                ->label('E-mail')
                ->email(),
            Textarea::make('details')
                ->label('Observações')
                ->placeholder('Dados bancários, contato do vendedor...')
                ->columnSpanFull(),
        ];
    }
}
