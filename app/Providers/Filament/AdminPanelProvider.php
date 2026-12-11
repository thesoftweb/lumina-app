<?php

namespace App\Providers\Filament;

use App\Filament\Pages\ChangePassword;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Css;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Link "Esqueceu a senha?" no login; envia o e-mail de redefinição (configure o MAIL_* no .env)
            ->passwordReset()
            ->userMenuItems([
                Action::make('changePassword')
                    ->label('Trocar senha')
                    ->icon('heroicon-o-key')
                    ->url(fn (): string => ChangePassword::getUrl()),
            ])
            ->strictAuthorization()
            // Visual: ver public/css/theme.css. Escuro por padrão; o usuário troca no menu do avatar.
            ->colors([
                'primary' => Color::Indigo,
                'gray' => Color::Zinc,
            ])
            ->font('Geist')
            ->defaultThemeMode(ThemeMode::Dark)
            ->sidebarWidth('16rem')
            ->assets([
                Css::make('enrollment-wizard', asset('css/enrollment-wizard.css')),
                Css::make('reports', asset('css/reports.css')),
                // Depois dos outros: sobrescreve o visual padrão do Filament.
                Css::make('theme', asset('css/theme.css')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsurePasswordIsChanged::class,
            ]);
    }
}
