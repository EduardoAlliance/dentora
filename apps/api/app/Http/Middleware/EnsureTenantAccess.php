<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantAccess
{
    public function handle(Request $request, Closure $next, string $mode = 'clinical'): Response
    {
        /** @var Tenant $tenant */
        $tenant = tenant();
        if ($mode === 'public') {
            abort_unless($tenant?->isActive(), 403);

            return $next($request);
        }

        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 401);

        abort_unless($tenant && ($mode === 'logout' || $tenant->isActive()
            || ($mode === 'billing' && $tenant->allowsBillingRecovery($user))), 403,
            'La clínica no tiene acceso a esta operación.');

        return $next($request);
    }
}
