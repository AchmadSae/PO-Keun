<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Billing\TenantSubscriptionNotice;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard gate (P6-03): while the tenant's subscription grants nothing (suspended, cancelled,
 * expired, none) every dashboard page leads to the subscription page, which explains the status.
 * Login, logout, the profile and that page stay reachable; data is untouched. The capability
 * middleware still denies each business route on its own, this gate only makes the reason visible.
 *
 * past_due and grace are not gated: they keep full access (the layout shows a warning).
 */
class EnsureSubscriptionGrants
{
    public function __construct(private readonly TenantSubscriptionNotice $notice) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('subscription.*', 'profile.*', 'password.update', 'logout') || $this->notice->current()['grants']) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            throw new ApiException(Response::HTTP_FORBIDDEN, 'subscription_inactive', __('Langganan tidak aktif.'));
        }

        return redirect()->route('subscription.show');
    }
}
