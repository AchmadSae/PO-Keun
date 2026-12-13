<?php

namespace App\Domain\Platform\Capabilities;

use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\TenantProfile;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use InvalidArgumentException;

/**
 * Writes a tenant's business profile assignment (tenant DB, authoritative) and its central
 * copy on tenants.business_profile, and makes sure the tenant has a subscription.
 * Idempotent: safe for provisioning resumes and the backfill command.
 */
class TenantProfileAssigner
{
    public const DEFAULT_PLAN = 'starter';

    public function __construct(private readonly CapabilityChecker $capabilities) {}

    /** @param  string[]|null  $enabled  profiles outlets may override to; defaults to [$profile] */
    public function assign(Tenant $tenant, string $profile, ?array $enabled = null): void
    {
        $registered = BusinessProfile::query()->where('code', $profile)->where('active', true)->first();

        if (! $registered) {
            throw new InvalidArgumentException("Business profile '{$profile}' is not an active profile in the registry.");
        }

        $enabled = array_values(array_unique([$profile, ...($enabled ?? [])]));

        $tenant->run(function () use ($profile, $enabled, $registered) {
            $row = TenantProfile::current() ?? new TenantProfile;
            $row->fill([
                'default_business_profile' => $profile,
                'enabled_business_profiles' => $enabled,
                'profile_version' => (string) $registered->version,
            ])->save();
        });

        if ($tenant->business_profile !== $profile) {
            $tenant->update(['business_profile' => $profile]);
        }

        $this->capabilities->forget();
    }

    /** Give the tenant a trialing subscription on $planCode unless it already has one. */
    public function ensureSubscription(Tenant $tenant, ?string $planCode = null): Subscription
    {
        $existing = Subscription::query()->where('tenant_id', $tenant->getTenantKey())->latest('id')->first();

        if ($existing) {
            return $existing;
        }

        $plan = Plan::query()->where('code', $planCode ?? self::DEFAULT_PLAN)->firstOrFail();

        $subscription = Subscription::create([
            'tenant_id' => $tenant->getTenantKey(),
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'trial_ends_at' => now()->addDays((int) config('tenancy.trial_days', 14)),
        ]);

        $this->capabilities->forget();

        return $subscription;
    }
}
