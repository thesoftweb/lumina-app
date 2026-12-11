<?php

namespace App\Filament\Resources\AssistantDocuments;

use App\Enums\NavGroup;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksNavigationAccess;
use App\Filament\Resources\AssistantDocuments\Pages\ManageAssistantDocuments;
use App\Models\AcademicYear;
use App\Models\AssistantDocument;
use App\Models\Level;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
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
 * Arquivos que a escola envia às famílias: lista de material por série, calendário, manual. Os marcados
 * "no kit" acompanham o guia do aluno na matrícula; depois, o assistente do WhatsApp também os envia.
 */
class AssistantDocumentResource extends Resource
{
    use ChecksNavigationAccess;

    protected static ?string $model = AssistantDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperClip;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Service;

    protected static ?int $navigationSort = 10;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Documentos para envio';

    protected static ?string $modelLabel = 'documento';

    protected static ?string $pluralModelLabel = 'Documentos para envio';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Título')
                ->placeholder('Lista de material - 3º ano - 2027')
                ->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->label('Quando usar')
                ->placeholder('Lista de material do 3º ano para 2027. Enviar quando a família pedir a lista ou junto com o kit da matrícula.')
                ->rows(2)->columnSpanFull(),
            FileUpload::make('file_path')->label('Arquivo')
                ->helperText('PDF ou imagem de até 10 MB. Fica guardado em área privada: só a equipe abre.')
                ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp'])
                ->maxSize(10240)
                ->disk(AssistantDocument::DISK)
                ->directory(AssistantDocument::DIRECTORY)
                ->visibility('private')
                ->storeFileNamesIn('file_name')
                ->required()
                ->columnSpanFull(),
            Select::make('academic_year_id')->label('Ano letivo')
                ->options(fn (): array => AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all())
                ->placeholder('Qualquer ano')
                ->helperText('Em branco: vale para qualquer ano.'),
            Select::make('level_id')->label('Nível')
                ->options(fn (): array => Level::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder('Todos os níveis')
                ->searchable(),
            TextInput::make('grade_label')->label('Série')
                ->placeholder('3º ano')
                ->helperText('Igual à série cadastrada na turma. Em branco: todas as séries do nível.')
                ->maxLength(60),
            TextInput::make('sort_order')->label('Ordem')->numeric()->default(0),
            Toggle::make('include_in_kit')->label('Enviar no kit da matrícula')
                ->helperText('Vai junto com o guia do aluno para as matrículas do ano, nível e série escolhidos.')
                ->inline(false),
            Toggle::make('is_active')->label('Ativo')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['academicYear', 'level']))
            ->columns([
                TextColumn::make('title')->label('Documento')->weight('semibold')->wrap()
                    ->description(fn (AssistantDocument $record): ?string => $record->description ? str($record->description)->squish()->limit(100) : null)
                    ->searchable(['title', 'description']),
                TextColumn::make('academicYear.description')->label('Ano letivo')->placeholder('Qualquer ano'),
                TextColumn::make('audience')->label('Para')->state(fn (AssistantDocument $record): string => $record->audienceLabel()),
                IconColumn::make('include_in_kit')->label('No kit')->boolean(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('academic_year_id')->label('Ano letivo')
                    ->options(fn (): array => AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all()),
                TernaryFilter::make('include_in_kit')->label('No kit da matrícula'),
                TernaryFilter::make('is_active')->label('Ativo'),
            ])
            ->recordActions([
                Action::make('open')->label('Abrir')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (AssistantDocument $record): string => route('assistant-documents.file', $record), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhum documento cadastrado')
            ->emptyStateDescription('Envie a lista de material de cada série, o calendário e o manual da família.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAssistantDocuments::route('/'),
        ];
    }
}
