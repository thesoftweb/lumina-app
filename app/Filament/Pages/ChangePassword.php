<?php

namespace App\Filament\Pages;

use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Troca de senha de qualquer usuário do painel. Com senha provisória (gerada pela secretaria), o painel
 * só libera as outras telas depois desta troca (middleware EnsurePasswordIsChanged).
 */
class ChangePassword extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'trocar-senha';

    protected static ?string $title = 'Trocar senha';

    protected string $view = 'filament.pages.change-password';

    /** @var array{current_password?: string, password?: string, password_confirmation?: string} */
    public array $data = [];

    public static function canAccess(): bool
    {
        return Auth::check();
    }

    public function getSubheading(): ?string
    {
        return $this->mustChange()
            ? 'Você entrou com uma senha provisória. Crie a sua senha para continuar.'
            : null;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('current_password')
                    ->label('Senha atual')
                    ->password()
                    ->revealable()
                    ->required()
                    ->currentPassword()
                    ->hidden(fn (): bool => $this->mustChange()),
                TextInput::make('password')
                    ->label('Nova senha')
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(Password::min(8))
                    ->different('current_password')
                    ->confirmed()
                    ->helperText('Pelo menos 8 caracteres.'),
                TextInput::make('password_confirmation')
                    ->label('Repita a nova senha')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = Auth::user();

        if (Hash::check($data['password'], $user->password)) {
            $this->addError('data.password', 'A nova senha precisa ser diferente da atual.');

            return;
        }

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        // Mantém a sessão atual válida depois da troca (AuthenticateSession compara o hash da senha)
        session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());

        Notification::make()->title('Senha alterada')->success()->send();
        $this->redirect(filament()->getUrl());
    }

    private function mustChange(): bool
    {
        return (bool) Auth::user()?->must_change_password;
    }
}
