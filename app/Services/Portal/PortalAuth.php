<?php

namespace App\Services\Portal;

use App\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Acesso da família ao portal: CPF do responsável + data de nascimento de um dos alunos. A sessão guarda
 * só o id do responsável.
 */
class PortalAuth
{
    public const SESSION_KEY = 'portal_customer_id';

    /** Responsável com esse CPF (gravado com ou sem pontuação) e um aluno nascido na data informada. */
    public static function attempt(string $document, CarbonInterface $birthDate): ?Customer
    {
        $digits = preg_replace('/\D/', '', $document);

        if (strlen($digits) !== 11) {
            return null;
        }

        $formatted = substr($digits, 0, 3).'.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-'.substr($digits, 9, 2);

        return Customer::query()
            ->whereIn('document', [$digits, $formatted])
            ->whereHas('students', fn ($query) => $query
                ->whereDate('date_of_birth', $birthDate->toDateString())
                ->whereHas('enrollments'))
            ->first();
    }

    public static function login(Customer $customer): void
    {
        session()->regenerate();
        session()->put(self::SESSION_KEY, $customer->getKey());
    }

    public static function logout(): void
    {
        session()->forget(self::SESSION_KEY);
        session()->invalidate();
        session()->regenerateToken();
    }

    public static function customer(): ?Customer
    {
        $id = session(self::SESSION_KEY);

        return $id ? Customer::query()->find($id) : null;
    }

    /** "529.982.247-25", qualquer que seja o formato gravado. */
    public static function formatDocument(?string $document): string
    {
        $digits = preg_replace('/\D/', '', (string) $document);

        return strlen($digits) === 11
            ? substr($digits, 0, 3).'.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-'.substr($digits, 9, 2)
            : (string) $document;
    }

    /** Ids dos alunos do responsável: tudo que o portal mostra passa por aqui. */
    public static function studentIds(Customer $customer): Collection
    {
        return $customer->students()->pluck('id');
    }
}
