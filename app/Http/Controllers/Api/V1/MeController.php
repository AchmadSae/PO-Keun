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
            /** @var list<string> */
            'permissions' => $user->getPermissions()->keys()->values(),
            /** @var list<string> */
            'capabilities' => array_values($capabilities->all()),
            'business_profile' => $capabilities->profile(),
            /** @var array{id: int, code: string, name: string, address: string|null, phone: string|null, business_profile: string|null}|null */
            'current_outlet' => $context->currentOutlet(),
            /** @var list<array{id: int, code: string, name: string}> */
            'outlets' => $context->outlets($user),
            'active_shift' => $context->activeShift($user->id),
            /** @var array{status: 'trialing'|'active'|'past_due'|'grace'|'suspended'|'cancelled'|'expired'|'none', grants: bool, suspends_at: string|null, invoice: array{number: string, amount: int, due_at: string|null}|null} */
            'subscription' => $context->subscription($user),
            /** @var array{name: string|null, logo: string|null, address: string|null, phone: string|null, email: string|null, website: string|null, city: string|null, timezone: string} */
            'store' => [...$context->storeProfile(), 'timezone' => $context->timezone()],
            'password_confirmed_until' => $context->passwordConfirmedUntil($request->session()),
        ]]);
    }
}
