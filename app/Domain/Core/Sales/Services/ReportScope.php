<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Which sales a report counts (P3-08, ADR-0004). One rule for every report and the dashboard:
 *
 * - Outlet: the current outlet (header switcher). A super-admin may ask for every outlet
 *   with `outlet=all`; anyone else always gets the current outlet.
 * - Business profile: optional `business_profile` filter on the profile recorded at checkout (P3-03).
 * - Only completed sales: `payment_status = paid`, or a pay-later sale (it has a receivable).
 *   Pending, failed and expired gateway/QR orders are not revenue.
 *
 * Raw query-builder joins do not get the Eloquent outlet scope, so they must go through
 * apply() with their transactions alias.
 */
class ReportScope
{
    public const ALL_OUTLETS = 'all';

    public function __construct(
        private readonly CurrentOutlet $currentOutlet,
        private readonly CapabilityChecker $capabilities
    ) {}

    /** What the report filter UI may offer the user (ReportScopeFilter.jsx). */
    public function options(Request $request): array
    {
        return [
            'can_see_all_outlets' => (bool) $request->user()?->isSuperAdmin(),
            'profiles' => $this->capabilities->enabledProfiles(),
        ];
    }

    /** @return array{outlet: ?string, business_profile: ?string} */
    public function filters(Request $request): array
    {
        $everyOutlet = $request->input('outlet') === self::ALL_OUTLETS && (bool) $request->user()?->isSuperAdmin();

        return [
            'outlet' => $everyOutlet ? self::ALL_OUTLETS : null,
            'business_profile' => $request->filled('business_profile') ? (string) $request->input('business_profile') : null,
        ];
    }

    /** Outlet the report covers; null means every outlet. */
    public function outletId(array $filters): ?int
    {
        return ($filters['outlet'] ?? null) === self::ALL_OUTLETS ? null : $this->currentOutlet->id();
    }

    /** Eloquent transactions query limited to the counted sales. */
    public function transactions(EloquentBuilder $query, array $filters): EloquentBuilder
    {
        $query->withoutGlobalScope('outlet');
        $this->apply($query, $filters, $query->getModel()->getTable());

        return $query;
    }

    /**
     * Adds the rule to any query that has the transactions table under $alias.
     *
     * @template T of EloquentBuilder|QueryBuilder
     *
     * @param  T  $query
     * @return T
     */
    public function apply(EloquentBuilder|QueryBuilder $query, array $filters, string $alias = 'transactions'): EloquentBuilder|QueryBuilder
    {
        $outletId = $this->outletId($filters);

        return $query
            ->when($outletId !== null, fn ($q) => $q->where("{$alias}.outlet_id", $outletId))
            ->when($filters['business_profile'] ?? null, fn ($q, string $profile) => $q->where("{$alias}.business_profile", $profile))
            ->where(fn ($q) => $q
                ->where("{$alias}.payment_status", 'paid')
                ->orWhereExists(fn ($receivable) => $receivable->selectRaw('1')
                    ->from('receivables')
                    ->whereColumn('receivables.transaction_id', "{$alias}.id")));
    }
}
