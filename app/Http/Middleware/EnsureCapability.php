<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard `capability:<code>[,<code>...]` (ADR-0003 rule 4: the backend blocks, not
 * only the menu). Every listed code must be active for the current tenant.
 *
 * Denied API routes answer 404 so a public endpoint does not reveal that the feature
 * exists for another kind of business; dashboard routes answer 403.
 */
class EnsureCapability
{
    public function __construct(private readonly CapabilityChecker $capabilities) {}

    public function handle(Request $request, Closure $next, string ...$codes): Response
    {
        foreach ($codes as $code) {
            if (! $this->capabilities->allows($code)) {
                $message = 'Fitur ini tidak tersedia untuk paket atau profil bisnis Anda.';

                // ADR-0008: a signed-in /api/v1 user is told why; a public endpoint stays a 404.
                if (ApiException::appliesTo($request) && ! $request->is('api/v1/public/*')) {
                    throw new ApiException(403, 'capability_unavailable', $message);
                }

                abort($request->is('api/*') ? 404 : 403, $message);
            }
        }

        return $next($request);
    }
}
