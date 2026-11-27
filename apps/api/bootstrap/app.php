<?php

use App\Http\Middleware\CheckTenantPermission;
use App\Http\Middleware\EnsureCentralDomain;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureTenantAudience;
use App\Http\Middleware\EnsureTenantAccess;
use App\Http\Middleware\EnsureTenantUser;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\InitializeTenancy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->api(prepend: [
            InitializeTenancy::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantAudience::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, CheckTenantPermission::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantAccess::class);

        $middleware->alias([
            'central_domain' => EnsureCentralDomain::class,
            'super_admin' => EnsureSuperAdmin::class,
            'tenant_user' => EnsureTenantUser::class,
            'tenant_permission' => CheckTenantPermission::class,
            'tenant_audience' => EnsureTenantAudience::class,
            'tenant_access' => EnsureTenantAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
