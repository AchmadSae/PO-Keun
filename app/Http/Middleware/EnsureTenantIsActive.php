<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\Tenant;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks tenant routes while the tenant is still provisioning, suspended or archived
 * (PRD §12.3). Data stays intact for backup/export; only operational access stops.
 */
class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Tenant|null $tenant */
        $tenant = tenant();

        if (! $tenant) {
            abort(404);
        }

        if (! $tenant->isActive()) {
            throw new ApiException(Response::HTTP_SERVICE_UNAVAILABLE, 'tenant_inactive', __('Akun bisnis ini sedang tidak aktif.'));
        }

        return $next($request);
    }
}
