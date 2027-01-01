<?php

namespace App\Domain\Core\Catalog\Services;

use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The outlets whose prices and rules a user may see and change in /api/v1 (ADR-0004). */
class CatalogOutlets
{
    public function __construct(private readonly OutletService $outlets) {}

    /** Every active outlet, for the dashboard price list. */
    public function active(): Collection
    {
        return $this->outlets->active()->get(['id', 'name']);
    }

    /** @return array<int, int> */
    public function idsFor(User $user): array
    {
        return $this->outlets->accessibleFor($user)->pluck('id')->all();
    }

    public function assertAccess(User $user, int $outletId): void
    {
        if (! $this->outlets->canAccess($user, $outletId)) {
            throw ValidationException::withMessages(['outlet_id' => 'Anda tidak punya akses ke outlet ini.']);
        }
    }

    /** Rules for every outlet, and those of the outlets $user can access; a super-admin also sees closed outlets. */
    public function visibleRules(User $user): Builder
    {
        return PricingRule::query()->unless($user->isSuperAdmin(), fn (Builder $query) => $query->where(
            fn (Builder $rule) => $rule->whereNull('outlet_id')->orWhereIn('outlet_id', $this->idsFor($user))
        ));
    }
}
