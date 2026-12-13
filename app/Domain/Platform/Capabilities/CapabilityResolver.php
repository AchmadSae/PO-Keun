<?php

namespace App\Domain\Platform\Capabilities;

use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\TenantProfile;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves the capabilities of the current tenant (ADR-0003, deny by default):
 *
 *   active registry capabilities enabled by default for the tenant's effective profile
 *   ∩ capabilities of the plan of its current subscription (allowed status only)
 *
 * Anything missing or invalid (no tenant, no profile row, profile not enabled or not active,
 * no subscription, plan inactive or not supporting the profile) resolves to nothing.
 * The outlet override of ADR-0004 joins in P3-02. User permissions are checked separately
 * by the `permission` middleware.
 */
class CapabilityResolver implements CapabilityChecker
{
    /** Subscription statuses that still grant the plan's capabilities. Lifecycle rules come with Phase 6. */
    public const GRANTING_STATUSES = ['trialing', 'active', 'past_due', 'grace'];

    /** @var array<string, array{profile: ?string, codes: string[]}> */
    private array $resolved = [];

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

    public function forget(): void
    {
        $this->resolved = [];
    }

    /** @return array{profile: ?string, codes: string[]} */
    private function resolve(): array
    {
        $tenant = tenant();

        if (! $tenant) {
            return ['profile' => null, 'codes' => []];
        }

        return $this->resolved[$tenant->getTenantKey()] ??= $this->compute($tenant->getTenantKey());
    }

    /** @return array{profile: ?string, codes: string[]} */
    private function compute(string $tenantKey): array
    {
        $denied = ['profile' => null, 'codes' => []];

        if (! Schema::hasTable('tenant_profiles')) {
            return $denied; // tenant DB not migrated to P3-01 yet
        }

        $assignment = TenantProfile::current();
        if (! $assignment) {
            return $denied;
        }

        $profileCode = $assignment->default_business_profile;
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
