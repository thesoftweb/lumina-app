<?php

namespace App\Filament\Resources\FinancialAccounts;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksNavigationAccess;
use App\Filament\Resources\FinancialAccounts\Actions\CashActions;
use App\Filament\Resources\FinancialAccounts\Pages\ManageFinancialAccounts;
use App\Filament\Resources\FinancialAccounts\Pages\ViewFinancialAccount;
use App\Filament\Resources\FinancialAccounts\RelationManagers\MovementsRelationManager;
use App\Models\FinancialAccount;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

class FinancialAccountResource extends Resource
{
    use ChecksNavigationAccess;

    protected static ?string $model = FinancialAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Contas e saldos';

    protected static ?string $modelLabel = 'conta financeira';

    protected static ?string $pluralModelLabel = 'contas e saldos';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nome')->placeholder('Ex.: Cora')->required()->maxLength(255),
            Select::make('kind')->label('Tipo')->options(FinancialAccountKind::class)->required()->live(),
            TextInput::make('opening_balance')->label('Saldo inicial')
                ->helperText('Saldo da conta no fim do dia anterior à data abaixo (confira no extrato).')
                ->numeric()->prefix('R$')->default(0)->required(),
            DatePicker::make('opening_date')->label('Saldo inicial em')
                ->helperText('O sistema conta as entradas e saídas a partir desta data.')
                ->default(today())->required(),
            Toggle::make('is_active')->label('Ativa')->default(true)
                ->helperText('Conta inativa some das listas, mas o histórico continua.'),
            Section::make('Taxas da maquininha')
                ->description('Usadas para calcular a taxa e o dia em que o dinheiro do cartão cai na conta.')
                ->visible(fn (Get $get): bool => self::kindOf($get('kind')) === FinancialAccountKind::CardMachine)
                ->columnSpanFull()
                ->columns(4)
                ->schema([
                    TextInput::make('settings.debit_fee')->label('Débito: taxa')->numeric()->suffix('%')->default(0)->minValue(0)->maxValue(100),
                    TextInput::make('settings.debit_days')->label('Débito: cai em')->numeric()->integer()->suffix('dia(s)')->default(1)->minValue(0)->maxValue(60),
                    TextInput::make('settings.credit_fee')->label('Crédito: taxa')->numeric()->suffix('%')->default(0)->minValue(0)->maxValue(100),
                    TextInput::make('settings.credit_days')->label('Crédito: cai em')->numeric()->integer()->suffix('dia(s)')->default(30)->minValue(0)->maxValue(60),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('kind')->label('Tipo'),
            TextEntry::make('balance')->label('Saldo hoje')
                ->state(fn (FinancialAccount $record): string => self::money($record->balance()))
                ->weight('bold')
                ->color(fn (FinancialAccount $record): string => $record->balance() < 0 ? 'danger' : 'success'),
            TextEntry::make('pending')->label('A receber (repasses futuros)')
                ->state(fn (FinancialAccount $record): string => self::money($record->pendingIncoming())),
            TextEntry::make('opening')->label('Saldo inicial')
                ->state(fn (FinancialAccount $record): string => self::money($record->opening_balance).' em '.$record->opening_date->format('d/m/Y')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->ordered())
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Conta')->weight('semibold')
                    ->description(fn (FinancialAccount $record): string => $record->kind->getLabel()),
                TextColumn::make('balance')->label('Saldo hoje')
                    ->state(fn (FinancialAccount $record): float => $record->balance())
                    ->formatStateUsing(fn (float $state): string => self::money($state))
                    ->color(fn (float $state): string => $state < 0 ? 'danger' : 'success')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('pending')->label('A receber')
                    ->state(fn (FinancialAccount $record): float => $record->pendingIncoming())
                    ->formatStateUsing(fn (float $state): string => $state > 0 ? self::money($state) : '—')
                    ->tooltip('Entradas com data futura, como o repasse do cartão.')
                    ->alignEnd(),
                TextColumn::make('opening_date')->label('Saldo inicial em')->date('d/m/Y'),
                TextColumn::make('is_active')->label('Situação')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Ativa' : 'Inativa')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                ViewAction::make()->label('Extrato'),
                CashActions::adjust(),
                EditAction::make(),
            ])
            ->emptyStateHeading('Nenhuma conta cadastrada');
    }

    public static function getRelations(): array
    {
        return [
            MovementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFinancialAccounts::route('/'),
            'view' => ViewFinancialAccount::route('/{record}'),
        ];
    }

    public static function kindOf(mixed $state): ?FinancialAccountKind
    {
        return $state instanceof FinancialAccountKind ? $state : FinancialAccountKind::tryFrom((string) $state);
    }

    public static function money(float|int|string|null $value): string
    {
        return Number::currency((float) $value, 'BRL', 'pt_BR');
    }
}
