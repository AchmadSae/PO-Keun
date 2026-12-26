<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Billing\TenantSubscriptionNotice;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's own subscription status (P6-03). Reachable by every signed-in user, also while the
 * subscription is suspended. Invoice number and amount are for the account owner (super-admin) only.
 */
class TenantSubscriptionController extends Controller
{
    public function show(Request $request, TenantSubscriptionNotice $notice): Response
    {
        $current = $notice->current();

        if (! $request->user()->isSuperAdmin()) {
            $current['invoice'] = null;
        }

        return Inertia::render('Dashboard/Subscription/Show', [
            'subscription' => $current,
            'canSeeInvoice' => $request->user()->isSuperAdmin(),
        ]);
    }
}
