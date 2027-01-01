<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Http\Controllers\Controller;
use App\Support\Bootstrap\AppContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /** Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko */
    public function __invoke(Request $request, AppContext $context, CapabilityChecker $capabilities): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar,
                'email_verified' => $user->hasVerifiedEmail(),
                'must_change_password' => (bool) $user->must_change_password,
            ],
            'is_super_admin' => $user->isSuperAdmin(),
            'permissions' => $user->getPermissions()->keys()->values(),
            'capabilities' => array_values($capabilities->all()),
            'business_profile' => $capabilities->profile(),
            'current_outlet' => $context->currentOutlet(),
            'outlets' => $context->outlets($user),
            'active_shift' => $context->activeShift($user->id),
            'subscription' => $context->subscription($user),
            'store' => $context->storeProfile(),
            'password_confirmed_until' => $context->passwordConfirmedUntil($request->session()),
        ]]);
    }
}
