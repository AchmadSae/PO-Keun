<?php

namespace App\Domain\Core\Inventory\Http\Resources;

use App\Domain\Core\Inventory\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Stock moving between two outlets; `items` only on its own page.
 *
 * @mixin StockTransfer
 */
class StockTransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status,
            'from_outlet' => $this->fromOutlet?->only(['id', 'name']),
            'to_outlet' => $this->toOutlet?->only(['id', 'name']),
            'notes' => $this->notes,
            'items_count' => $this->whenCounted('items'),
            'created_at' => $this->created_at,
            'sent_at' => $this->sent_at,
            'received_at' => $this->received_at,
            'cancelled_at' => $this->cancelled_at,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->only(['id', 'name'])),
            'sent_by' => $this->whenLoaded('sender', fn () => $this->sender?->only(['id', 'name'])),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->only(['id', 'name'])),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $this->canceller?->only(['id', 'name'])),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product' => $item->product?->only(['id', 'title', 'sku', 'barcode']),
                'qty' => $item->qty,
            ])),
        ];
    }
}
