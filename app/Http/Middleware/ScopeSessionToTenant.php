<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds a session to the tenant that created it. A session presented on another
 * tenant's host is discarded before authentication runs (defense in depth on top of
 * tenant-database sessions; also protects shared stores such as redis).
 */
class ScopeSessionToTenant
{
    public const KEY = '_tenant';

    public function handle(Request $request, Closure $next): Response
    {
        $tenantKey = tenant()?->getTenantKey();

        if ($tenantKey !== null && $request->hasSession()) {
            $session = $request->session();
            $owner = $session->get(self::KEY);

            if ($owner !== null && $owner !== $tenantKey) {
                $session->invalidate();
                $session->regenerateToken();
            }

            $session->put(self::KEY, $tenantKey);
        }

        return $next($request);
    }
}
