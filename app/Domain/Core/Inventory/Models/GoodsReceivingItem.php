<?php

namespace App\Domain\Core\Inventory\Models;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Purchasing\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoodsReceivingItem extends Model
{
    use HasFactory;

    public const NEAR_EXPIRY_DAYS = 30;

    protected $fillable = [
        'goods_receiving_id',
        'purchase_order_item_id',
        'product_id',
        'qty_received',
        'notes',
        'batch_number',
        'expiry_date',
    ];

    protected $casts = [
        'qty_received' => 'integer',
        'expiry_date' => 'date',
    ];

    /**
     * Received batches of the current outlet, first to expire first.
     *
     * @param  'expired'|'expiring_soon'|null  $status
     */
    public function scopeBatches(Builder $query, ?int $productId, ?string $status): Builder
    {
        $today = now()->toDateString();

        return $query
            ->whereNotNull('batch_number')
            ->whereHas('goodsReceiving')
            ->with([
                'product:id,title,barcode,sku',
                'goodsReceiving:id,document_number,outlet_id,received_at',
                'goodsReceiving.outlet:id,name',
            ])
            ->when($productId, fn ($q, $id) => $q->where('product_id', $id))
            ->when($status === 'expired', fn ($q) => $q->whereDate('expiry_date', '<', $today))
            ->when($status === 'expiring_soon', fn ($q) => $q->whereDate('expiry_date', '>=', $today)->whereDate('expiry_date', '<=', now()->addDays(self::NEAR_EXPIRY_DAYS)->toDateString()))
            ->orderByRaw('expiry_date is null')
            ->orderBy('expiry_date')
            ->orderBy('id');
    }

    public function goodsReceiving()
    {
        return $this->belongsTo(GoodsReceiving::class);
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
