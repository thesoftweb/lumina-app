<?php

namespace App\Filament\Resources\BillRecurrences;

use App\Enums\Finance\BillStatus;
use App\Enums\Finance\RecurrenceFrequency;
use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksNavigationAccess;
use App\Filament\Resources\BillRecurrences\Pages\ManageBillRecurrences;
use App\Filament\Resources\Bills\Schemas\BillFields;
use App\Models\BillRecurrence;
use App\Services\Finance\Recurrences;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BillRecurrenceResource extends Resource
{
    use ChecksNavigationAccess;

    protected static ?string $model = BillRecurrence::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Contas fixas';

    protected static ?string $modelLabel = 'conta fixa';

    protected static ?string $pluralModelLabel = 'contas fixas';

    protected static ?string $recordTitleAttribute = 'description';

    public static function form(Schema $schema): Schema
    {
        $months = collect(range(1, 12))->mapWithKeys(fn (int $month): array => [
            $month => ucfirst(now()->setDate(2000, $month, 1)->locale('pt_BR')->translatedFormat('F')),
        ])->all();

        return $schema->columns(2)->components([
            TextInput::make('description')->label('Descrição')
                ->placeholder('Ex.: Aluguel, Salário — Maria, Internet')
                ->required()->maxLength(255)->columnSpanFull(),
            BillFields::supplier(),
            BillFields::category(),
            BillFields::amount(),
            Select::make('frequency')->label('Repete')
                ->options(RecurrenceFrequency::class)
                ->default(RecurrenceFrequency::Monthly)
                ->required()->live(),
            TextInput::make('due_day')->label('Dia do vencimento')
                ->helperText('Dia 31 em mês de 30 dias vence no último dia do mês.')
                ->numeric()->integer()->minValue(1)->maxValue(31)->required(),
            Select::make('due_month')->label('Mês do vencimento')
                ->options($months)
                ->visible(fn (Get $get): bool => self::isYearly($get('frequency')))
                ->required(fn (Get $get): bool => self::isYearly($get('frequency'))),
            DatePicker::make('starts_on')->label('Começa em')
                ->helperText('A primeira conta é o primeiro vencimento a partir desta data.')
                ->default(today())->required(),
            DatePicker::make('ends_on')->label('Termina em')
                ->helperText('Em branco: sem data para acabar.')
                ->afterOrEqual('starts_on'),
            BillFields::account(),
            Toggle::make('is_active')->label('Ativa')->default(true)
                ->helperText('Desativar apaga as contas em aberto que ainda vão vencer.'),
            Textarea::make('notes')->label('Observações')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'category.parent'])->withMin(
                ['bills as next_due_date' => fn (Builder $query) => $query->where('status', BillStatus::Open)->whereDate('due_date', '>=', today())],
                'due_date',
            ))
            ->defaultSort('description')
            ->columns([
                TextColumn::make('description')->label('Conta fixa')->weight('semibold')->searchable()->sortable()
                    ->description(fn (BillRecurrence $record): ?string => $record->supplier?->name),
                TextColumn::make('category.name')->label('Categoria')
                    ->formatStateUsing(fn (BillRecurrence $record): string => $record->category?->fullName() ?? '—'),
                TextColumn::make('amount')->label('Valor')->money('BRL', locale: 'pt_BR')->sortable()->alignEnd(),
                TextColumn::make('due_day')->label('Vencimento')
                    ->formatStateUsing(fn (BillRecurrence $record): string => $record->scheduleLabel()),
                TextColumn::make('next_due_date')->label('Próxima')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('is_active')->label('Situação')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Ativa' : 'Inativa')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Ativa')->default(true),
            ])
            ->recordActions([
                EditAction::make()
                    ->after(fn (BillRecurrence $record) => app(Recurrences::class)->sync($record))
                    ->modalDescription('A mudança vale para as contas em aberto de hoje em diante. Vencidas e pagas ficam como estão.'),
                DeleteAction::make()
                    ->modalDescription('As contas em aberto que ainda vão vencer são apagadas. Pagas e vencidas ficam.'),
            ])
            ->emptyStateHeading('Nenhuma conta fixa')
            ->emptyStateDescription('Cadastre aqui o que se paga todo mês (aluguel, salários, internet): o sistema lança as contas dos próximos 3 meses.');
    }

    public static function isYearly(mixed $state): bool
    {
        return ($state instanceof RecurrenceFrequency ? $state : RecurrenceFrequency::tryFrom((string) $state)) === RecurrenceFrequency::Yearly;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBillRecurrences::route('/'),
        ];
    }
}
