<?php

namespace App\Domain\Core\Catalog\Http\Requests;

use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\PricingRuleBuyGetItem;
use App\Domain\Core\Catalog\Services\PricingRuleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for creating, updating and previewing a pricing rule.
 *
 * The base rules run when the request is resolved; payload() then applies the
 * kind/target specific checks and normalises the data into the rule attributes
 * and its child relations.
 */
class PricingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in([
                PricingRule::KIND_STANDARD_DISCOUNT,
                PricingRule::KIND_QTY_BREAK,
                PricingRule::KIND_BUNDLE_PRICE,
                PricingRule::KIND_BUY_X_GET_Y,
            ])],
            'is_active' => ['nullable', 'boolean'],
            'priority' => ['required', 'integer', 'min:0'],
            'target_type' => ['required', Rule::in([
                PricingRule::TARGET_ALL,
                PricingRule::TARGET_PRODUCT,
                PricingRule::TARGET_CATEGORY,
            ])],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            // ADR-0004: null = every outlet.
            'outlet_id' => ['nullable', 'integer', 'exists:outlets,id'],
            'customer_scope' => ['required', Rule::in([
                PricingRule::SCOPE_ALL,
                PricingRule::SCOPE_WALK_IN,
                PricingRule::SCOPE_REGISTERED,
                PricingRule::SCOPE_MEMBER,
            ])],
            'eligible_loyalty_tiers' => ['nullable', 'array'],
            'eligible_loyalty_tiers.*' => ['string', Rule::in(app(PricingRuleService::class)->tierCodes())],
            'discount_type' => ['required', Rule::in([
                PricingRule::TYPE_PERCENTAGE,
                PricingRule::TYPE_FIXED_AMOUNT,
                PricingRule::TYPE_FIXED_PRICE,
            ])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'preview_quantity_multiplier' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'qty_breaks' => ['nullable', 'array'],
            'qty_breaks.*.min_qty' => ['required_with:qty_breaks', 'integer', 'min:1'],
            'qty_breaks.*.discount_type' => ['required_with:qty_breaks', Rule::in([
                PricingRule::TYPE_PERCENTAGE,
                PricingRule::TYPE_FIXED_AMOUNT,
                PricingRule::TYPE_FIXED_PRICE,
            ])],
            'qty_breaks.*.discount_value' => ['required_with:qty_breaks', 'numeric', 'min:0.01'],
            'qty_breaks.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'bundle_items' => ['nullable', 'array'],
            'bundle_items.*.product_id' => ['required_with:bundle_items', 'integer', 'exists:products,id'],
            'bundle_items.*.quantity' => ['required_with:bundle_items', 'integer', 'min:1'],
            'bundle_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'buy_get_items' => ['nullable', 'array'],
            'buy_get_items.*.product_id' => ['required_with:buy_get_items', 'integer', 'exists:products,id'],
            'buy_get_items.*.role' => ['required_with:buy_get_items', Rule::in([
                PricingRuleBuyGetItem::ROLE_BUY,
                PricingRuleBuyGetItem::ROLE_GET,
            ])],
            'buy_get_items.*.quantity' => ['required_with:buy_get_items', 'integer', 'min:1'],
            'buy_get_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array{rule: array<string, mixed>, relations: array{qty_breaks: array, bundle_items: array, buy_get_items: array}}
     */
    public function payload(): array
    {
        $validated = $this->validated();

        if ($validated['target_type'] === PricingRule::TARGET_PRODUCT && empty($validated['product_id'])) {
            $this->validate(['product_id' => ['required']]);
        }

        if ($validated['target_type'] === PricingRule::TARGET_CATEGORY && empty($validated['category_id'])) {
            $this->validate(['category_id' => ['required']]);
        }

        if ($validated['kind'] === PricingRule::KIND_QTY_BREAK && empty($validated['qty_breaks'])) {
            $this->validate(['qty_breaks' => ['required', 'array', 'min:1']]);
        }

        if ($validated['kind'] === PricingRule::KIND_BUNDLE_PRICE && count($validated['bundle_items'] ?? []) < 2) {
            $this->validate(['bundle_items' => ['required', 'array', 'min:2']]);
        }

        if ($validated['kind'] === PricingRule::KIND_BUY_X_GET_Y) {
            $buyCount = collect($validated['buy_get_items'] ?? [])->where('role', PricingRuleBuyGetItem::ROLE_BUY)->count();
            $getCount = collect($validated['buy_get_items'] ?? [])->where('role', PricingRuleBuyGetItem::ROLE_GET)->count();

            if ($buyCount === 0 || $getCount === 0) {
                $this->validate(['buy_get_items' => ['required', 'array', 'min:2']]);
            }
        }

        if ($validated['target_type'] !== PricingRule::TARGET_PRODUCT) {
            $validated['product_id'] = null;
        }

        if ($validated['target_type'] !== PricingRule::TARGET_CATEGORY) {
            $validated['category_id'] = null;
        }

        $validated['outlet_id'] = isset($validated['outlet_id']) ? (int) $validated['outlet_id'] : null;
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['eligible_loyalty_tiers'] = $validated['customer_scope'] === PricingRule::SCOPE_MEMBER
            ? array_values(array_unique($validated['eligible_loyalty_tiers'] ?? []))
            : null;
        $validated['preview_quantity_multiplier'] = max(1, (int) ($validated['preview_quantity_multiplier'] ?? 1));

        if ($validated['kind'] === PricingRule::KIND_QTY_BREAK) {
            $validated['qty_breaks'] = collect($validated['qty_breaks'] ?? [])
                ->map(fn (array $break, int $index) => [
                    'min_qty' => (int) $break['min_qty'],
                    'discount_type' => $break['discount_type'],
                    'discount_value' => (float) $break['discount_value'],
                    'sort_order' => (int) ($break['sort_order'] ?? $index),
                ])
                ->sortBy('min_qty')
                ->values()
                ->all();
        }

        $validated['bundle_items'] = collect($validated['bundle_items'] ?? [])
            ->map(fn (array $item, int $index) => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'sort_order' => (int) ($item['sort_order'] ?? $index),
            ])
            ->values()
            ->all();
        $validated['buy_get_items'] = collect($validated['buy_get_items'] ?? [])
            ->map(fn (array $item, int $index) => [
                'product_id' => (int) $item['product_id'],
                'role' => $item['role'],
                'quantity' => (int) $item['quantity'],
                'sort_order' => (int) ($item['sort_order'] ?? $index),
            ])
            ->values()
            ->all();

        if ($validated['kind'] === PricingRule::KIND_BUNDLE_PRICE) {
            $validated['discount_type'] = PricingRule::TYPE_FIXED_PRICE;
        }

        if ($validated['kind'] === PricingRule::KIND_BUY_X_GET_Y) {
            $validated['discount_type'] = PricingRule::TYPE_FIXED_AMOUNT;
            $validated['discount_value'] = 0;
        }

        // P3-14: a percentage discount is at most 100. Checked on the final discount type
        // (bundle and buy-x-get-y rules overwrite it above). `numeric` makes max compare
        // the value; without it Laravel measures the string length ("150" = 3).
        if ($validated['discount_type'] === PricingRule::TYPE_PERCENTAGE) {
            $this->validate(['discount_value' => ['numeric', 'max:100']]);
        }

        if ($validated['kind'] === PricingRule::KIND_QTY_BREAK) {
            // Iterate the submitted breaks (not the sorted copy) so the error key matches the form row.
            foreach ($this->validated('qty_breaks') ?? [] as $index => $break) {
                if (($break['discount_type'] ?? null) === PricingRule::TYPE_PERCENTAGE) {
                    $this->validate(["qty_breaks.{$index}.discount_value" => ['numeric', 'max:100']]);
                }
            }
        }

        return [
            'rule' => collect($validated)
                ->only([
                    'name',
                    'kind',
                    'is_active',
                    'priority',
                    'target_type',
                    'product_id',
                    'category_id',
                    'outlet_id',
                    'customer_scope',
                    'eligible_loyalty_tiers',
                    'discount_type',
                    'discount_value',
                    'preview_quantity_multiplier',
                    'starts_at',
                    'ends_at',
                    'notes',
                ])
                ->all(),
            'relations' => [
                'qty_breaks' => $validated['kind'] === PricingRule::KIND_QTY_BREAK ? ($validated['qty_breaks'] ?? []) : [],
                'bundle_items' => $validated['kind'] === PricingRule::KIND_BUNDLE_PRICE ? $validated['bundle_items'] : [],
                'buy_get_items' => $validated['kind'] === PricingRule::KIND_BUY_X_GET_Y ? $validated['buy_get_items'] : [],
            ],
        ];
    }
}
