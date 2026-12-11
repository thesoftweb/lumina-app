<?php

namespace App\Filament\Resources\Bills\Tables;

use App\Enums\Finance\AccountPlanType;
use App\Enums\Finance\BillSituation;
use App\Filament\Resources\Bills\Actions\BillActions;
use App\Models\AccountPlan;
use App\Models\Bill;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'category.parent', 'account']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('due_date')->orderBy('id'))
            ->columns([
                TextColumn::make('due_date')->label('Vencimento')->date('d/m/Y')->sortable(),
                TextColumn::make('description')->label('Conta')->weight('semibold')->wrap()
                    ->formatStateUsing(fn (Bill $record): string => $record->titleLabel())
                    ->description(fn (Bill $record): ?string => $record->supplier?->name)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query) => $query
                        ->where('description', 'like', "%{$search}%")
                        ->orWhere('document_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn (Builder $query) => $query->where('name', 'like', "%{$search}%")))),
                TextColumn::make('category.name')->label('Categoria')->toggleable()
                    ->formatStateUsing(fn (Bill $record): string => $record->category?->fullName() ?? '—'),
                TextColumn::make('amount')->label('Valor')->money('BRL', locale: 'pt_BR')->sortable()->alignEnd()
                    ->description(fn (Bill $record): ?string => $record->paid_amount !== null && (float) $record->paid_amount !== (float) $record->amount
                        ? 'Pago: R$ '.number_format((float) $record->paid_amount, 2, ',', '.')
                        : null),
                TextColumn::make('situation')->label('Situação')->badge()
                    ->state(fn (Bill $record): BillSituation => $record->situation())
                    ->description(fn (Bill $record): ?string => $record->paid_on
                        ? $record->paid_on->format('d/m').' · '.$record->account?->name
                        : null),
            ])
            ->filters([
                SelectFilter::make('situation')->label('Situação')
                    ->options(['open' => 'Em aberto (todas)'] + collect(BillSituation::cases())->mapWithKeys(fn (BillSituation $case): array => [$case->value => $case->getLabel()])->all())
                    ->default('open')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'open' => $query->open(),
                        default => $query->inSituation(BillSituation::from($data['value'])),
                    }),
                SelectFilter::make('supplier_id')->label('Favorecido')->relationship('supplier', 'name')->searchable()->preload(),
                SelectFilter::make('account_plan_id')->label('Categoria')
                    ->options(fn (): array => AccountPlan::groupedOptions(AccountPlanType::Expense)),
                Filter::make('due_between')
                    ->schema([
                        DatePicker::make('from')->label('Vencimento de'),
                        DatePicker::make('until')->label('Vencimento até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('due_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('due_date', '<=', $date))),
            ])
            ->recordActions([
                BillActions::pay(),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make()->visible(fn (Bill $record): bool => $record->isOpen()),
                    BillActions::file('anexo'),
                    BillActions::file('comprovante'),
                    BillActions::undoPayment(),
                    BillActions::cancel(),
                    BillActions::reopen(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BillActions::payMany(),
            ])
            ->emptyStateHeading('Nenhuma conta nesta lista')
            ->emptyStateDescription('Lance as contas avulsas aqui. O que se repete todo mês vai em Contas fixas.');
    }
}
