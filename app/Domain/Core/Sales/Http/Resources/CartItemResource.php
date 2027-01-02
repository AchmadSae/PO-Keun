<?php

namespace App\Domain\Core\Sales\Http\Resources;

use App\Domain\Core\Sales\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line labelled by CartService::label().
 *
 * @mixin Cart
 */
class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => (int) $this->product_id,
            'product_variant_id' => $this->product_variant_id ? (int) $this->product_variant_id : null,
            'product_unit_id' => $this->product_unit_id ? (int) $this->product_unit_id : null,
            'title' => $this->product?->title,
            'image' => $this->product?->image,
            /** @var string|null */
            'variant_label' => $this->resource->getAttribute('variant_label'),
            /** @var string|null */
            'unit_label' => $this->resource->getAttribute('unit_label'),
            'qty' => (int) $this->qty,
            // Before promo and without modifiers; the payable amount is in the preview.
            'line_total' => (int) $this->price,
            // At the current price; `available: false` must be replaced before checkout.
            /** @var list<array{id: int, group_name: string, name: string, price_delta: int, available: bool}> */
            'modifiers' => $this->resource->extras['modifiers'],
            /** @var int */
            'modifier_total' => $this->resource->extras['modifier_total'],
            /** @var string|null */
            'note' => $this->resource->extras['note'],
        ];
    }
}
