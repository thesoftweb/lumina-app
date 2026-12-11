<?php

namespace App\Filament\Resources\Teachers\Actions;

use App\Models\Teacher;
use App\Services\Teachers\TeacherAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Ações da secretaria sobre o acesso do professor ao painel. */
class TeacherAccessActions
{
    /** @return array<int, Action> */
    public static function all(): array
    {
        return [self::grant(), self::resetPassword(), self::block(), self::unblock()];
    }

    public static function grant(): Action
    {
        return Action::make('grantAccess')
            ->label('Dar acesso')
            ->icon('heroicon-o-key')
            ->color('success')
            ->visible(fn (Teacher $record): bool => self::canManage() && $record->user_id === null)
            ->requiresConfirmation()
            ->modalDescription(fn (Teacher $record): string => $record->email
                ? "O login será {$record->email}. A senha provisória aparece em seguida."
                : 'Cadastre o e-mail do professor antes: ele é o login.')
            ->action(fn (Teacher $record, TeacherAccess $access) => self::run(fn () => self::notifyPassword($record, $access->grant($record), 'Acesso criado')));
    }

    public static function resetPassword(): Action
    {
        return Action::make('resetPassword')
            ->label('Gerar nova senha')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(fn (Teacher $record): bool => self::canManage() && $record->user_id !== null)
            ->requiresConfirmation()
            ->modalDescription('A senha atual deixa de funcionar. O professor troca a nova senha no próximo acesso.')
            ->action(fn (Teacher $record, TeacherAccess $access) => self::run(fn () => self::notifyPassword($record, $access->resetPassword($record), 'Nova senha gerada')));
    }

    public static function block(): Action
    {
        return Action::make('blockAccess')
            ->label('Bloquear acesso')
            ->icon('heroicon-o-lock-closed')
            ->color('danger')
            ->visible(fn (Teacher $record): bool => self::canManage() && $record->user && $record->user->blocked_at === null)
            ->requiresConfirmation()
            ->modalDescription('O professor não entra mais no painel. Notas, chamadas e diários lançados continuam no sistema.')
            ->action(function (Teacher $record, TeacherAccess $access): void {
                $access->block($record);
                Notification::make()->title('Acesso bloqueado')->success()->send();
            });
    }

    public static function unblock(): Action
    {
        return Action::make('unblockAccess')
            ->label('Liberar acesso')
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->visible(fn (Teacher $record): bool => self::canManage() && $record->user?->blocked_at !== null)
            ->requiresConfirmation()
            ->action(function (Teacher $record, TeacherAccess $access): void {
                $access->unblock($record);
                Notification::make()->title('Acesso liberado')->success()->send();
            });
    }

    public static function notifyPassword(Teacher $teacher, string $password, string $title): void
    {
        $teacher->refresh();

        Notification::make()
            ->title($title)
            ->body("Login: {$teacher->user->email}<br>Senha provisória: <strong>{$password}</strong><br>Repasse ao professor. Ele troca a senha no primeiro acesso; esta senha não aparece de novo.")
            ->success()
            ->persistent()
            ->send();
    }

    private static function canManage(): bool
    {
        return (bool) Auth::user()?->hasAnyRole(['secretary', 'admin']);
    }

    private static function run(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            Notification::make()->title('Não foi possível concluir')->body(collect($exception->errors())->flatten()->first())->danger()->send();
        }
    }
}
