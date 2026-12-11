<?php

namespace App\Filament\Resources\Bills\Schemas;

use App\Models\Bill;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class BillForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('description')->label('Descrição')
                ->placeholder('Ex.: Conta de energia, Compra de material de limpeza')
                ->required()->maxLength(255)->columnSpanFull(),
            BillFields::supplier(),
            BillFields::category(),
            BillFields::amount()
                ->label(fn (Get $get): string => $get('split') ? 'Valor total (será dividido)' : 'Valor'),
            DatePicker::make('due_date')
                ->label(fn (Get $get): string => $get('split') ? '1º vencimento' : 'Vencimento')
                ->default(today())
                ->required(),
            Section::make('Parcelamento')
                ->visibleOn('create')
                ->compact()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Toggle::make('split')->label('Compra parcelada')->live()->default(false)
                        ->helperText('Cria uma conta por parcela, uma por mês.'),
                    TextInput::make('installments')->label('Número de parcelas')
                        ->numeric()->integer()->minValue(2)->maxValue(60)->default(2)
                        ->visible(fn (Get $get): bool => (bool) $get('split'))
                        ->required(fn (Get $get): bool => (bool) $get('split')),
                ]),
            TextInput::make('document_number')->label('Nº do documento / nota')->maxLength(100),
            BillFields::account(),
            Textarea::make('payment_code')->label('Código de barras ou PIX copia e cola')->rows(2)->columnSpanFull(),
            FileUpload::make('attachment_path')->label('Boleto ou nota (opcional)')
                ->helperText('PDF ou imagem de até 10 MB. Fica em área privada.')
                ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp'])
                ->maxSize(10240)
                ->disk(Bill::DISK)
                ->directory(Bill::DIRECTORY)
                ->visibility('private')
                ->columnSpanFull(),
            Textarea::make('notes')->label('Observações')->rows(2)->columnSpanFull(),
        ]);
    }
}
