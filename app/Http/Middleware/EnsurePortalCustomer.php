<?php

namespace App\Http\Middleware;

use App\Services\Portal\PortalAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Páginas do portal: só com a família identificada. Sem sessão, volta ao acesso (ou 401 em JSON). */
class EnsurePortalCustomer
{
    public const EXPIRED_MESSAGE = 'Sua sessão terminou. Entre novamente no portal.';

    public function handle(Request $request, Closure $next): Response
    {
        $customer = PortalAuth::customer();

        if (! $customer) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => self::EXPIRED_MESSAGE], 401)
                : redirect()->route('portal.login')->withErrors(['document' => self::EXPIRED_MESSAGE]);
        }

        $request->attributes->set('portalCustomer', $customer);
        View::share('portalCustomer', $customer);

        return $next($request);
    }
}
