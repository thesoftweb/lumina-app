<?php

namespace App\Http\Middleware;

use App\Filament\Pages\ChangePassword;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Com senha provisória, o usuário só acessa a troca de senha (e o sair) até criar a dele. */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password
            && ! $request->routeIs(ChangePassword::getRouteName(), 'filament.admin.auth.logout', 'livewire.*')
            && $request->isMethod('GET')) {
            return redirect()->to(ChangePassword::getUrl());
        }

        return $next($request);
    }
}
