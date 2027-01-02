<?php

namespace App\Domain\Retail\Catalog\Http\Resources;

use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Models\ProductVariantValue;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductVariant */
class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $here = $this->outletSettings->firstWhere('outlet_id', app(CurrentOutlet::class)->idOrDefault());

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'label' => $this->label(),
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'buy_price' => $this->buy_price,
            'sell_price' => $this->sell_price,
            'outlet_sell_price' => (int) ($here?->sell_price ?? $this->sell_price),
            // At the current outlet, which is also the stock an update sets; total_stock counts every outlet.
            'stock' => (int) ($here?->stock ?? 0),
            'total_stock' => $this->stock,
            'is_active' => $this->is_active,
            /** @var list<array{product_attribute_id: int, name: string|null, value: string}> */
            'attributes' => $this->values->map(fn (ProductVariantValue $value) => [
                'product_attribute_id' => (int) $value->product_attribute_id,
                'name' => $value->attribute?->name,
                'value' => $value->value,
            ])->values(),
        ];
    }
}
