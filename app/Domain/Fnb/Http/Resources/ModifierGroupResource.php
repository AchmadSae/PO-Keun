<?php

namespace App\Domain\Fnb\Http\Resources;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A modifier group; its options and products only on its own page, counts only in the list.
 *
 * @mixin ModifierGroup
 */
class ModifierGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'min_select' => $this->min_select,
            'max_select' => $this->max_select,
            'is_required' => $this->is_required,
            'modifiers_count' => $this->whenCounted('modifiers'),
            'products_count' => $this->whenCounted('products'),
            'modifiers' => $this->whenLoaded('modifiers', fn () => $this->modifiers->map(fn (Modifier $modifier) => $modifier->only(['id', 'name', 'price_delta', 'is_active']))),
            'products' => $this->whenLoaded('products', fn () => $this->products->map(fn (Product $product) => $product->only(['id', 'title']))),
        ];
    }
}
