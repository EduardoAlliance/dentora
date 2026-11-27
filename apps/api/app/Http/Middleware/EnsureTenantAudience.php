<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantAudience
{
    public function handle(Request $request, Closure $next, string $audience): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $allowed = match ($audience) {
            'staff' => in_array($user->role, ['clinic_admin', 'dentist', 'receptionist', 'assistant', 'accountant'], true)
                && ! $user->hasRole('patient'),
            'patient' => $user->isPatient() && $user->patient_id !== null,
            default => false,
        };

        abort_unless($allowed, 403);

        return $next($request);
    }
}
