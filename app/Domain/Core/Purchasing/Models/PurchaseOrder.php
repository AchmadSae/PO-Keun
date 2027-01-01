<?php

namespace App\Domain\Core\Purchasing\Models;

use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use HasFactory;

    /** Statuses in which goods can still arrive. */
    public const RECEIVABLE = ['ordered', 'partial_received'];

    protected $fillable = [
        'supplier_id',
        'document_number',
        'status',
        'notes',
        'created_by',
        'ordered_at',
        'completed_at',
    ];

    protected $casts = [
        'ordered_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /** List filters of the dashboard and /api/v1; empty ones are ignored. */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->where('status', $value))
            ->when($filters['supplier'] ?? null, fn ($q, $value) => $q->where('supplier_id', $value))
            ->when($filters['search'] ?? null, fn ($q, $value) => $q->where('document_number', 'ilike', "%{$value}%"));
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function goodsReceivings()
    {
        return $this->hasMany(GoodsReceiving::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payable()
    {
        return $this->hasOne(Payable::class);
    }
}
