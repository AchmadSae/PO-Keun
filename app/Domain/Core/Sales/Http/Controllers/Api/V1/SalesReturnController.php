<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\StoreSalesReturnRequest;
use App\Domain\Core\Sales\Http\Requests\UpdateSalesReturnRequest;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SalesReturnDesk;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesReturnController extends Controller
{
    public function __construct(private readonly SalesReturnDesk $salesReturns) {}

    /** Daftar retur penjualan */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'code' => ['nullable', 'string', 'max:100'],
            'invoice' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'return_type' => ['nullable', 'in:refund_cash,store_credit,exchange'],
        ]);
        $query = $this->salesReturns->query($request->user(), [
            'code' => $filters['code'] ?? null,
            'invoice' => $filters['invoice'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'return_type' => $filters['return_type'] ?? null,
        ]);

        return Pagination::rows($query, $request, fn (SalesReturn $return) => [
            'id' => $return->id,
            'code' => $return->code,
            'status' => $return->status,
            'return_type' => $return->return_type,
            'total_return_amount' => (int) $return->total_return_amount,
            'refund_amount' => (int) $return->refund_amount,
            'credited_amount' => (int) $return->credited_amount,
            'extra_payment_amount' => (int) $return->extra_payment_amount,
            'items_count' => (int) $return->items_count,
            'created_at' => $return->created_at?->toIso8601String(),
            'completed_at' => $return->completed_at?->toIso8601String(),
            'transaction' => $return->transaction?->only(['id', 'invoice', 'payment_method', 'payment_status']),
            'customer' => $return->customer?->only(['id', 'name']),
            'cashier' => $return->cashier?->only(['id', 'name']),
        ]);
    }

    /** Detail retur dan transaksi asalnya */
    public function show(Request $request, int $salesReturn): JsonResponse
    {
        return $this->respond($request, $salesReturn);
    }

    /**
     * Cari barang pengganti untuk tukar barang (profil retail_store)
     *
     * @response array{data: list<array{id: int, title: string, barcode: string, sku: string|null, image: string|null, category: array{id: int, name: string}|null, sell_price: int, stock: int}>}
     */
    public function exchangeProducts(Request $request, int $transaction): JsonResponse
    {
        $validated = $request->validate(['search' => ['required', 'string', 'max:100']]);
        $source = $this->salesReturns->transactionFor($request->user(), $transaction);

        if (! $this->salesReturns->canExchange()) {
            throw new ApiException(403, 'capability_unavailable', 'Tukar barang tidak tersedia untuk profil usaha ini.');
        }

        return response()->json(['data' => $this->salesReturns->searchExchangeProducts($validated['search'], $source)->map(fn ($product) => [
            'id' => $product->id,
            'title' => $product->title,
            'barcode' => $product->barcode,
            'sku' => $product->sku,
            'image' => $product->image,
            'category' => $product->category?->only(['id', 'name']),
            'sell_price' => (int) $product->price,
            'stock' => (int) $product->stock,
        ])->values()]);
    }

    /** Buat draft retur atau tukar barang */
    public function store(StoreSalesReturnRequest $request, Transaction $transaction): JsonResponse
    {
        $salesReturn = $this->salesReturns->create($request->user(), $transaction, $request->validated());

        return $this->respond($request, $salesReturn->id, 201);
    }

    /** Ubah draft retur */
    public function update(UpdateSalesReturnRequest $request, SalesReturn $salesReturn): JsonResponse
    {
        $this->salesReturns->update($request->user(), $salesReturn, $request->validated());

        return $this->respond($request, $salesReturn->id);
    }

    /** Selesaikan retur: stok kembali dan uang atau kredit dicatat */
    public function complete(Request $request, SalesReturn $salesReturn): JsonResponse
    {
        $this->salesReturns->complete($request->user(), $salesReturn);

        return $this->respond($request, $salesReturn->id);
    }

    private function respond(Request $request, int $id, int $status = 200): JsonResponse
    {
        $salesReturn = $this->salesReturns->salesReturnFor($request->user(), $id);

        return response()->json(['data' => [
            ...$this->salesReturns->present($salesReturn),
            'source_transaction' => $this->salesReturns->presentTransaction($salesReturn->transaction, $salesReturn),
        ]], $status);
    }
}
