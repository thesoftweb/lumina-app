<?php

namespace App\Filament\Resources\Customers\Actions;

use App\Models\ContactUpdateRequest;
use App\Models\Customer;
use App\Services\AsaasService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

/** Celular e e-mail que a família informou pelo portal: a secretaria aplica no cadastro ou descarta. */
class ReviewContactUpdateActions
{
    /** @return array<int, Action> */
    public static function make(): array
    {
        return [self::apply(), self::discard()];
    }

    public static function apply(): Action
    {
        return Action::make('apply_contact_update')
            ->label('Aplicar contato do portal')
            ->icon('heroicon-o-check-circle')
            ->color('warning')
            ->visible(fn (Customer $record): bool => $record->pendingContactUpdate !== null)
            ->requiresConfirmation()
            ->modalHeading('Atualização de contato enviada pela família')
            ->modalDescription(fn (Customer $record): string => self::describe($record))
            ->modalSubmitActionLabel('Aplicar no cadastro')
            ->action(function (Customer $record): void {
                $record->pendingContactUpdate?->apply(Auth::user());

                // Cobranças futuras já saem com o contato novo
                if ($record->asaas_customer_id) {
                    rescue(fn () => app(AsaasService::class)->createOrUpdateCustomer($record->refresh()), report: false);
                }

                Notification::make()->title('Contato atualizado no cadastro')->success()->send();
            })
            ->after(fn ($livewire) => method_exists($livewire, 'refreshFormData') ? $livewire->refreshFormData(['phone', 'email']) : null);
    }

    public static function discard(): Action
    {
        return Action::make('discard_contact_update')
            ->label('Descartar contato do portal')
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->visible(fn (Customer $record): bool => $record->pendingContactUpdate !== null)
            ->requiresConfirmation()
            ->modalHeading('Descartar a atualização de contato?')
            ->modalDescription(fn (Customer $record): string => self::describe($record).' O cadastro continua como está.')
            ->modalSubmitActionLabel('Descartar')
            ->action(function (Customer $record): void {
                $record->pendingContactUpdate?->discard(Auth::user());

                Notification::make()->title('Atualização descartada')->success()->send();
            });
    }

    private static function describe(Customer $record): string
    {
        /** @var ContactUpdateRequest|null $request */
        $request = $record->pendingContactUpdate;

        if (! $request) {
            return '';
        }

        $lines = array_filter([
            $request->phone ? 'Celular: '.($record->phone ?: 'não informado').' → '.$request->phone : null,
            $request->email ? 'E-mail: '.($record->email ?: 'não informado').' → '.$request->email : null,
            $request->notes ? 'Observação: '.$request->notes : null,
        ]);

        return 'Enviada em '.$request->created_at->format('d/m/Y H:i').'. '.implode('. ', $lines).'.';
    }
}
