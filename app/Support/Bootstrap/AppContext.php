<?php

namespace App\Support\Bootstrap;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Domain\Core\Settings\Models\Setting;
use App\Domain\Platform\Billing\TenantSubscriptionNotice;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Models\User;
use App\Support\TenantStorage;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Schema;

/**
 * What a signed-in client needs before it can show anything, shared by the Inertia shared props
 * and /api/v1/me. Outlet-dependent values are only right after the `outlet` middleware ran.
 */
class AppContext
{
    public function __construct(
        private readonly CashierShiftService $cashierShifts,
        private readonly OutletService $outletService,
        private readonly TenantSubscriptionNotice $subscriptionNotice,
        private readonly CurrentOutlet $currentOutlet,
    ) {}

    public function activeShift(int $userId): ?array
    {
        $shift = CashierShift::withoutOutletScope()
            ->with('user:id,name')
            ->open()
            ->where('user_id', $userId)
            ->latest('opened_at')
            ->first();

        return $shift ? $this->cashierShifts->summarizeForDisplay($shift) : null;
    }

    /** @return array{name: ?string, logo: ?string, address: ?string, phone: ?string, email: ?string, website: ?string, city: ?string} */
    public function storeProfile(): array
    {
        $defaults = ['name' => 'Toko Anda', 'logo' => null, 'address' => '', 'phone' => '', 'email' => '', 'website' => '', 'city' => ''];

        if (! Schema::hasTable('settings')) {
            return $defaults;
        }

        return [
            'name' => Setting::get('store_name', 'Toko Anda'),
            'logo' => TenantStorage::url(Setting::get('store_logo')),
            'address' => Setting::get('store_address', ''),
            'phone' => Setting::get('store_phone', ''),
            'email' => Setting::get('store_email', ''),
            'website' => Setting::get('store_website', ''),
            'city' => Setting::get('store_city', ''),
        ];
    }

    /** The timezone the store's dates and times are shown in. */
    public function timezone(): string
    {
        return tenant('timezone') ?: config('app.timezone');
    }

    /** P6-03: warning for past_due/grace; the invoice is shown to the account owner only. */
    public function subscriptionWarning(?User $user): ?array
    {
        if (! tenant() || ! $user) {
            return null;
        }

        return $this->hideInvoice($this->subscriptionNotice->warning(), $user);
    }

    /** The subscription state, including whether it grants access at all. */
    public function subscription(User $user): array
    {
        return $this->hideInvoice($this->subscriptionNotice->current(), $user);
    }

    public function currentOutlet(): ?array
    {
        $outletId = $this->currentOutlet->id();

        return $outletId === null
            ? null
            : Outlet::query()->find($outletId)?->only(['id', 'code', 'name', 'address', 'phone', 'business_profile']);
    }

    /** The outlets the user may work in. */
    public function outlets(?User $user): array
    {
        return $user && Schema::hasTable('outlets')
            ? $this->outletService->accessibleFor($user)->map->only(['id', 'code', 'name'])->values()->all()
            : [];
    }

    public function passwordConfirmedUntil(Session $session): ?string
    {
        $confirmedAt = (int) $session->get('auth.password_confirmed_at', 0);

        return $confirmedAt > 0
            ? now()->setTimestamp($confirmedAt + (int) config('auth.password_timeout', 900))->toISOString()
            : null;
    }

    private function hideInvoice(?array $notice, User $user): ?array
    {
        if ($notice && ! $user->isSuperAdmin()) {
            $notice['invoice'] = null;
        }

        return $notice;
    }
}
