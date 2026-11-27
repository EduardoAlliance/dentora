<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Requests\Api\Auth\ResetPasswordRequest;
use App\Http\Resources\Auth\LoginResource;
use App\Http\Resources\UserResource;
use App\Services\Auth\TenantAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autenticación de usuarios de clínica (tenant) vía API con Sanctum bearer.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly TenantAuthService $auth,
    ) {
    }

    public function login(LoginRequest $request): LoginResource
    {
        return new LoginResource($this->auth->login($request->validated()));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->auth->sendPasswordResetLink($request->validated('email'));

        return response()->json([
            'message' => 'Te enviamos un enlace de restablecimiento por correo si la cuenta existe.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->auth->resetPassword($request->validated());

        return response()->json([
            'message' => 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.',
        ]);
    }
}