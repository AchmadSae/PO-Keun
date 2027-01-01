<?php

namespace App\Domain\Core\Inventory\Models;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock moving between two outlets (ADR-0004, P5-03). Not outlet-scoped like a single-outlet
 * document: it is visible from either outlet's side, so no BelongsToOutlet here.
 */
class StockTransfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'from_outlet_id',
        'to_outlet_id',
        'status',
        'notes',
        'created_by',
        'sent_by',
        'sent_at',
        'received_by',
        'received_at',
        'cancelled_by',
        'cancelled_at',
    ];

    protected $casts = [
        'from_outlet_id' => 'integer',
        'to_outlet_id' => 'integer',
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** Transfers that leave or reach $outletId. */
    public function scopeInvolving(Builder $query, ?int $outletId): Builder
    {
        return $query->where(fn (Builder $either) => $either->where('from_outlet_id', $outletId)->orWhere('to_outlet_id', $outletId));
    }

    /** List filters of the dashboard and /api/v1; empty ones are ignored. */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, fn ($q, $value) => $q->where('code', 'ilike', "%{$value}%"))
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->where('status', $value));
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function fromOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'from_outlet_id');
    }

    public function toOutlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'to_outlet_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isInTransit(): bool
    {
        return $this->status === 'in_transit';
    }
}
