<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SuperAdminForgotPasswordRequest;
use App\Services\Auth\SuperAdminAuthService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public function __construct(
        private readonly SuperAdminAuthService $auth,
    ) {
    }

    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function store(SuperAdminForgotPasswordRequest $request): RedirectResponse
    {
        $this->auth->sendPasswordResetLink($request->validated('email'));

        return back()->with('status', 'Te enviamos un enlace de restablecimiento por correo si la cuenta existe.');
    }
}