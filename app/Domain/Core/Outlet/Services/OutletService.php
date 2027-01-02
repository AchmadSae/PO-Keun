<?php

namespace App\Domain\Core\Outlet\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Capabilities\PlanLimits;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Outlet access and lifecycle (ADR-0004).
 *
 * Access: super-admin may use every active outlet; other users the active outlets
 * assigned to them in outlet_user. A user without any assignment may use the default
 * outlet only, so single-outlet tenants need no setup.
 */
class OutletService
{
    public function __construct(
        private readonly CashierShiftService $cashierShiftService,
        private readonly CapabilityChecker $capabilities,
        private readonly PlanLimits $planLimits,
        private readonly AuditLogService $auditLogService
    ) {}

    public function accessibleQuery(User $user): Builder
    {
        $query = Outlet::query()->active()->orderByDesc('is_default')->orderBy('name');

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $assigned = DB::table('outlet_user')->where('user_id', $user->id);

        return $assigned->exists()
            ? $query->whereIn('id', $assigned->select('outlet_id'))
            : $query->where('is_default', true);
    }

    public function active(): Builder
    {
        return Outlet::query()->active()->orderBy('name');
    }

    /** @return Collection<int, Outlet> */
    public function accessibleFor(User $user): Collection
    {
        return $this->accessibleQuery($user)->get();
    }

    public function canAccess(User $user, int $outletId): bool
    {
        return $this->accessibleQuery($user)->whereKey($outletId)->exists();
    }

    /**
     * The outlet a request works in: the outlet of the user's open shift (a cashier cannot
     * sell elsewhere while it is open), else the outlet chosen in the session when still
     * accessible, else the default outlet, else the first accessible one.
     */
    public function resolveFor(User $user, ?int $chosenOutletId): ?Outlet
    {
        $shiftOutletId = $this->cashierShiftService->getActiveShiftForUser($user->id)?->outlet_id;
        if ($shiftOutletId !== null) {
            return Outlet::query()->find($shiftOutletId);
        }

        $accessible = $this->accessibleFor($user);

        return ($chosenOutletId !== null ? $accessible->firstWhere('id', $chosenOutletId) : null)
            ?? $accessible->firstWhere('is_default', true)
            ?? $accessible->first();
    }

    public function assertCanSwitch(User $user, int $outletId): Outlet
    {
        if ($this->cashierShiftService->getActiveShiftForUser($user->id)) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Tutup shift kasir dulu sebelum pindah outlet.',
            ]);
        }

        $outlet = $this->accessibleQuery($user)->whereKey($outletId)->first();
        if (! $outlet) {
            abort(403, 'Anda tidak punya akses ke outlet ini.');
        }

        return $outlet;
    }

    /** Profiles an outlet may override to: the tenant's enabled business profiles. */
    public function enabledProfiles(): array
    {
        return $this->capabilities->enabledProfiles();
    }

    /** The plan caps active outlets (`limits.outlets`); inactive ones do not count. */
    private function ensureOutletAllowed(): void
    {
        $this->planLimits->ensureWithin('outlets', Outlet::query()->active()->count(), 'outlet', 'name');
    }

    public function create(array $attributes, array $userIds, User $actor): Outlet
    {
        if ($attributes['active'] ?? true) {
            $this->ensureOutletAllowed();
        }

        $outlet = DB::transaction(function () use ($attributes, $userIds, $actor) {
            $outlet = Outlet::create([...$attributes, 'is_default' => false]);
            $outlet->users()->sync($userIds);

            if ($outlet->business_profile !== null) {
                $this->recordProfileChange($outlet, null, $outlet->business_profile, $actor);
            }

            return $outlet;
        });

        $this->record('outlet.created', $outlet, 'Outlet dibuat.', null, $this->auditPayload($outlet));

        return $outlet;
    }

    /** @param int[]|null $userIds null keeps the users of the outlet */
    public function update(Outlet $outlet, array $attributes, ?array $userIds, User $actor): Outlet
    {
        $beforeUpdate = $this->auditPayload($outlet);

        if ($outlet->is_default && array_key_exists('active', $attributes) && ! $attributes['active']) {
            throw ValidationException::withMessages([
                'active' => 'Outlet default tidak bisa dinonaktifkan.',
            ]);
        }

        // Switching an inactive outlet back on adds an active outlet like creating one does (plan limit, P6-03).
        if (! $outlet->active && ($attributes['active'] ?? false)) {
            $this->ensureOutletAllowed();
        }

        DB::transaction(function () use ($outlet, $attributes, $userIds, $actor) {
            $before = $outlet->business_profile;

            $outlet->update($attributes);
            if ($userIds !== null) {
                $outlet->users()->sync($userIds);
            }

            if ($before !== $outlet->business_profile) {
                $this->recordProfileChange($outlet, $before, $outlet->business_profile, $actor);
            }

            $this->capabilities->forget();
        });

        $this->record('outlet.updated', $outlet, 'Outlet diperbarui.', $beforeUpdate, $this->auditPayload($outlet));

        return $outlet;
    }

    public function delete(Outlet $outlet): void
    {
        if ($outlet->is_default) {
            throw ValidationException::withMessages([
                'outlet' => 'Outlet default tidak bisa dihapus.',
            ]);
        }

        if (DB::table('cashier_shifts')->where('outlet_id', $outlet->id)->exists()) {
            throw ValidationException::withMessages([
                'outlet' => 'Outlet yang sudah punya shift tidak bisa dihapus; nonaktifkan saja.',
            ]);
        }

        $before = $this->auditPayload($outlet);
        $outlet->delete();
        $this->record('outlet.deleted', $outlet, 'Outlet dihapus.', $before, null);
    }

    private function record(string $event, Outlet $outlet, string $description, ?array $before, ?array $after): void
    {
        $this->auditLogService->log(event: $event, module: 'outlets', auditable: $outlet, description: $description, before: $before, after: $after);
    }

    private function auditPayload(Outlet $outlet): array
    {
        return [
            ...$outlet->only(['code', 'name', 'address', 'phone', 'business_profile', 'is_default', 'active']),
            'user_ids' => $outlet->users()->pluck('users.id')->sort()->values()->all(),
        ];
    }

    private function recordProfileChange(Outlet $outlet, ?string $from, ?string $to, User $actor): void
    {
        $outlet->profileHistories()->create([
            'from_profile' => $from,
            'to_profile' => $to,
            'changed_by' => $actor->id,
            'changed_at' => now(),
        ]);
    }
}
