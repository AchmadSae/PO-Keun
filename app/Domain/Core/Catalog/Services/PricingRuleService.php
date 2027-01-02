<?php

namespace App\Domain\Core\Catalog\Services;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\PricingRuleBundleItem;
use App\Domain\Core\Catalog\Models\PricingRuleBuyGetItem;
use App\Domain\Core\Catalog\Models\PricingRuleQtyBreak;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Domain\Core\Sales\Models\Cart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pricing rule persistence, form data and previews, moved out of
 * PricingRuleController without changing behaviour (P3-09).
 */
class PricingRuleService
{
    private const RELATIONS = ['qtyBreaks', 'bundleItems', 'buyGetItems'];

    public function __construct(
        private readonly LoyaltyService $loyaltyService,
        private readonly PricingService $pricingService,
        private readonly AuditLogService $auditLogService
    ) {}

    /** @return array<int, string> */
    public function tierCodes(): array
    {
        return array_keys($this->loyaltyService->tiers());
    }

    public function formPayload(): array
    {
        return [
            'products' => Product::orderBy('title')->get(['id', 'title', 'sell_price', 'category_id']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'tierOptions' => $this->tierOptions(),
            'kindOptions' => $this->kindOptions(),
        ];
    }

    public function tierOptions(): array
    {
        return $this->loyaltyService->tierOptions();
    }

    /**
     * @scramble-return list<array{value: string, label: string}>
     */
    public function kindOptions(): array
    {
        return [
            ['value' => PricingRule::KIND_STANDARD_DISCOUNT, 'label' => 'Diskon Standar'],
            ['value' => PricingRule::KIND_QTY_BREAK, 'label' => 'Harga Grosir / Qty Break'],
            ['value' => PricingRule::KIND_BUNDLE_PRICE, 'label' => 'Bundle Price'],
            ['value' => PricingRule::KIND_BUY_X_GET_Y, 'label' => 'Buy X Get Y'],
        ];
    }

    /** @param array{search?: ?string, status?: ?string, target_type?: ?string, kind?: ?string} $filters */
    public function filtered(Builder $rules, array $filters): Builder
    {
        return $rules
            ->with(['product:id,title', 'category:id,name', 'creator:id,name', ...self::RELATIONS])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('name', '%'.$search.'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => match ($status) {
                'active' => $query->where('is_active', true)
                    ->where(fn ($builder) => $builder->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($builder) => $builder->whereNull('ends_at')->orWhere('ends_at', '>=', now())),
                'scheduled' => $query->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', now()),
                'expired' => $query->whereNotNull('ends_at')->where('ends_at', '<', now()),
                'inactive' => $query->where('is_active', false),
                default => $query,
            })
            ->when($filters['target_type'] ?? null, fn ($query, $targetType) => $query->where('target_type', $targetType))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderBy('name')
            ->orderBy('id');
    }

    public function recentAudits(): Collection
    {
        return AuditLog::query()
            ->where('module', 'pricing_rules')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'event', 'description', 'created_at']);
    }

    public function create(array $validated, ?int $userId): PricingRule
    {
        return DB::transaction(function () use ($validated, $userId) {
            $rule = PricingRule::create([
                ...$validated['rule'],
                'created_by' => $userId,
            ]);

            $this->syncRelations($rule, $validated['relations']);

            $this->auditLogService->log(
                event: 'pricing_rule.created',
                module: 'pricing_rules',
                auditable: $rule,
                description: 'Rule promo/harga dibuat.',
                after: $this->auditPayload($rule->fresh(self::RELATIONS))
            );

            return $rule;
        });
    }

    public function update(PricingRule $rule, array $validated): void
    {
        DB::transaction(function () use ($rule, $validated) {
            $before = $this->auditPayload($rule->load(self::RELATIONS));

            $rule->update($validated['rule']);
            $this->syncRelations($rule, $validated['relations']);

            $this->auditLogService->log(
                event: 'pricing_rule.updated',
                module: 'pricing_rules',
                auditable: $rule,
                description: 'Rule promo/harga diperbarui.',
                before: $before,
                after: $this->auditPayload($rule->fresh(self::RELATIONS))
            );
        });
    }

    public function delete(PricingRule $rule): void
    {
        $before = $this->auditPayload($rule->load(self::RELATIONS));
        $rule->delete();

        $this->auditLogService->log(
            event: 'pricing_rule.deleted',
            module: 'pricing_rules',
            auditable: $rule,
            description: 'Rule promo/harga dihapus.',
            before: $before
        );
    }

    /**
     * @scramble-return array{
     *     items: list<array{
     *         cart_id: int, product_id: int, product_title: string, qty: int, base_unit_price: int, effective_unit_price: int,
     *         line_base_total: int, line_total: int, line_discount_total: int,
     *         pricing_rule: array{id: int|null, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}|null,
     *         pricing_group_key: string|null, pricing_group_label: string|null,
     *         applied_rules: list<array{id: int|null, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}>,
     *     }>,
     *     applied_groups: list<array{
     *         key: string, label: string, rule: array{id: int|null, name: string, kind: string, label: string, priority: int, target_type: string, customer_scope: string, eligible_loyalty_tiers: list<string>|null, price_context: bool}, discount_total: int,
     *         participants: list<array{cart_id: int, product_id: int, product_title: string, quantity: int, base_total: int, discount_total: int}>,
     *     }>,
     *     consumed_quantities: array<string, int>,
     *     unmatched_items: array<string, int>,
     *     summary: array{base_subtotal: int, promo_discount_total: int, subtotal_after_promo: int},
     * }
     */
    public function preview(array $validated, ?int $customerId): array
    {
        $rule = new PricingRule($validated['rule']);
        $rule->setRelation('qtyBreaks', collect($validated['relations']['qty_breaks'])->map(fn (array $break) => new PricingRuleQtyBreak($break)));
        $rule->setRelation('bundleItems', collect($validated['relations']['bundle_items'])->map(fn (array $item) => new PricingRuleBundleItem($item)));
        $rule->setRelation('buyGetItems', collect($validated['relations']['buy_get_items'])->map(fn (array $item) => new PricingRuleBuyGetItem($item)));

        $sampleCarts = $this->buildPreviewCarts($rule);
        $customer = $customerId !== null ? Customer::find($customerId) : null;

        return $this->pricingService->previewCartWithRules($sampleCarts, $customer, collect([$rule]));
    }

    public function auditPayload(PricingRule $rule): array
    {
        return [
            'name' => $rule->name,
            'kind' => $rule->kind,
            'is_active' => (bool) $rule->is_active,
            'priority' => (int) $rule->priority,
            'target_type' => $rule->target_type,
            'product_id' => $rule->product_id,
            'category_id' => $rule->category_id,
            'outlet_id' => $rule->outlet_id,
            'customer_scope' => $rule->customer_scope,
            'eligible_loyalty_tiers' => $rule->eligible_loyalty_tiers,
            'discount_type' => $rule->discount_type,
            'discount_value' => (float) $rule->discount_value,
            'preview_quantity_multiplier' => (int) $rule->preview_quantity_multiplier,
            'starts_at' => optional($rule->starts_at)?->toIso8601String(),
            'ends_at' => optional($rule->ends_at)?->toIso8601String(),
            'notes' => $rule->notes,
            'qty_breaks' => $rule->qtyBreaks->map->only(['min_qty', 'discount_type', 'discount_value', 'sort_order'])->values()->all(),
            'bundle_items' => $rule->bundleItems->map->only(['product_id', 'quantity', 'sort_order'])->values()->all(),
            'buy_get_items' => $rule->buyGetItems->map->only(['product_id', 'role', 'quantity', 'sort_order'])->values()->all(),
        ];
    }

    private function syncRelations(PricingRule $rule, array $relations): void
    {
        $rule->qtyBreaks()->delete();
        foreach ($relations['qty_breaks'] as $payload) {
            $rule->qtyBreaks()->create($payload);
        }

        $rule->bundleItems()->delete();
        foreach ($relations['bundle_items'] as $payload) {
            $rule->bundleItems()->create($payload);
        }

        $rule->buyGetItems()->delete();
        foreach ($relations['buy_get_items'] as $payload) {
            $rule->buyGetItems()->create($payload);
        }
    }

    /**
     * Sample carts for the rule preview (P3-13). Bundle and buy-x-get-y rules use
     * their own items; every other kind uses the rule's target: the chosen product,
     * up to three products of the chosen category, or the first three products.
     */
    private function buildPreviewCarts(PricingRule $rule): Collection
    {
        $products = match ($rule->kind) {
            PricingRule::KIND_BUNDLE_PRICE => Product::query()
                ->whereIn('id', $rule->bundleItems->pluck('product_id'))
                ->get(),
            PricingRule::KIND_BUY_X_GET_Y => Product::query()
                ->whereIn('id', $rule->buyGetItems->pluck('product_id'))
                ->get(),
            default => $this->previewProductsForTarget($rule),
        };

        return $products
            ->values()
            ->map(function (Product $product, int $index) use ($rule) {
                $qty = $this->previewQuantityForRule($rule, $product);
                $cart = new Cart([
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'price' => (int) $product->sell_price * $qty,
                ]);
                // Cart::id is not mass assignable; set it directly so each sample line
                // keeps its own (negative, never persisted) id instead of collapsing.
                $cart->id = -($index + 1);
                $cart->setRelation('product', $product);

                return $cart;
            });
    }

    private function previewProductsForTarget(PricingRule $rule): Collection
    {
        return match ($rule->target_type) {
            PricingRule::TARGET_PRODUCT => Product::query()
                ->whereKey($rule->product_id)
                ->get(),
            PricingRule::TARGET_CATEGORY => Product::query()
                ->where('category_id', $rule->category_id)
                ->orderBy('title')
                ->limit(3)
                ->get(),
            default => Product::query()->orderBy('title')->limit(3)->get(),
        };
    }

    private function previewQuantityForRule(PricingRule $rule, Product $product): int
    {
        if ($rule->kind === PricingRule::KIND_QTY_BREAK) {
            return max(1, (int) ($rule->preview_quantity_multiplier ?: $rule->qtyBreaks->max('min_qty') ?: 1));
        }

        if ($rule->kind === PricingRule::KIND_BUNDLE_PRICE) {
            return (int) ($rule->bundleItems->firstWhere('product_id', $product->id)?->quantity ?? 1);
        }

        if ($rule->kind === PricingRule::KIND_BUY_X_GET_Y) {
            return (int) ($rule->buyGetItems->where('product_id', $product->id)->sum('quantity') ?: 1);
        }

        return max(1, (int) ($rule->preview_quantity_multiplier ?: 1));
    }
}
