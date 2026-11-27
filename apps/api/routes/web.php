<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de REDIRECCIÓN por host
|--------------------------------------------------------------------------
|
| `/` redirige según el dominio:
|   - dominio central  → /login (Super Admin, Inertia)
|   - subdominio tenant → /clinic (panel de la clínica, Next.js en PASO 12)
|
*/

Route::get('/', function () {
    return redirect(
        in_array(request()->getHost(), config('tenancy.central_domains'), true)
            ? '/login'
            : '/clinic'
    );
});