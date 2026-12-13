<?php

namespace App\Domain\Core\Inventory\Models;

use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Shared\Outlet\BelongsToOutlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoodsReceiving extends Model
{
    use BelongsToOutlet, HasFactory;

    protected $fillable = [
        'outlet_id',
        'purchase_order_id',
        'supplier_id',
        'document_number',
        'notes',
        'received_by',
        'received_at',
    ];

    protected $casts = [
        'received_at' => 'datetime',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(GoodsReceivingItem::class);
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
