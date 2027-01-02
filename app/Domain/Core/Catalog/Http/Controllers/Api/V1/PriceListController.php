<?php

namespace App\Domain\Core\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\CatalogOutlets;
use App\Domain\Core\Catalog\Services\PriceListService;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/** Selling prices per outlet, limited to the outlets the user can access. */
class PriceListController extends Controller
{
    public function __construct(
        private readonly PriceListService $priceLists,
        private readonly CatalogOutlets $outlets,
        private readonly CapabilityChecker $capabilities
    ) {}

    /**
     * Daftar harga per outlet
     *
     * @response array{data: list<array{
     *     product_id: int, title: string, sku: string|null, category: array{id: int, name: string}|null, sell_price: int,
     *     prices: list<array{outlet_id: int, sell_price: int}>,
     *     variants: list<array{product_variant_id: int, label: string, sku: string, prices: list<array{outlet_id: int, sell_price: int}>}>,
     * }>}
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'outlet_id' => ['nullable', 'integer'],
        ]);

        $outletIds = $this->outlets->idsFor($request->user());
        if (isset($filters['outlet_id'])) {
            $this->outlets->assertAccess($request->user(), (int) $filters['outlet_id']);
            $outletIds = [(int) $filters['outlet_id']];
        }

        $page = Pagination::paginate(
            Product::query()->with('category:id,name')->search($filters['search'] ?? null)
                ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
                ->orderBy('title')->orderBy('id'),
            $request
        );

        return JsonResource::collection($page->setCollection($this->priceLists->rows($page->getCollection(), $outletIds)));
    }

    /** Ubah harga jual di satu outlet */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:product,variant'],
            'id' => ['required', 'integer'],
            'outlet_id' => ['required', 'integer'],
            'sell_price' => ['required', 'integer', 'min:0'],
        ]);

        if ($validated['kind'] === 'variant' && ! $this->capabilities->allows('retail.variant.manage')) {
            throw new ApiException(403, 'capability_unavailable', 'Fitur ini tidak tersedia untuk paket atau profil bisnis Anda.');
        }

        $this->outlets->assertAccess($request->user(), (int) $validated['outlet_id']);

        $price = [
            'kind' => $validated['kind'],
            'id' => (int) $validated['id'],
            'outlet_id' => (int) $validated['outlet_id'],
            'sell_price' => (int) $validated['sell_price'],
        ];
        $this->priceLists->setPrice(...array_values($price));

        return response()->json(['data' => $price]);
    }
}
