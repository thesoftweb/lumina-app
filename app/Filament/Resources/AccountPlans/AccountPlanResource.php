<?php

namespace App\Filament\Resources\AccountPlans;

use App\Enums\Finance\AccountPlanType;
use App\Enums\NavGroup;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksNavigationAccess;
use App\Filament\Resources\AccountPlans\Pages\ManageAccountPlans;
use App\Models\AccountPlan;
use App\Models\Bill;
use App\Models\BillRecurrence;
use App\Models\FinancialMovement;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AccountPlanResource extends Resource
{
    use ChecksNavigationAccess;

    protected static ?string $model = AccountPlan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 8;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Plano de contas';

    protected static ?string $modelLabel = 'categoria';

    protected static ?string $pluralModelLabel = 'plano de contas';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ToggleButtons::make('type')->label('Tipo')
                ->options(AccountPlanType::class)
                ->default(AccountPlanType::Expense)
                ->inline()->required()->live()
                ->disabled(fn (?AccountPlan $record): bool => (bool) $record?->children()->exists())
                ->columnSpanFull(),
            Select::make('parent_id')->label('Grupo')
                ->helperText('Em branco: vira um grupo (ex.: Pessoal). Com grupo: subcategoria (ex.: Pessoal › Salários).')
                ->options(fn (Get $get, ?AccountPlan $record): array => AccountPlan::query()
                    ->whereNull('parent_id')
                    ->where('type', $get('type') instanceof AccountPlanType ? $get('type')->value : $get('type'))
                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                    ->orderBy('sort')->orderBy('name')
                    ->pluck('name', 'id')->all())
                ->disabled(fn (?AccountPlan $record): bool => (bool) $record?->children()->exists())
                ->placeholder('Nenhum (é um grupo)'),
            TextInput::make('name')->label('Nome')->required()->maxLength(255),
            TextInput::make('code')->label('Código')->placeholder('Ex.: 2.06')->maxLength(20),
            Toggle::make('is_active')->label('Ativa')->default(true)
                ->helperText('Inativa some das listas, mas o histórico continua.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent'))
            ->defaultSort('code')
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->label('Código')->sortable()->placeholder('—'),
                TextColumn::make('name')->label('Categoria')
                    ->formatStateUsing(fn (AccountPlan $record): string => $record->parent_id ? '— '.$record->name : $record->name)
                    ->weight(fn (AccountPlan $record): string => $record->parent_id ? 'normal' : 'bold')
                    ->description(fn (AccountPlan $record): ?string => $record->parent?->name)
                    ->searchable(),
                TextColumn::make('type')->label('Tipo')->badge(),
                ToggleColumn::make('is_active')->label('Ativa'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(AccountPlanType::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (AccountPlan $record): bool => self::canBeDeleted($record)),
            ])
            ->emptyStateHeading('Nenhuma categoria');
    }

    /** Categoria do sistema ou já usada não sai: só fica inativa. */
    public static function canBeDeleted(AccountPlan $record): bool
    {
        return $record->key === null
            && ! $record->children()->exists()
            && ! Bill::query()->where('account_plan_id', $record->id)->exists()
            && ! BillRecurrence::query()->where('account_plan_id', $record->id)->exists()
            && ! FinancialMovement::query()->where('account_plan_id', $record->id)->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAccountPlans::route('/'),
        ];
    }
}
