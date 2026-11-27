<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use App\Http\Middleware\InitializeTenancy;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Rutas del TENANT
|--------------------------------------------------------------------------
|
| Los subdominios de clínica (<tenant>.dental-system.test) los sirve Next.js
| (PASO 11-13). La API del tenant vive en api.dental-system.test y resuelve
| el tenant por header/env (PASO 2.4 → ResolveTenant).
|
*/

Route::middleware([
    'web',
    InitializeTenancy::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    // sin rutas por ahora; la UI del tenant es Next.js
});