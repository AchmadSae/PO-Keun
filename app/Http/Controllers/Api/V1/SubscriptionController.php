<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Capabilities\PlanLimits;
use App\Http\Controllers\Controller;
use App\Support\Bootstrap\AppContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    /** Status langganan toko dan batas paketnya */
    public function __invoke(Request $request, AppContext $context, PlanLimits $limits): JsonResponse
    {
        return response()->json(['data' => [
            ...$context->subscription($request->user()),
            'can_see_invoice' => $request->user()->isSuperAdmin(),
            'limits' => ['outlets' => $limits->limit('outlets'), 'users' => $limits->limit('users')],
        ]]);
    }
}
