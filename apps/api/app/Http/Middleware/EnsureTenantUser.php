<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifica que el usuario autenticado pertenezca al tenant actual.
 *
 * Debe ejecutarse bajo tenancy ya inicializado (InitializeTenancyByDomain).
 * Guarda los tenants en `tenant_<id>.users`; un usuario solo existe en su DB tenant.
 */
class EnsureTenantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->check() === false) {
            return redirect()->guest('/login');
        }

        return $next($request);
    }
}