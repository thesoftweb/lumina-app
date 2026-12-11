<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Resources\Bills\BillResource;
use App\Filament\Widgets\BillsOverviewWidget;
use App\Models\Bill;
use App\Services\Finance\Bills;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBills extends ManageRecords
{
    protected static string $resource = BillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nova conta a pagar')
                ->using(function (array $data): Bill {
                    $installments = ! empty($data['split']) ? (int) $data['installments'] : 1;
                    unset($data['split'], $data['installments']);

                    return app(Bills::class)->create($data, $installments)->first();
                })
                ->successNotificationTitle(fn (Bill $record): string => $record->installment_count > 1
                    ? "{$record->installment_count} parcelas lançadas"
                    : 'Conta lançada'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            BillsOverviewWidget::class,
        ];
    }
}
