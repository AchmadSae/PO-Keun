<?php

namespace App\Domain\Core\Outlet\Http\Controllers\Api\V1;

use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OutletSwitchController extends Controller
{
    /** Ganti outlet aktif */
    public function __invoke(Request $request, OutletService $outlets): JsonResponse
    {
        $validated = $request->validate(['outlet_id' => ['required', 'integer']]);
        $outlet = $outlets->assertCanSwitch($request->user(), (int) $validated['outlet_id']);

        $request->session()->put(ResolveCurrentOutlet::SESSION_KEY, $outlet->id);

        return response()->json(['data' => ['current_outlet' => $outlet->only(['id', 'code', 'name', 'address', 'phone', 'business_profile'])]]);
    }
}
