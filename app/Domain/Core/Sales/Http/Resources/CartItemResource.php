<?php

namespace App\Domain\Core\Sales\Http\Resources;

use App\Domain\Core\Sales\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Cart */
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
            // Before promo; the payable amount is in the preview.
            'line_total' => (int) $this->price,
        ];
    }
}
