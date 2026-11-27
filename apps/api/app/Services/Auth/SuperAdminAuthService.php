<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Lógica de autenticación del panel de Super Admin (sesión clase Laravel + Inertia).
 */
class SuperAdminAuthService
{
    public function login(array $credentials, bool $remember): void
    {
        if (! Auth::guard('super_admin')->attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'email' => 'Las credenciales no son válidas.',
            ]);
        }

        $admin = Auth::guard('super_admin')->user();

        if ($admin->is_active === false) {
            Auth::guard('super_admin')->logout();

            throw ValidationException::withMessages([
                'email' => 'Tu cuenta está desactivada. Contacta al administrador.',
            ]);
        }

        $admin->forceFill(['last_login_at' => now()])->save();
    }

    public function logout(Request $request): void
    {
        Auth::guard('super_admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function sendPasswordResetLink(string $email): void
    {
        $status = Password::broker('super_admins')->sendResetLink(['email' => $email]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages([
                'email' => 'No pudimos enviar el enlace de restablecimiento.',
            ]);
        }
    }

    public function resetPassword(array $data): void
    {
        $status = Password::broker('super_admins')->reset($data, function (SuperAdmin $user, string $password): void {
            $user->forceFill(['password' => $password])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'El enlace de restablecimiento no es válido o ya expiró.',
            ]);
        }
    }
}