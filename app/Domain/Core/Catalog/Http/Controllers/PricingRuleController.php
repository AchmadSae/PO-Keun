<?php

namespace App\Domain\Core\Catalog\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Http\Requests\PricingRuleRequest;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\PricingRuleBundleItem;
use App\Domain\Core\Catalog\Models\PricingRuleBuyGetItem;
use App\Domain\Core\Catalog\Models\PricingRuleQtyBreak;
use App\Domain\Core\Catalog\Services\PricingRuleService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PricingRuleController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly PricingRuleService $pricingRuleService
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'status' => $request->input('status'),
            'target_type' => $request->input('target_type'),
            'kind' => $request->input('kind'),
        ];

        $rules = PricingRule::query()
            ->with(['product:id,title', 'category:id,name', 'creator:id,name', 'qtyBreaks', 'bundleItems', 'buyGetItems'])
            ->when($filters['search'], function ($query, $search) {
                $query->whereLike('name', '%'.$search.'%');
            })
            ->when($filters['status'] !== null && $filters['status'] !== '', function ($query) use ($filters) {
                match ($filters['status']) {
                    'active' => $query->where('is_active', true)
                        ->where(function ($builder) {
                            $builder->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                        })
                        ->where(function ($builder) {
                            $builder->whereNull('ends_at')->orWhere('ends_at', '>=', now());
                        }),
                    'scheduled' => $query->where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', now()),
                    'expired' => $query->whereNotNull('ends_at')->where('ends_at', '<', now()),
                    'inactive' => $query->where('is_active', false),
                    default => null,
                };
            })
            ->when($filters['target_type'], function ($query, $targetType) {
                $query->where('target_type', $targetType);
            })
            ->when($filters['kind'], function ($query, $kind) {
                $query->where('kind', $kind);
            })
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (PricingRule $rule) => [
                'id' => $rule->id,
                'name' => $rule->name,
                'kind' => $rule->kind,
                'is_active' => (bool) $rule->is_active,
                'priority' => (int) $rule->priority,
                'target_type' => $rule->target_type,
                'customer_scope' => $rule->customer_scope,
                'product' => $rule->product,
                'category' => $rule->category,
                'discount_type' => $rule->discount_type,
                'discount_value' => (float) $rule->discount_value,
                'starts_at' => optional($rule->starts_at)?->toIso8601String(),
                'ends_at' => optional($rule->ends_at)?->toIso8601String(),
                'status_label' => $rule->currentStatusLabel(),
                'qty_breaks_count' => $rule->qtyBreaks->count(),
                'bundle_items_count' => $rule->bundleItems->count(),
                'buy_get_items_count' => $rule->buyGetItems->count(),
            ]);

        $summaryBase = PricingRule::query()->get();

        return Inertia::render('Dashboard/PricingRules/Index', [
            'rules' => $rules,
            'filters' => $filters,
            'summary' => [
                'active' => $summaryBase->filter(fn (PricingRule $rule) => $rule->currentStatusLabel() === 'active')->count(),
                'scheduled' => $summaryBase->filter(fn (PricingRule $rule) => $rule->currentStatusLabel() === 'scheduled')->count(),
                'expired' => $summaryBase->filter(fn (PricingRule $rule) => $rule->currentStatusLabel() === 'expired')->count(),
                'inactive' => $summaryBase->filter(fn (PricingRule $rule) => $rule->currentStatusLabel() === 'inactive')->count(),
            ],
            'recentAudits' => $this->pricingRuleService->recentAudits(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/PricingRules/Create', $this->pricingRuleService->formPayload());
    }

    public function store(PricingRuleRequest $request)
    {
        $rule = $this->pricingRuleService->create($request->payload(), $request->user()?->id);

        $this->auditLogService->log(
            event: 'pricing_rule.created',
            module: 'pricing_rules',
            auditable: $rule,
            description: 'Rule promo/harga dibuat.',
            after: $this->pricingRuleService->auditPayload($rule->fresh(['qtyBreaks', 'bundleItems', 'buyGetItems']))
        );

        return redirect()
            ->route('pricing-rules.index')
            ->with('success', 'Rule promo berhasil dibuat.');
    }

    public function edit(PricingRule $pricingRule)
    {
        $pricingRule->load(['qtyBreaks', 'bundleItems', 'buyGetItems']);

        return Inertia::render('Dashboard/PricingRules/Edit', [
            ...$this->pricingRuleService->formPayload(),
            'rule' => [
                ...$pricingRule->toArray(),
                'qty_breaks' => $pricingRule->qtyBreaks->map(fn (PricingRuleQtyBreak $break) => [
                    'id' => $break->id,
                    'min_qty' => (int) $break->min_qty,
                    'discount_type' => $break->discount_type,
                    'discount_value' => (float) $break->discount_value,
                    'sort_order' => (int) $break->sort_order,
                ])->values()->all(),
                'bundle_items' => $pricingRule->bundleItems->map(fn (PricingRuleBundleItem $item) => [
                    'id' => $item->id,
                    'product_id' => (int) $item->product_id,
                    'quantity' => (int) $item->quantity,
                    'sort_order' => (int) $item->sort_order,
                ])->values()->all(),
                'buy_get_items' => $pricingRule->buyGetItems->map(fn (PricingRuleBuyGetItem $item) => [
                    'id' => $item->id,
                    'product_id' => (int) $item->product_id,
                    'role' => $item->role,
                    'quantity' => (int) $item->quantity,
                    'sort_order' => (int) $item->sort_order,
                ])->values()->all(),
            ],
        ]);
    }

    public function update(PricingRuleRequest $request, PricingRule $pricingRule)
    {
        $before = $this->pricingRuleService->auditPayload($pricingRule->load(['qtyBreaks', 'bundleItems', 'buyGetItems']));

        $this->pricingRuleService->update($pricingRule, $request->payload());

        $this->auditLogService->log(
            event: 'pricing_rule.updated',
            module: 'pricing_rules',
            auditable: $pricingRule,
            description: 'Rule promo/harga diperbarui.',
            before: $before,
            after: $this->pricingRuleService->auditPayload($pricingRule->fresh(['qtyBreaks', 'bundleItems', 'buyGetItems']))
        );

        return redirect()
            ->route('pricing-rules.index')
            ->with('success', 'Rule promo berhasil diperbarui.');
    }

    public function destroy(PricingRule $pricingRule)
    {
        $before = $this->pricingRuleService->auditPayload($pricingRule->load(['qtyBreaks', 'bundleItems', 'buyGetItems']));
        $pricingRule->delete();

        $this->auditLogService->log(
            event: 'pricing_rule.deleted',
            module: 'pricing_rules',
            auditable: $pricingRule,
            description: 'Rule promo/harga dihapus.',
            before: $before
        );

        return back()->with('success', 'Rule promo berhasil dihapus.');
    }

    public function preview(PricingRuleRequest $request)
    {
        $customerId = $request->filled('preview_customer_id')
            ? $request->integer('preview_customer_id')
            : null;

        return response()->json([
            'success' => true,
            'data' => $this->pricingRuleService->preview($request->payload(), $customerId),
        ]);
    }
}
