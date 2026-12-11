<?php

namespace App\Filament\Resources\KnowledgeItems;

use App\Enums\KnowledgeCategory;
use App\Enums\NavGroup;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksNavigationAccess;
use App\Filament\Resources\KnowledgeItems\Pages\ManageKnowledgeItems;
use App\Models\AcademicYear;
use App\Models\KnowledgeItem;
use App\Models\Level;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Perguntas frequentes com a resposta da secretaria. Hoje servem de referência para a equipe; depois,
 * o assistente do WhatsApp responde só com o que está aqui (docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md, 7.3).
 */
class KnowledgeItemResource extends Resource
{
    use ChecksNavigationAccess;

    protected static ?string $model = KnowledgeItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Service;

    protected static ?int $navigationSort = 9;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Base de conhecimento';

    protected static ?string $modelLabel = 'pergunta';

    protected static ?string $pluralModelLabel = 'Base de conhecimento';

    protected static ?string $recordTitleAttribute = 'question';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('question')->label('Pergunta ou assunto')
                ->placeholder('Qual o horário de entrada e saída da tarde?')
                ->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('answer')->label('Resposta')
                ->helperText('Escreva como a secretaria responderia à família. Valores e datas precisam estar certos: o assistente vai repetir o que estiver aqui.')
                ->required()->rows(6)->columnSpanFull(),
            Select::make('category')->label('Categoria')
                ->options(KnowledgeCategory::class)
                ->default(KnowledgeCategory::Routine->value)
                ->required(),
            Select::make('academic_year_id')->label('Ano letivo')
                ->options(fn (): array => AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all())
                ->placeholder('Qualquer ano')
                ->helperText('Em branco: vale para qualquer ano.'),
            Select::make('level_ids')->label('Níveis')
                ->multiple()
                ->options(fn (): array => Level::query()->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('Em branco: vale para todos os níveis.'),
            DatePicker::make('valid_until')->label('Válido até')
                ->helperText('Para avisos temporários. Em branco: sem prazo.'),
            Toggle::make('is_active')->label('Ativo')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('academicYear'))
            ->columns([
                TextColumn::make('question')->label('Pergunta')->weight('semibold')->wrap()
                    ->description(fn (KnowledgeItem $record): string => str($record->answer)->squish()->limit(120))
                    ->searchable(['question', 'answer']),
                TextColumn::make('category')->label('Categoria')->badge()->sortable(),
                TextColumn::make('academicYear.description')->label('Ano letivo')->placeholder('Qualquer ano'),
                TextColumn::make('level_ids')->label('Níveis')
                    ->state(fn (KnowledgeItem $record): ?string => filled($record->level_ids)
                        ? once(fn () => Level::query()->pluck('name', 'id'))->only($record->level_ids)->sort()->implode(', ')
                        : null)
                    ->placeholder('Todos'),
                TextColumn::make('valid_until')->label('Válido até')->date('d/m/Y')->placeholder('Sem prazo')->sortable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->defaultSort('question')
            ->filters([
                SelectFilter::make('category')->label('Categoria')->options(KnowledgeCategory::class),
                TernaryFilter::make('is_active')->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhuma pergunta cadastrada')
            ->emptyStateDescription('Cadastre as dúvidas que as famílias mais fazem: horários, uniforme, formas de pagamento, documentos.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageKnowledgeItems::route('/'),
        ];
    }
}
