<?php

namespace App\Domain\Core\Catalog\Http\Resources;

use App\Domain\Core\Catalog\Models\PricingRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PricingRule */
class PricingRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'is_active' => $this->is_active,
            // active, scheduled, expired or inactive
            'status' => $this->currentStatusLabel(),
            'priority' => $this->priority,
            'outlet_id' => $this->outlet_id !== null ? (int) $this->outlet_id : null,
            'target_type' => $this->target_type,
            'product' => $this->product?->only(['id', 'title']),
            'category' => $this->category?->only(['id', 'name']),
            'customer_scope' => $this->customer_scope,
            /** @var list<string> */
            'eligible_loyalty_tiers' => $this->eligible_loyalty_tiers ?? [],
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,
            'preview_quantity_multiplier' => $this->preview_quantity_multiplier,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'notes' => $this->notes,
            /** @var list<array{min_qty: int, discount_type: string, discount_value: float, sort_order: int}> */
            'qty_breaks' => $this->qtyBreaks->map->only(['min_qty', 'discount_type', 'discount_value', 'sort_order'])->values(),
            /** @var list<array{product_id: int, quantity: int, sort_order: int}> */
            'bundle_items' => $this->bundleItems->map->only(['product_id', 'quantity', 'sort_order'])->values(),
            /** @var list<array{product_id: int, role: string, quantity: int, sort_order: int}> */
            'buy_get_items' => $this->buyGetItems->map->only(['product_id', 'role', 'quantity', 'sort_order'])->values(),
            'created_by' => $this->creator?->only(['id', 'name']),
        ];
    }
}
