<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\HttpFoundation\Response;

class InitializeTenancy
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/health', 'api/health/database', 'api/webhooks/*', 'api/webhook/mercadopago')) {
            return $next($request);
        }

        $host = $request->getHost();
        $internalHost = config('tenancy.internal_api_host');

        if ($request->is('api/google/calendar/callback')) {
            $state = $request->query('state');
            $tenant = is_string($state) && preg_match('/\A[a-z0-9][a-z0-9-]*\z/', $state)
                ? Tenant::find($state)
                : null;
        } elseif (in_array($host, config('tenancy.central_domains'), true)
            || str_starts_with($host, 'www.')) {
            abort(404);
        } elseif ($host === $internalHost) {
            $secret = config('tenancy.internal_api_secret');
            $local = app()->environment('local') && ! $secret;

            if (! $local && (! is_string($secret) || $secret === ''
                || ! hash_equals($secret, (string) $request->header('X-Tenant-Service-Token')))) {
                abort(403);
            }

            $slug = $request->header('X-Tenant') ?? ($local ? $request->query('tenant') : null);
            if (! is_string($slug) || ! preg_match('/\A[a-z0-9][a-z0-9-]*\z/', $slug)
                || in_array($slug, ['api', 'central', 'www'], true)) {
                abort(404);
            }

            $domain = $slug.'.'.config('tenancy.domain_suffix');
            $tenant = Domain::where('domain', $domain)->first()?->tenant;
        } else {
            $domain = Domain::where('domain', $host)->first();
            $tenant = $domain?->tenant;
        }

        if (! $tenant) {
            abort(404, 'Tenant no identificado.');
        }

        try {
            tenancy()->initialize($tenant);

            return $next($request);
        } finally {
            tenancy()->end();
        }
    }
}
