<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SuperAdminResetPasswordRequest;
use App\Services\Auth\SuperAdminAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function __construct(
        private readonly SuperAdminAuthService $auth,
    ) {
    }

    public function create(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function store(SuperAdminResetPasswordRequest $request): RedirectResponse
    {
        $this->auth->resetPassword($request->validated());

        return redirect('/login')->with('status', 'Tu contraseña fue actualizada. Inicia sesión.');
    }
}