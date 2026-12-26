<?php

namespace App\Domain\Platform\Capabilities;

use App\Domain\Platform\Models\Subscription;
use App\Domain\Shared\Capabilities\PlanLimits;
use Illuminate\Validation\ValidationException;

/**
 * Plan limits of the current tenant (P6-03). Reads the plan of the same subscription the
 * CapabilityResolver grants capabilities from: the latest one in a granting status.
 * Not memoized: limits are checked when something is created, never on a hot path.
 */
class PlanLimitResolver implements PlanLimits
{
    public function limit(string $key): ?int
    {
        $tenant = tenant();

        if (! $tenant) {
            return null;
        }

        $subscription = Subscription::query()
            ->with('plan')
            ->where('tenant_id', $tenant->getTenantKey())
            ->whereIn('status', CapabilityResolver::GRANTING_STATUSES)
            ->latest('id')
            ->first();

        if (! $subscription?->plan?->active) {
            return 0;
        }

        $limit = $subscription->plan->limits[$key] ?? null;

        return is_numeric($limit) ? max(0, (int) $limit) : null;
    }

    public function ensureWithin(string $key, int $current, string $label, string $field): void
    {
        $limit = $this->limit($key);

        if ($limit === null || $current < $limit) {
            return;
        }

        throw ValidationException::withMessages([
            $field => "Batas paket tercapai: paket Anda hanya mengizinkan {$limit} {$label}. Tingkatkan paket untuk menambah.",
        ]);
    }
}
