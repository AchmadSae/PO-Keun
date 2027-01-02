<?php

namespace App\Domain\Core\Purchasing\Models;

use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierReturn extends Model
{
    use BelongsToOutlet, HasFactory;

    protected $fillable = [
        'outlet_id',
        'supplier_id',
        'goods_receiving_id',
        'payable_id',
        'document_number',
        'status',
        'notes',
        'returned_at',
        'created_by',
    ];

    protected $casts = [
        'goods_receiving_id' => 'integer',
        'payable_id' => 'integer',
        'returned_at' => 'datetime',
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

    public function goodsReceiving()
    {
        return $this->belongsTo(GoodsReceiving::class);
    }

    public function payable()
    {
        return $this->belongsTo(Payable::class);
    }

    public function items()
    {
        return $this->hasMany(SupplierReturnItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
