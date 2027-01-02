<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\AddCartItemRequest;
use App\Domain\Core\Sales\Http\Requests\PricingPreviewRequest;
use App\Domain\Core\Sales\Http\Resources\CartItemResource;
use App\Domain\Core\Sales\Services\CartService;
use App\Domain\Shared\Sales\OrderContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The signed-in cashier's own cart at the current outlet. */
class CartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    /** Isi keranjang dan totalnya */
    public function show(Request $request): JsonResponse
    {
        return $this->cart($request);
    }

    /** Tambah barang ke keranjang */
    public function store(AddCartItemRequest $request): JsonResponse
    {
        $this->carts->add(
            $request->user()->id,
            $request->integer('product_id'),
            $request->integer('qty'),
            $request->integer('product_variant_id') ?: null,
            $request->integer('product_unit_id') ?: null,
            $request->modifierIds(),
            $request->validated('note'),
        );

        return $this->cart($request, 201);
    }

    /** Ubah jumlah satu item */
    public function update(Request $request, int $cartItem): JsonResponse
    {
        $validated = $request->validate(['qty' => ['required', 'integer', 'min:1']]);
        $this->carts->updateQty($request->user()->id, $cartItem, (int) $validated['qty']);

        return $this->cart($request);
    }

    /** Hapus satu item */
    public function destroy(Request $request, int $cartItem): Response
    {
        $this->carts->remove($request->user()->id, $cartItem);

        return response()->noContent();
    }

    /** Pilih tipe pesanan dan meja (F&B) */
    public function order(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // null clears the choice.
            'order_type' => ['present', 'nullable', 'string', Rule::in([OrderContext::DINE_IN, OrderContext::TAKEAWAY])],
            'table_id' => ['nullable', 'integer'],
        ]);
        $this->carts->chooseOrder($request->user()->id, $validated['order_type'], isset($validated['table_id']) ? (int) $validated['table_id'] : null);

        return $this->cart($request);
    }

    /** Pratinjau harga: promo, voucher, poin, diskon, dan total yang harus dibayar */
    public function preview(PricingPreviewRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->carts->preview($request->user()->id, $request->validated())]);
    }

    private function cart(Request $request, int $status = 200): JsonResponse
    {
        $userId = $request->user()->id;

        return response()->json(['data' => [
            'items' => CartItemResource::collection($this->carts->label($this->carts->activeLines($userId))),
            /** @var array{order_type: 'dine_in'|'takeaway', table: array{id: int, name: string}|null}|null */
            'order' => $this->carts->order($userId),
            'summary' => $this->carts->preview($userId)['summary'],
        ]], $status);
    }
}
