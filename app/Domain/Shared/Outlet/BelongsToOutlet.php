<?php

namespace App\Domain\Shared\Outlet;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Outlet scoping for operational models (ADR-0004).
 *
 * - On create, outlet_id is filled from the current outlet (or the default outlet when there
 *   is no outlet context) when the caller did not set it.
 * - While a current outlet is set (dashboard requests), queries only see that outlet's rows.
 *   Without one (jobs, webhooks, console) nothing is filtered.
 * - withoutOutletScope() lifts the filter for deliberate cross-outlet reads
 *   (a user's own open shift, "Semua outlet" reports for super-admin).
 */
trait BelongsToOutlet
{
    public static function bootBelongsToOutlet(): void
    {
        static::creating(function ($model) {
            if ($model->getAttribute('outlet_id') === null) {
                $model->setAttribute('outlet_id', app(CurrentOutlet::class)->idOrDefault());
            }
        });

        static::addGlobalScope('outlet', function (Builder $builder) {
            $outletId = app(CurrentOutlet::class)->id();

            if ($outletId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('outlet_id'), $outletId);
            }
        });
    }

    /**
     * The outlet of this record. Resolved through the `outlet` morph alias so Shared does not
     * depend on the Outlet context (ADR-0001 dependency rules).
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Relation::getMorphedModel('outlet'), 'outlet_id');
    }

    public static function withoutOutletScope(): Builder
    {
        return static::query()->withoutGlobalScope('outlet');
    }
}
