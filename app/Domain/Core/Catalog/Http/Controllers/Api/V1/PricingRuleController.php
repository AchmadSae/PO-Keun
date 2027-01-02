<?php

namespace App\Domain\Core\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Http\Requests\PricingRuleRequest;
use App\Domain\Core\Catalog\Http\Resources\PricingRuleResource;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\CatalogOutlets;
use App\Domain\Core\Catalog\Services\PricingRuleService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Pricing rules for every outlet and for the outlets the user can access; others answer 404. */
class PricingRuleController extends Controller
{
    public function __construct(
        private readonly PricingRuleService $rules,
        private readonly CatalogOutlets $outlets
    ) {}

    /** Daftar aturan harga */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,scheduled,expired,inactive'],
            'target_type' => ['nullable', 'in:all,product,category'],
            'kind' => ['nullable', 'in:standard_discount,qty_break,bundle_price,buy_x_get_y'],
        ]);

        return Pagination::collection($this->rules->filtered($this->outlets->visibleRules($request->user()), $filters), $request, PricingRuleResource::class);
    }

    /** Pilihan untuk form aturan harga */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'kinds' => $this->rules->kindOptions(),
            'loyalty_tiers' => $this->rules->tierOptions(),
            /** @var list<array{id: int, name: string}> */
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]]);
    }

    /** Cari produk untuk form aturan harga */
    public function products(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::rows(
            Product::query()->select(['id', 'title', 'sku', 'sell_price', 'category_id'])->search($filters['search'] ?? null)->orderBy('title')->orderBy('id'),
            $request,
            fn (Product $product) => $product->only(['id', 'title', 'sku', 'sell_price', 'category_id'])
        );
    }

    /** Detail aturan harga */
    public function show(Request $request, PricingRule $pricingRule): PricingRuleResource
    {
        $this->assertVisible($request, $pricingRule);

        return $this->resource($pricingRule);
    }

    /** Tambah aturan harga */
    public function store(PricingRuleRequest $request): JsonResponse
    {
        $rule = $this->rules->create($this->payload($request), $request->user()->id);

        return $this->resource($rule)->response()->setStatusCode(201);
    }

    /** Ubah aturan harga */
    public function update(PricingRuleRequest $request, PricingRule $pricingRule): PricingRuleResource
    {
        $this->assertVisible($request, $pricingRule);
        $this->rules->update($pricingRule, $this->payload($request));

        return $this->resource($pricingRule);
    }

    /** Hapus aturan harga */
    public function destroy(Request $request, PricingRule $pricingRule): Response
    {
        $this->assertVisible($request, $pricingRule);
        $this->rules->delete($pricingRule);

        return response()->noContent();
    }

    /** Pratinjau aturan harga tanpa menyimpan */
    public function preview(PricingRuleRequest $request): JsonResponse
    {
        $customer = $request->validate(['preview_customer_id' => ['nullable', 'integer', 'exists:customers,id']]);

        return response()->json(['data' => $this->rules->preview($this->payload($request), isset($customer['preview_customer_id']) ? (int) $customer['preview_customer_id'] : null)]);
    }

    private function payload(PricingRuleRequest $request): array
    {
        $payload = $request->payload();

        if ($payload['rule']['outlet_id'] !== null) {
            $this->outlets->assertAccess($request->user(), $payload['rule']['outlet_id']);
        }

        return $payload;
    }

    private function assertVisible(Request $request, PricingRule $rule): void
    {
        abort_unless($this->outlets->visibleRules($request->user())->whereKey($rule->id)->exists(), 404);
    }

    private function resource(PricingRule $rule): PricingRuleResource
    {
        return new PricingRuleResource($rule->fresh(['product:id,title', 'category:id,name', 'creator:id,name', 'qtyBreaks', 'bundleItems', 'buyGetItems']));
    }
}
