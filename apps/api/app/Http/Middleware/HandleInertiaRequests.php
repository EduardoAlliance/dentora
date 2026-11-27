<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Resources\SuperAdminResource;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Configura el request/response de Inertia para el panel de Super Admin.
 * Comparte el usuario autenticado (guard super_admin) con la aplicación React.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $admin = $request->user('super_admin');

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $admin ? new SuperAdminResource($admin) : null,
            ],
            'flash' => [
                'status' => $request->session()->get('status'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }
}