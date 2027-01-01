<?php

namespace App\Http\Middleware;

use App\Domain\Core\Customer\Services\ReceivableService;
use App\Domain\Core\Purchasing\Services\PayableAgingService;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Support\Bootstrap\AppContext;
use App\Support\Bootstrap\Notifications;
use App\Support\ProductionSecurityBaseline;
use Illuminate\Http\Request;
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

        $context = app(AppContext::class);

        if ($request->user()) {
            $userId = $request->user()->id;
            $notifications = app(Notifications::class);

            // Outlet-scoped props are lazy: share() runs before the `outlet` middleware has set
            // the current outlet; closures are resolved when the response is built (ADR-0004).
            $lowStockNotifications = function () use ($userId, $notifications) {
                $outletId = app(CurrentOutlet::class)->id();

                return $notifications->lowStock($userId, $outletId)->map(fn ($product) => [
                    'id' => $product->id,
                    'title' => $product->title,
                    'stock' => (int) ($outletId === null ? $product->stock : $product->outlet_stock),
                    'time' => optional($product->updated_at)->diffForHumans(),
                ]);
            };

            $payableAgingSummary = (new PayableAgingService)->getAgingSummary();
            $receivableAgingSummary = fn () => (new ReceivableService)->getAgingSummary();

            $due = fn (string $title, $item) => [
                'id' => $item->id,
                'title' => $title,
                'subtitle' => 'Sisa '.number_format(max(0, ($item->total ?? 0) - ($item->paid ?? 0)), 0, ',', '.'),
                'time' => optional($item->due_date)->diffForHumans(),
                'status' => $item->status,
                'aging_bucket' => $item->aging_bucket,
            ];

            $receivableNotifications = fn () => $notifications->dueReceivables()
                ->map(fn ($item) => $due("Piutang: {$item->invoice}", $item));

            $payableNotifications = $notifications->duePayables()
                ->map(fn ($item) => $due("Hutang: {$item->document_number}", $item));

            $activeCashierShift = $context->activeShift($userId);

            $securityWarnings = ProductionSecurityBaseline::issues();

            $stepUpFreshUntil = $context->passwordConfirmedUntil($request->session());
        }

        $storeProfile = $context->storeProfile();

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
            'subscriptionWarning' => fn () => $context->subscriptionWarning($request->user()),
            'currentOutlet' => fn () => $context->currentOutlet(),
            'outlets' => fn () => $context->outlets($request->user()),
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
}
