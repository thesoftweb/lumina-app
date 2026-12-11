<?php

namespace App\Filament\Resources\Teachers\Schemas;

use App\Models\Classroom;
use App\Models\Teacher;
use App\Services\Teachers\TeacherAccess;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class TeacherForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informações Pessoais do Professor')
                    ->description('Preencha os dados pessoais do professor.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('name')
                                    ->prefixIcon('heroicon-o-user')
                                    ->label('Nome')
                                    ->required()
                                    ->maxLength(255),
                                DatePicker::make('date_of_birth')
                                    ->prefixIcon('heroicon-o-cake')
                                    ->label('Data de Nascimento')
                                    ->nullable(),
                                TextInput::make('email')
                                    ->prefixIcon('heroicon-o-envelope')
                                    ->label('E-mail')
                                    ->helperText('É o login do professor no painel.')
                                    ->email()
                                    ->required(fn (Get $get, ?Teacher $record): bool => (bool) $get('grant_access') || $record?->user_id !== null)
                                    ->unique(table: 'teachers', column: 'email', ignorable: fn ($record) => $record)
                                    ->maxLength(255),
                                TextInput::make('phone')
                                    ->prefixIcon('heroicon-o-phone')
                                    ->label('Telefone')
                                    ->mask('(99) 99999-9999')
                                    ->nullable()
                                    ->maxLength(20),
                                TextInput::make('document_number')
                                    ->prefixIcon('heroicon-o-identification')
                                    ->label('CPF / Documento')
                                    ->nullable()
                                    ->mask('999.999.999-99')
                                    ->unique(table: 'teachers', column: 'document_number', ignorable: fn ($record) => $record)
                                    ->maxLength(100),
                            ]),
                    ]),
                Section::make('Informações Bancárias')
                    ->description('Preencha os dados bancários para pagamento.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Select::make('account_type')
                                    ->prefixIcon('heroicon-o-building-library')
                                    ->label('Tipo de Conta')
                                    ->options([
                                        'corrente' => 'Conta Corrente',
                                        'poupanca' => 'Conta Poupança',
                                    ])
                                    ->nullable(),
                                TextInput::make('bank_name')
                                    ->prefixIcon('heroicon-o-building-library')
                                    ->label('Nome do Banco')
                                    ->nullable()
                                    ->maxLength(255),
                                TextInput::make('bank_code')
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->label('Código do Banco')
                                    ->nullable()
                                    ->mask('999')
                                    ->maxLength(3),
                                TextInput::make('agency_number')
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->label('Agência')
                                    ->nullable()
                                    ->maxLength(10),
                                TextInput::make('account_number')
                                    ->prefixIcon('heroicon-o-hashtag')
                                    ->label('Número da Conta')
                                    ->nullable()
                                    ->maxLength(20),
                                TextInput::make('account_holder_name')
                                    ->prefixIcon('heroicon-o-user')
                                    ->label('Titular da Conta')
                                    ->nullable()
                                    ->maxLength(255),
                            ]),
                    ]),
                Section::make('Dados PIX')
                    ->description('Preencha os dados PIX para recebimento.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Select::make('pix_key_type')
                                    ->prefixIcon('heroicon-o-key')
                                    ->label('Tipo de Chave PIX')
                                    ->options([
                                        'cpf' => 'CPF',
                                        'email' => 'Email',
                                        'phone' => 'Telefone',
                                        'random' => 'Chave Aleatória',
                                    ])
                                    ->nullable(),
                                TextInput::make('pix_key')
                                    ->prefixIcon('heroicon-o-key')
                                    ->label('Chave PIX')
                                    ->nullable()
                                    ->maxLength(255),
                            ]),
                    ]),
                Section::make('Acesso ao painel')
                    ->description('O professor entra em /admin com o e-mail e uma senha provisória, que ele troca no primeiro acesso.')
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('grant_access')
                            ->label('Dar acesso ao painel')
                            ->helperText('Ao salvar, o sistema cria o acesso e mostra a senha provisória para você repassar.')
                            ->default(true)
                            ->live()
                            ->dehydrated(false)
                            ->visible(fn (?Teacher $record): bool => $record?->user_id === null),
                        TextEntry::make('access_status')
                            ->label('Situação do acesso')
                            ->state(fn (?Teacher $record): string => $record ? TeacherAccess::status($record) : '')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'Ativo' => 'success',
                                'Bloqueado' => 'danger',
                                default => 'warning',
                            })
                            ->helperText('Use os botões do topo para gerar nova senha ou bloquear o acesso.')
                            ->visible(fn (?Teacher $record): bool => $record?->user_id !== null),
                    ]),
                Section::make('Turmas e disciplinas')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('classrooms')
                            ->label('Turmas (professor regente)')
                            ->helperText('O regente faz a chamada e o diário e lança as notas de todas as disciplinas da turma.')
                            ->relationship('classrooms', 'name', fn (Builder $query) => $query->with('academicYear'))
                            ->getOptionLabelFromRecordUsing(fn (Classroom $record): string => $record->name.($record->academicYear ? " ({$record->academicYear->description})" : ''))
                            ->multiple()
                            ->searchable()
                            ->preload(),
                        Select::make('classroomSubjects')
                            ->label('Disciplinas específicas (opcional)')
                            ->helperText('Só para professor especialista (ex.: Inglês, Educação Física): a disciplina sai do regente e passa para este professor.')
                            ->relationship('classroomSubjects', 'id')
                            ->getOptionLabelFromRecordUsing(
                                fn ($record): string => ($record->classroom?->name ?? 'Turma').' - '.($record->subject?->name ?? 'Disciplina')
                            )
                            ->multiple()
                            ->searchable()
                            ->preload(),
                    ]),
            ]);
    }
}
