<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege una ruta bajo un permiso granular spatie.
 *
 * Uso: ->middleware('tenant_permission:cash.close')
 */
class CheckTenantPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'No autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $allowed = $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            logger()->warning('Tenant permission missing', ['tenant_id' => tenant()?->getTenantKey(), 'permission' => $permission]);
            $allowed = false;
        }

        if (! $allowed) {
            return response()->json(
                ['message' => 'No tienes permiso para realizar esta acción.', 'permission' => $permission],
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
