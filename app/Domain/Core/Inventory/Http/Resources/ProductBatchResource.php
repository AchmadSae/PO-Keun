<?php

namespace App\Domain\Core\Inventory\Http\Resources;

use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A received batch of the current outlet.
 *
 * @mixin GoodsReceivingItem
 */
class ProductBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->product?->only(['id', 'title', 'sku', 'barcode']),
            'batch_number' => $this->batch_number,
            'expiry_date' => $this->expiry_date?->toDateString(),
            'qty_received' => $this->qty_received,
            'goods_receiving' => $this->goodsReceiving?->only(['id', 'document_number']),
            'received_at' => $this->goodsReceiving?->received_at,
        ];
    }
}
