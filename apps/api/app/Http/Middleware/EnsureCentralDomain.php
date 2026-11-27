<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Bloquea el acceso a rutas centrales desde subdominios de tenant.
 * Complemento de PreventAccessFromCentralDomains (que bloquea lo inverso).
 */
class EnsureCentralDomain
{
    public function handle(Request $request, Closure $next)
    {
        if (in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            return $next($request);
        }

        abort(404);
    }
}