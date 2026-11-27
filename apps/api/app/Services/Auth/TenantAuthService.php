<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Autenticación de usuarios TENANT vía API (Sanctum bearer).
 *
 * Corre bajo tenancy ya inicializado: todas las queries apuntan a la DB del
 * tenant resuelto por subdominio.
 */
class TenantAuthService
{
    public function login(array $credentials): array
    {
        return DB::transaction(fn () => $this->issueToken($credentials));
    }

    private function issueToken(array $credentials): array
    {
        $user = User::where('email', $credentials['email'])->lockForUpdate()->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Las credenciales no son válidas.',
            ]);
        }

        abort_unless(tenant()->isActive() || tenant()->allowsBillingRecovery($user), 403,
            'La clínica no tiene acceso a esta operación.');

        if ($user->is_active === false) {
            throw ValidationException::withMessages([
                'email' => 'Tu cuenta está desactivada. Contacta a tu clínica.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return [
            'token' => $user->createToken('tenant-api', ['*'], now()->addMinutes(config('sanctum.expiration')))->plainTextToken,
            'user' => $user,
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    public function sendPasswordResetLink(string $email): void
    {
        $status = Password::broker('users')->sendResetLink(['email' => $email]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => 'No pudimos enviar el enlace de restablecimiento.',
            ]);
        }
    }

    public function resetPassword(array $data): void
    {
        $status = Password::broker('users')->reset($data, function (User $user, string $password): void {
            DB::transaction(function () use ($user, $password): void {
                $account = User::lockForUpdate()->findOrFail($user->id);
                $account->forceFill(['password' => $password])->save();
                $account->tokens()->delete();
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'El enlace de restablecimiento no es válido o ya expiró.',
            ]);
        }
    }
}
