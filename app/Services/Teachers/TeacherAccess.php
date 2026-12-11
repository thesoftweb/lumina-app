<?php

namespace App\Services\Teachers;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acesso do professor ao painel, criado e mantido pela secretaria no cadastro do professor. O login é o
 * e-mail do professor; a senha provisória é mostrada uma vez para ser repassada e precisa ser trocada no
 * primeiro acesso.
 */
class TeacherAccess
{
    /** Letras e números sem os que se confundem (0/O, 1/l/I). */
    private const PASSWORD_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return string a senha provisória */
    public function grant(Teacher $teacher): string
    {
        $email = mb_strtolower(trim((string) $teacher->email));

        if ($email === '') {
            throw ValidationException::withMessages(['data.email' => 'Informe o e-mail do professor: ele é o login de acesso.']);
        }

        if ($teacher->user_id) {
            throw ValidationException::withMessages(['data.email' => 'Este professor já tem acesso.']);
        }

        $this->assertEmailAvailable($email);
        $existing = User::query()->where('email', $email)->first();
        $password = self::temporaryPassword();

        DB::transaction(function () use ($teacher, $email, $existing, $password): void {
            $user = $existing ?? new User;
            $user->forceFill([
                'name' => $teacher->name,
                'email' => $email,
                'password' => $password,
                'company_id' => $user->company_id ?? auth()->user()?->company_id,
                'must_change_password' => true,
                'blocked_at' => null,
            ])->save();
            $user->syncRoles(['teacher']);

            $teacher->forceFill(['user_id' => $user->id])->save();
        });

        return $password;
    }

    /** @return string a nova senha provisória */
    public function resetPassword(Teacher $teacher): string
    {
        $user = $this->user($teacher);
        $password = self::temporaryPassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        return $password;
    }

    public function block(Teacher $teacher): void
    {
        $this->user($teacher)->forceFill(['blocked_at' => now()])->save();
    }

    public function unblock(Teacher $teacher): void
    {
        $this->user($teacher)->forceFill(['blocked_at' => null])->save();
    }

    /** Mantém o login (e-mail) e o nome do usuário iguais aos do cadastro do professor. */
    public function syncUser(Teacher $teacher): void
    {
        $user = $teacher->user;

        if (! $user) {
            return;
        }

        $email = mb_strtolower(trim((string) $teacher->email));
        $this->assertEmailAvailable($email, $user);

        $user->forceFill(['name' => $teacher->name, 'email' => $email !== '' ? $email : $user->email])->save();
    }

    /**
     * O e-mail pode ser o login deste professor? Sem acesso ainda ($own nulo), um usuário professor que
     * sobrou sem cadastro pode ser reaproveitado; qualquer outro usuário com o e-mail impede.
     */
    public function assertEmailAvailable(?string $email, ?User $own = null): void
    {
        $email = mb_strtolower(trim((string) $email));

        if ($email === '') {
            return;
        }

        $other = User::query()->where('email', $email)->when($own, fn ($query) => $query->whereKeyNot($own->id))->first();

        if ($other && ($own || $other->teacher()->exists() || ! $other->hasRole('teacher'))) {
            throw ValidationException::withMessages(['data.email' => 'Este e-mail já é usado por outro usuário do sistema.']);
        }
    }

    /** Situação do acesso, para a secretaria. */
    public static function status(Teacher $teacher): string
    {
        $user = $teacher->user;

        return match (true) {
            ! $user => 'Sem acesso',
            $user->blocked_at !== null => 'Bloqueado',
            (bool) $user->must_change_password => 'Senha provisória',
            default => 'Ativo',
        };
    }

    public static function temporaryPassword(): string
    {
        $pick = fn (int $length): string => collect(range(1, $length))
            ->map(fn (): string => self::PASSWORD_ALPHABET[random_int(0, strlen(self::PASSWORD_ALPHABET) - 1)])
            ->implode('');

        return $pick(4).'-'.$pick(4);
    }

    private function user(Teacher $teacher): User
    {
        return $teacher->user ?? throw ValidationException::withMessages(['teacher' => 'Este professor ainda não tem acesso ao sistema.']);
    }
}
