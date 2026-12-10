<?php

namespace App\Filament\Resources\AcademicYears\RelationManagers;

use App\Enums\SchoolItemKind;
use App\Models\Level;
use App\Models\SchoolItem;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Valores padrão do ano: taxa de matrícula, livros, fardamento, material e outras taxas. Entram no guia do
 * aluno e, depois, nas respostas do assistente. Nada é cobrado daqui; a taxa de matrícula é o valor sugerido
 * (fixo para novato) em "Gerar Fatura de Matrícula".
 */
class SchoolItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'schoolItems';

    protected static ?string $title = 'Valores padrão';

    protected static ?string $modelLabel = 'valor';

    protected static ?string $pluralModelLabel = 'valores padrão';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-tag';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['secretary', 'admin']);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('kind')->label('Tipo')
                    ->options(SchoolItemKind::class)
                    ->default(SchoolItemKind::Book->value)
                    ->required()->live(),
                TextInput::make('name')->label('Nome')
                    ->placeholder('Kit de livros - 3º ano')
                    ->required()->maxLength(255),
                Select::make('level_id')->label('Nível')
                    ->options(fn (): array => Level::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder('Todos os níveis')
                    ->searchable(),
                TextInput::make('grade_label')->label('Série')
                    ->placeholder('3º ano')
                    ->helperText('Igual à série cadastrada na turma. Em branco: todas as séries do nível.')
                    ->maxLength(60),
                TextInput::make('amount')->label('Valor')->numeric()->minValue(0)->prefix('R$')->required(),
                Toggle::make('required')->label('Obrigatório')->default(true)->inline(false),
                TagsInput::make('sizes')->label('Tamanhos disponíveis')
                    ->placeholder('Digite e tecle Enter: 4, 6, 8, P, M, G')
                    ->visible(fn (Get $get): bool => $get('kind') === SchoolItemKind::Uniform->value || $get('kind') === SchoolItemKind::Uniform)
                    ->columnSpanFull(),
                Textarea::make('notes')->label('Observação')
                    ->placeholder('Ex.: pagamento na secretaria; compra direto na editora; pode parcelar em 3x.')
                    ->rows(2)->columnSpanFull(),
                TextInput::make('sort_order')->label('Ordem')->numeric()->default(0),
                Toggle::make('is_active')->label('Ativo')->default(true)->inline(false),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->modifyQueryUsing(fn ($query) => $query->with('level'))
            ->columns([
                TextColumn::make('name')->label('Item')->weight('semibold')
                    ->description(fn (SchoolItem $record): ?string => $record->notes ? str($record->notes)->squish()->limit(80) : null),
                TextColumn::make('kind')->label('Tipo')->badge(),
                TextColumn::make('audience')->label('Para')->state(fn (SchoolItem $record): string => $record->audienceLabel()),
                TextColumn::make('amount')->label('Valor')->money('BRL', locale: 'pt_BR'),
                TextColumn::make('sizes')->label('Tamanhos')
                    ->state(fn (SchoolItem $record): ?string => filled($record->sizes) ? implode(', ', $record->sizes) : null)
                    ->placeholder('-'),
                IconColumn::make('required')->label('Obrigatório')->boolean(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Tipo')->options(SchoolItemKind::class),
            ])
            ->headerActions([
                CreateAction::make()->label('Novo valor'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhum valor padrão')
            ->emptyStateDescription('Cadastre a taxa de matrícula e os valores de livros, fardamento, material e taxas deste ano. Eles aparecem no guia do aluno.');
    }
}
