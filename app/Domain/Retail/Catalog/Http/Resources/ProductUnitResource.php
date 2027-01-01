<?php

namespace App\Domain\Retail\Catalog\Http\Resources;

use App\Domain\Retail\Catalog\Models\ProductUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductUnit */
class ProductUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'product_id', 'name', 'conversion_factor', 'sell_price', 'barcode']);
    }
}
