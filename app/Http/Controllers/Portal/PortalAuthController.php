<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

class PortalAuthController extends Controller
{
    /** Erros seguidos bloqueiam o endereço de rede por um tempo: impede testar CPFs em sequência. */
    private const MAX_FAILED_ATTEMPTS = 10;

    private const LOCKOUT_SECONDS = 900;

    public const FAILED_MESSAGE = 'CPF ou data de nascimento não conferem. Confira os dados ou fale com a secretaria.';

    public function login()
    {
        return PortalAuth::customer() ? redirect()->route('portal.show') : view('portal.login');
    }

    public function access(Request $request)
    {
        $data = $request->validate([
            'document' => ['required', 'string', 'max:20'],
            'birth_date' => ['required', 'date', 'before:today'],
        ], [
            'document.required' => 'Informe o CPF do responsável.',
            'birth_date.required' => 'Informe a data de nascimento de um dos alunos.',
            'birth_date.date' => 'Informe uma data válida.',
            'birth_date.before' => 'Informe uma data válida.',
        ]);

        $attempts = 'portal-access:'.$request->ip();

        if (RateLimiter::tooManyAttempts($attempts, self::MAX_FAILED_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($attempts) / 60);

            return back()->withErrors(['document' => "Muitas tentativas. Aguarde {$minutes} minuto(s) e tente de novo."])->onlyInput('document');
        }

        $customer = PortalAuth::attempt($data['document'], Carbon::parse($data['birth_date']));

        if (! $customer) {
            RateLimiter::hit($attempts, self::LOCKOUT_SECONDS);

            return back()->withErrors(['document' => self::FAILED_MESSAGE])->onlyInput('document');
        }

        PortalAuth::login($customer);

        return redirect()->route('portal.show');
    }

    public function logout()
    {
        PortalAuth::logout();

        return redirect()->route('portal.login')->with('status', 'Você saiu do portal.');
    }
}
