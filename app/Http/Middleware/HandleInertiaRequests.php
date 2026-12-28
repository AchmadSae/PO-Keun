<?php

namespace App\Http\Middleware;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\ReceivableService;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Services\PayableAgingService;
use App\Domain\Core\Settings\Models\Setting;
use App\Domain\Platform\Billing\TenantSubscriptionNotice;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Support\ProductionSecurityBaseline;
use App\Support\TenantStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\AlwaysProp;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $lowStockNotifications = [];
        $receivableNotifications = [];
        $payableNotifications = [];
        $activeCashierShift = null;
        $securityWarnings = [];
        $stepUpFreshUntil = null;
        $payableAgingSummary = null;
        $receivableAgingSummary = null;

        // Central (platform) hosts have no tenant database: share platform props only (ADR-0002).
        if (! tenancy()->initialized) {
            return [
                ...parent::share($request),
                'auth' => [
                    'user' => null,
                    'permissions' => [],
                    'super' => false,
                ],
                'platform' => [
                    'user' => $request->user('platform')?->only(['id', 'name', 'email', 'role']),
                ],
                'flash' => $this->flash($request),
            ];
        }

        if ($request->user()) {
            $userId = $request->user()->id;

            // Outlet-scoped props are lazy: share() runs before the `outlet` middleware has set
            // the current outlet; closures are resolved when the response is built (ADR-0004).
            $lowStockNotifications = function () use ($userId) {
                $outletId = app(CurrentOutlet::class)->id();

                return Product::query()
                    ->whereStockAt($outletId, '<=', 0)
                    ->withOutletFigures($outletId)
                    ->whereNotExists(function ($query) use ($userId) {
                        $query->selectRaw('1')
                            ->from('product_notification_reads as pr')
                            ->whereColumn('pr.product_id', 'products.id')
                            ->where('pr.user_id', $userId)
                            ->whereColumn('pr.updated_at', '>=', 'products.updated_at');
                    })
                    ->orderByDesc('products.updated_at')
                    ->limit(10)
                    ->get()
                    ->map(function ($product) use ($outletId) {
                        return [
                            'id' => $product->id,
                            'title' => $product->title,
                            'stock' => (int) ($outletId === null ? $product->stock : $product->outlet_stock),
                            'time' => optional($product->updated_at)->diffForHumans(),
                        ];
                    });
            };

            $payableAgingService = new PayableAgingService;
            $receivableService = new ReceivableService;

            $payableAgingSummary = $payableAgingService->getAgingSummary();
            $receivableAgingSummary = fn () => $receivableService->getAgingSummary();

            $receivableNotifications = fn () => Receivable::whereNot('status', 'paid')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<=', now()->addDays(3))
                ->orderBy('due_date')
                ->limit(5)
                ->get(['id', 'invoice', 'customer_id', 'due_date', 'total', 'paid', 'status'])
                ->map(function ($item) {
                    $remaining = max(0, ($item->total ?? 0) - ($item->paid ?? 0));

                    return [
                        'id' => $item->id,
                        'title' => "Piutang: {$item->invoice}",
                        'subtitle' => 'Sisa '.number_format($remaining, 0, ',', '.'),
                        'time' => optional($item->due_date)->diffForHumans(),
                        'status' => $item->status,
                        'aging_bucket' => $item->aging_bucket,
                    ];
                });

            $payableNotifications = Payable::whereNot('status', 'paid')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<=', now()->addDays(3))
                ->orderBy('due_date')
                ->limit(5)
                ->get(['id', 'document_number', 'due_date', 'total', 'paid', 'status'])
                ->map(function ($item) {
                    $remaining = max(0, ($item->total ?? 0) - ($item->paid ?? 0));

                    return [
                        'id' => $item->id,
                        'title' => "Hutang: {$item->document_number}",
                        'subtitle' => 'Sisa '.number_format($remaining, 0, ',', '.'),
                        'time' => optional($item->due_date)->diffForHumans(),
                        'status' => $item->status,
                        'aging_bucket' => $item->aging_bucket,
                    ];
                });

            $activeShift = CashierShift::withoutOutletScope()
                ->with('user:id,name')
                ->open()
                ->where('user_id', $userId)
                ->latest('opened_at')
                ->first();

            if ($activeShift) {
                $activeCashierShift = app(CashierShiftService::class)->summarizeForDisplay($activeShift);
            }

            $securityWarnings = ProductionSecurityBaseline::issues();

            $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
            if ($confirmedAt > 0) {
                $stepUpFreshUntil = now()
                    ->setTimestamp($confirmedAt + (int) config('auth.password_timeout', 900))
                    ->toISOString();
            }
        }

        $storeProfile = [
            'name' => 'Toko Anda',
            'logo' => null,
            'address' => '',
            'phone' => '',
            'email' => '',
            'website' => '',
            'city' => '',
        ];

        if (Schema::hasTable('settings')) {
            $logo = TenantStorage::url(Setting::get('store_logo'));

            $storeProfile = [
                'name' => Setting::get('store_name', 'Toko Anda'),
                'logo' => $logo,
                'address' => Setting::get('store_address', ''),
                'phone' => Setting::get('store_phone', ''),
                'email' => Setting::get('store_email', ''),
                'website' => Setting::get('store_website', ''),
                'city' => Setting::get('store_city', ''),
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'permissions' => $request->user() ? $request->user()->getPermissions() : [],
                'super' => $request->user() ? $request->user()->isSuperAdmin() : false,
            ],
            'flash' => $this->flash($request),
            'lowStockNotifications' => $lowStockNotifications,
            'receivableNotifications' => $receivableNotifications,
            'payableNotifications' => $payableNotifications,
            'payableAgingSummary' => $payableAgingSummary,
            'receivableAgingSummary' => $receivableAgingSummary,
            'activeCashierShift' => $activeCashierShift,
            'storeProfile' => $storeProfile,
            // ADR-0003: the menu hides what the tenant cannot use; routes enforce it (capability middleware).
            // Lazy: resolved at render time, after ResolveCurrentOutlet set the outlet (ADR-0004 override).
            'capabilities' => fn () => app(CapabilityChecker::class)->all(),
            'businessProfile' => fn () => app(CapabilityChecker::class)->profile(),
            // P6-03: warning for past_due/grace (full access continues); the invoice is shown to the account owner only.
            'subscriptionWarning' => fn () => $this->subscriptionWarning($request),
            'currentOutlet' => fn () => $this->currentOutlet(),
            'outlets' => fn () => $request->user() && Schema::hasTable('outlets')
                ? app(OutletService::class)->accessibleFor($request->user())->map->only(['id', 'code', 'name'])->values()
                : [],
            'security' => [
                'warnings' => $securityWarnings,
                'publicRegistrationEnabled' => config('security.auth.public_registration'),
                'stepUpFreshUntil' => $stepUpFreshUntil,
            ],
        ];
    }

    /**
     * P6-17: messages of with('success') / with('error'), shown by resources/js/Utils/flash.js.
     * Always sent, also on partial reloads, so a page never keeps an old message.
     */
    private function flash(Request $request): AlwaysProp
    {
        return Inertia::always(fn () => [
            'success' => $request->session()->get('success'),
            'error' => $request->session()->get('error'),
        ]);
    }

    private function subscriptionWarning(Request $request): ?array
    {
        if (! tenant() || ! $request->user()) {
            return null;
        }

        $warning = app(TenantSubscriptionNotice::class)->warning();

        if ($warning && ! $request->user()->isSuperAdmin()) {
            $warning['invoice'] = null;
        }

        return $warning;
    }

    private function currentOutlet(): ?array
    {
        $outletId = app(CurrentOutlet::class)->id();
        if ($outletId === null) {
            return null;
        }

        return Outlet::query()->find($outletId)?->only(['id', 'code', 'name', 'address', 'phone', 'business_profile']);
    }
}
