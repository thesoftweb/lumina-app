<?php

namespace App\Filament\Resources\Events\Schemas;

use App\Models\Event;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Evento')
                    ->description('O evento aparece na agenda do portal das turmas escolhidas, com o botão de contribuir para cada aluno.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome do evento')
                            ->placeholder('Ex.: Festa junina')
                            ->required()
                            ->maxLength(255),
                        Select::make('type')
                            ->label('Tipo')
                            ->options(Event::TYPES)
                            ->default('celebration')
                            ->required()
                            ->native(false),
                        DateTimePicker::make('starts_at')
                            ->label('Data do evento')
                            ->seconds(false)
                            ->helperText('Data em que o evento aparece na agenda do portal.'),
                        Select::make('classrooms')
                            ->label('Turmas participantes')
                            ->relationship('classrooms', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->required()
                            ->helperText('Cada aluno com matrícula ativa nessas turmas pode contribuir.'),
                        Textarea::make('description')
                            ->label('Descrição')
                            ->placeholder('Local, horário, o que levar, para que serve a contribuição...')
                            ->columnSpanFull()
                            ->rows(4)
                            ->maxLength(65535),
                    ]),
                Section::make('Contribuição')
                    ->description('Opcional e por aluno: irmãos pagam separadamente. Cobranças não pagas até o prazo são canceladas automaticamente.')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('amount')
                            ->label('Valor por aluno')
                            ->prefix('R$')
                            ->numeric()
                            ->inputMode('decimal')
                            ->minValue(0.01)
                            ->required(),
                        DatePicker::make('due_date')
                            ->label('Contribuições até')
                            ->helperText('A família pode pagar até o fim deste dia.')
                            ->required(),
                        Select::make('status')
                            ->label('Situação')
                            ->options(Event::STATUSES)
                            ->default('active')
                            ->required()
                            ->native(false)
                            ->helperText('Encerrado ou cancelado: some do portal.'),
                    ]),
            ]);
    }
}
