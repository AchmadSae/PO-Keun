<?php

namespace App\Domain\Platform\Capabilities;

use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\TenantProfile;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves the capabilities of the current tenant (ADR-0003, deny by default):
 *
 *   active registry capabilities enabled by default for the effective profile
 *   (the current outlet's override when set, else the tenant default; ADR-0004)
 *   ∩ capabilities of the plan of its current subscription (allowed status only)
 *
 * Anything missing or invalid (no tenant, no profile row, profile not enabled or not active,
 * no subscription, plan inactive or not supporting the profile) resolves to nothing.
 * An outlet override must be one of the tenant's enabled profiles, otherwise everything is
 * denied for that outlet. User permissions are checked separately by the `permission` middleware.
 */
class CapabilityResolver implements CapabilityChecker
{
    /**
     * Subscription statuses that still grant the plan's capabilities (P6-03): past_due and grace keep
     * full access (the dashboard shows a warning), suspended/cancelled/expired grant nothing.
     * The lifecycle that moves a subscription between them is SubscriptionLifecycle (P6-01).
     */
    public const GRANTING_STATUSES = ['trialing', 'active', 'past_due', 'grace'];

    /** @var array<string, array{profile: ?string, codes: string[]}> */
    private array $resolved = [];

    /** @var array<string, string[]> */
    private array $enabled = [];

    public function __construct(private readonly CurrentOutlet $outlet) {}

    public function allows(string $code): bool
    {
        return in_array($code, $this->resolve()['codes'], true);
    }

    public function all(): array
    {
        return $this->resolve()['codes'];
    }

    public function profile(): ?string
    {
        return $this->resolve()['profile'];
    }

    public function enabledProfiles(): array
    {
        $tenant = tenant();
        if (! $tenant || ! Schema::hasTable('tenant_profiles')) {
            return [];
        }

        return $this->enabled[$tenant->getTenantKey()] ??= array_values(TenantProfile::current()?->enabled_business_profiles ?? []);
    }

    public function config(string $key, mixed $default = null): mixed
    {
        if (! tenant() || ! Schema::hasTable('tenant_profiles')) {
            return $default;
        }

        return data_get(TenantProfile::current()?->config, $key, $default);
    }

    public function forget(): void
    {
        $this->resolved = [];
        $this->enabled = [];
    }

    /** @return array{profile: ?string, codes: string[]} */
    private function resolve(): array
    {
        $tenant = tenant();

        if (! $tenant) {
            return ['profile' => null, 'codes' => []];
        }

        $outletId = $this->outlet->id();
        $key = $tenant->getTenantKey().'|'.($outletId ?? '-');

        return $this->resolved[$key] ??= $this->compute($tenant->getTenantKey(), $outletId !== null ? $this->outlet->businessProfile() : null);
    }

    /** @return array{profile: ?string, codes: string[]} */
    private function compute(string $tenantKey, ?string $outletProfile): array
    {
        $denied = ['profile' => null, 'codes' => []];

        if (! Schema::hasTable('tenant_profiles')) {
            return $denied; // tenant DB not migrated to P3-01 yet
        }

        $assignment = TenantProfile::current();
        if (! $assignment) {
            return $denied;
        }

        $profileCode = $outletProfile ?? $assignment->default_business_profile;
        if (! in_array($profileCode, $assignment->enabled_business_profiles ?? [], true)) {
            return $denied;
        }

        $denied['profile'] = $profileCode;

        $profile = BusinessProfile::query()->where('code', $profileCode)->where('active', true)->first();
        if (! $profile) {
            return $denied;
        }

        $subscription = Subscription::query()
            ->with('plan')
            ->where('tenant_id', $tenantKey)
            ->whereIn('status', self::GRANTING_STATUSES)
            ->latest('id')
            ->first();

        $plan = $subscription?->plan;
        if (! $plan || ! $plan->active || ! in_array($profileCode, $plan->supported_verticals ?? [], true)) {
            return $denied;
        }

        $fromProfile = $profile->capabilities()
            ->where('capabilities.active', true)
            ->wherePivot('default_enabled', true)
            ->pluck('capabilities.code')
            ->all();

        $fromPlan = $plan->capabilities()
            ->where('capabilities.active', true)
            ->pluck('capabilities.code')
            ->all();

        $codes = array_values(array_intersect($fromProfile, $fromPlan));
        sort($codes);

        return ['profile' => $profileCode, 'codes' => $codes];
    }
}
