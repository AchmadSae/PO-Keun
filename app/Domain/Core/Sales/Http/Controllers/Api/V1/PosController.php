<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Services\CartPricingService;
use App\Domain\Core\Sales\Services\CheckoutService;
use App\Domain\Core\Sales\Services\PosCatalogService;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class PosController extends Controller
{
    public function __construct(private readonly PosCatalogService $posCatalog) {}

    /** Data layar kasir: kategori, metode pembayaran, rekening, dan ringkasan shift */
    public function context(Request $request, CheckoutService $checkout, CartPricingService $pricing): JsonResponse
    {
        $context = $checkout->screenContext($request->user()->id);

        return response()->json(['data' => [
            'categories' => $this->posCatalog->categories()->map->only(['id', 'name', 'image'])->values(),
            'payment_gateways' => $context['paymentGateways'],
            'default_payment_gateway' => $context['defaultPaymentGateway'],
            'bank_accounts' => $context['bankAccounts']->map->only(['id', 'bank_name', 'account_number', 'account_name'])->values(),
            'loyalty_tiers' => $pricing->tierOptions(),
            'active_shift' => $context['shiftSummary'],
        ]]);
    }

    /** Cari produk di outlet aktif (nama, barcode, atau SKU) */
    public function products(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'in_stock' => ['nullable', 'boolean'],
        ]);

        $page = Pagination::paginate(
            $this->posCatalog->search($filters['search'] ?? null, isset($filters['category_id']) ? (int) $filters['category_id'] : null, $request->boolean('in_stock')),
            $request
        );
        $products = $page->getCollection();
        $extras = $this->posCatalog->extras($products);
        $soldPerVariant = $this->posCatalog->soldPerVariant($products->modelKeys());

        return JsonResource::collection($page->through(fn ($product) => [
            'id' => $product->id,
            'title' => $product->title,
            'barcode' => $product->barcode,
            'sku' => $product->sku,
            'description' => $product->description,
            'image' => $product->image,
            'category' => $product->category?->only(['id', 'name']),
            'sell_price' => (int) $product->sell_price,
            'stock' => (int) $product->stock,
            // Sold only through the code of a variant (lookup), not by this product id.
            'has_variants' => in_array($product->id, $soldPerVariant, true),
            ...$extras[$product->id],
        ]));
    }

    /** Cari satu barang dari kode yang dipindai (produk, varian, atau satuan) */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:100']]);
        $match = $this->posCatalog->findByCode(trim($validated['code']))
            ?? throw new ApiException(404, 'not_found', 'Produk dengan kode ini tidak ditemukan.');

        return response()->json(['data' => [
            'product_id' => (int) ($match['product_id'] ?? $match['id']),
            'product_variant_id' => $match['product_variant_id'] ?? null,
            'product_unit_id' => $match['product_unit_id'] ?? null,
            'title' => $match['title'],
            'variant_label' => $match['variant_label'] ?? null,
            'unit_label' => $match['unit_label'] ?? null,
            'sell_price' => (int) $match['sell_price'],
            'stock' => (int) $match['stock'],
        ]]);
    }
}
