<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\SalesReturnExchangeItem;
use App\Domain\Core\Sales\Models\SalesReturnItem;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sales returns as a user works with them (moved from SalesReturnController, P7-06.3): which
 * sales and returns the user may open, the audited actions, and the data both clients show.
 * The business rules are in SalesReturnService.
 */
class SalesReturnDesk
{
    public function __construct(
        private readonly SalesReturnService $salesReturnService,
        private readonly AuditLogService $auditLogService,
        private readonly CapabilityChecker $capabilities,
        private readonly VariantLookup $variantLookup,
    ) {}

    /** Returns visible to $user. $filters: code, invoice, date_from, date_to, return_type. */
    public function query(User $user, array $filters): Builder
    {
        return SalesReturn::query()
            ->with(['transaction:id,invoice,payment_method,payment_status', 'customer:id,name', 'cashier:id,name'])
            ->when(! $user->isSuperAdmin(), function (Builder $query) use ($user) {
                $query->whereHas('transaction', function (Builder $builder) use ($user) {
                    $builder->where('cashier_id', $user->id);
                });
            })
            ->when($filters['code'], fn (Builder $query, $code) => $query->whereLike('code', '%'.$code.'%'))
            ->when($filters['invoice'], function (Builder $query, $invoice) {
                $query->whereHas('transaction', fn (Builder $builder) => $builder->whereLike('invoice', '%'.$invoice.'%'));
            })
            ->when($filters['date_from'], fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'], fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date))
            ->when($filters['return_type'], fn (Builder $query, $returnType) => $query->where('return_type', $returnType))
            ->withCount('items')
            ->latest();
    }

    public function create(User $user, Transaction $transaction, array $validated): SalesReturn
    {
        $transaction = $this->transactionFor($user, $transaction->id);
        $payload = $this->salesReturnService->prepareDraftPayload($transaction, $validated);
        $salesReturn = $this->salesReturnService->createDraft($transaction, $payload, $user->id);

        $salesReturn->load(['items.product', 'exchangeItems.product']);
        $this->auditLogService->log(
            event: 'sales_return.created',
            module: 'sales_returns',
            auditable: $salesReturn,
            description: 'Draft retur penjualan dibuat.',
            after: $this->salesReturnAuditPayload($salesReturn),
        );

        return $salesReturn;
    }

    public function update(User $user, SalesReturn $salesReturn, array $validated): SalesReturn
    {
        $salesReturn = $this->salesReturnFor($user, $salesReturn->id);
        $this->ensureDraft($salesReturn);
        $before = $this->salesReturnAuditPayload($salesReturn);

        $payload = $this->salesReturnService->prepareDraftPayload($salesReturn->transaction, $validated, $salesReturn->id);
        $this->salesReturnService->updateDraft($salesReturn, $payload);

        $salesReturn->refresh();
        $salesReturn->load(['items.product', 'exchangeItems.product']);
        $this->auditLogService->log(
            event: 'sales_return.updated',
            module: 'sales_returns',
            auditable: $salesReturn,
            description: 'Draft retur penjualan diperbarui.',
            before: $before,
            after: $this->salesReturnAuditPayload($salesReturn),
        );

        return $salesReturn;
    }

    public function complete(User $user, SalesReturn $salesReturn): SalesReturn
    {
        $salesReturn = $this->salesReturnFor($user, $salesReturn->id);
        $this->ensureDraft($salesReturn);
        $before = $this->salesReturnAuditPayload($salesReturn);

        $this->salesReturnService->complete($salesReturn, $user->id);

        $salesReturn->refresh();
        $salesReturn->load(['items.product', 'exchangeItems.product']);
        $this->auditLogService->log(
            event: 'sales_return.completed',
            module: 'sales_returns',
            auditable: $salesReturn,
            description: 'Retur penjualan diselesaikan.',
            before: $before,
            after: $this->salesReturnAuditPayload($salesReturn),
        );

        return $salesReturn;
    }

    /** Exchange (tukar barang) is a retail_store-only rule (P5-04), not a capability code. */
    public function canExchange(): bool
    {
        return $this->capabilities->profile() === 'retail_store';
    }

    /** Barcode/title/SKU search for exchange replacement items, outlet-scoped, variant products excluded (P5-01 parity). */
    public function searchExchangeProducts(?string $search, Transaction $transaction): Collection
    {
        if (! $this->canExchange() || blank($search)) {
            return collect();
        }

        $outletId = $transaction->outlet_id;

        $products = Product::query()
            ->with('category:id,name')
            ->where(function (Builder $builder) use ($search) {
                $builder
                    ->whereLike('title', '%'.$search.'%')
                    ->orWhereLike('barcode', '%'.$search.'%')
                    ->orWhereLike('sku', '%'.$search.'%');
            })
            ->withOutletFigures($outletId)
            ->orderBy('title')
            ->limit(20)
            ->get()
            ->each(function (Product $product) use ($outletId) {
                $product->setAttribute('stock', (int) $product->outlet_stock);
                $product->setAttribute('price', $product->priceAt($outletId));
            });

        $variantProductIds = $this->variantLookup->productIdsWithVariants($products->pluck('id')->all());

        if ($variantProductIds !== []) {
            $products = $products->reject(fn (Product $product) => in_array($product->id, $variantProductIds, true))->values();
        }

        return $products;
    }

    public function transactionFor(User $user, int $transactionId): Transaction
    {
        return Transaction::query()
            ->with([
                'cashier:id,name',
                'customer:id,name',
                'receivable',
                'details.product:id,title,barcode,sku,buy_price',
                'details.salesReturnItems.salesReturn:id,status',
            ])
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('cashier_id', $user->id))
            ->findOrFail($transactionId);
    }

    public function salesReturnFor(User $user, int $salesReturnId): SalesReturn
    {
        return SalesReturn::query()
            ->with([
                'customer:id,name',
                'cashier:id,name',
                'transaction.cashier:id,name',
                'transaction.customer:id,name',
                'transaction.receivable',
                'transaction.details.product:id,title,barcode,sku,buy_price',
                'transaction.details.salesReturnItems.salesReturn:id,status',
                'items.product:id,title,barcode,sku,buy_price',
                'items.transactionDetail:id,transaction_id,product_id,qty,price',
                'exchangeItems.product:id,title,barcode,sku,buy_price',
            ])
            ->when(! $user->isSuperAdmin(), function (Builder $query) use ($user) {
                $query->whereHas('transaction', fn (Builder $builder) => $builder->where('cashier_id', $user->id));
            })
            ->findOrFail($salesReturnId);
    }

    public function presentTransaction(Transaction $transaction, ?SalesReturn $salesReturn = null): array
    {
        $draftItems = collect($salesReturn?->items ?? [])
            ->keyBy('transaction_detail_id');
        // With modifiers: the client estimates the refund from `price`.
        $lineTotals = $this->salesReturnService->lineTotals($transaction->details);

        return [
            'id' => $transaction->id,
            'invoice' => $transaction->invoice,
            'created_at' => $transaction->getRawOriginal('created_at')
                ? Carbon::parse($transaction->getRawOriginal('created_at'))->toISOString()
                : null,
            'cashier' => $transaction->cashier ? [
                'id' => $transaction->cashier->id,
                'name' => $transaction->cashier->name,
            ] : null,
            'customer' => $transaction->customer ? [
                'id' => $transaction->customer->id,
                'name' => $transaction->customer->name,
            ] : null,
            'grand_total' => (int) $transaction->grand_total,
            'payment_method' => $transaction->payment_method,
            'payment_status' => $transaction->payment_status,
            'receivable' => $transaction->receivable ? [
                'id' => $transaction->receivable->id,
                'total' => (int) $transaction->receivable->total,
                'paid' => (int) $transaction->receivable->paid,
                'status' => $transaction->receivable->status,
                'remaining' => (int) $transaction->receivable->remaining,
            ] : null,
            /** @var list<array{product_id: int, product: array{id: int, title: string, barcode: string, sku: string|null}|null, qty: int, unit_price: int, subtotal: int}> */
            'draft_exchange_items' => collect($salesReturn?->exchangeItems ?? [])
                ->map(fn (SalesReturnExchangeItem $item) => [
                    'product_id' => $item->product_id,
                    'product' => $item->product ? [
                        'id' => $item->product->id,
                        'title' => $item->product->title,
                        'barcode' => $item->product->barcode,
                        'sku' => $item->product->sku,
                    ] : null,
                    'qty' => (int) $item->qty,
                    'unit_price' => (int) $item->unit_price,
                    'subtotal' => (int) $item->subtotal,
                ])
                ->values(),
            /** @var list<array{id: int, product_id: int, product: array{id: int, title: string, barcode: string, sku: string|null}|null, qty: int, price: int, returned_completed_qty: int, remaining_returnable_qty: int, draft_item: array{qty_return: int, return_reason: string|null, restock_to_inventory: bool, subtotal: int}|null}> */
            'details' => $transaction->details->map(function (TransactionDetail $detail) use ($draftItems, $lineTotals) {
                $completedReturnedQty = (int) $detail->salesReturnItems
                    ->filter(fn (SalesReturnItem $item) => $item->salesReturn?->status === 'completed')
                    ->sum('qty_return');

                $draftItem = $draftItems->get($detail->id);
                $qtySold = (int) $detail->qty;

                return [
                    'id' => $detail->id,
                    'product_id' => $detail->product_id,
                    'product' => $detail->product ? [
                        'id' => $detail->product->id,
                        'title' => $detail->product->title,
                        'barcode' => $detail->product->barcode,
                        'sku' => $detail->product->sku,
                    ] : null,
                    'qty' => $qtySold,
                    'price' => $lineTotals[$detail->id],
                    'returned_completed_qty' => $completedReturnedQty,
                    'remaining_returnable_qty' => max(0, $qtySold - $completedReturnedQty),
                    'draft_item' => $draftItem ? [
                        'qty_return' => (int) $draftItem->qty_return,
                        'return_reason' => $draftItem->return_reason,
                        'restock_to_inventory' => (bool) $draftItem->restock_to_inventory,
                        'subtotal' => (int) $draftItem->subtotal,
                    ] : null,
                ];
            })->values(),
        ];
    }

    public function present(SalesReturn $salesReturn): array
    {
        return [
            'id' => $salesReturn->id,
            'code' => $salesReturn->code,
            'status' => $salesReturn->status,
            'return_type' => $salesReturn->return_type,
            'refund_amount' => (int) $salesReturn->refund_amount,
            'credited_amount' => (int) $salesReturn->credited_amount,
            'total_return_amount' => (int) $salesReturn->total_return_amount,
            'total_exchange_amount' => (int) $salesReturn->total_exchange_amount,
            'extra_payment_amount' => (int) $salesReturn->extra_payment_amount,
            'notes' => $salesReturn->notes,
            'created_at' => optional($salesReturn->created_at)?->toISOString(),
            'completed_at' => optional($salesReturn->completed_at)?->toISOString(),
            'cashier' => $salesReturn->cashier ? [
                'id' => $salesReturn->cashier->id,
                'name' => $salesReturn->cashier->name,
            ] : null,
            'customer' => $salesReturn->customer ? [
                'id' => $salesReturn->customer->id,
                'name' => $salesReturn->customer->name,
            ] : null,
            'transaction' => [
                'id' => $salesReturn->transaction?->id,
                'invoice' => $salesReturn->transaction?->invoice,
            ],
            /** @var list<array{id: int, transaction_detail_id: int, product: array{id: int, title: string, barcode: string, sku: string|null}|null, qty_sold: int, qty_returned_before: int, qty_return: int, unit_price: int, subtotal: int, return_reason: string|null, restock_to_inventory: bool}> */
            'items' => $salesReturn->items->map(function (SalesReturnItem $item) {
                return [
                    'id' => $item->id,
                    'transaction_detail_id' => $item->transaction_detail_id,
                    'product' => $item->product ? [
                        'id' => $item->product->id,
                        'title' => $item->product->title,
                        'barcode' => $item->product->barcode,
                        'sku' => $item->product->sku,
                    ] : null,
                    'qty_sold' => (int) $item->qty_sold,
                    'qty_returned_before' => (int) $item->qty_returned_before,
                    'qty_return' => (int) $item->qty_return,
                    'unit_price' => (int) $item->unit_price,
                    'subtotal' => (int) $item->subtotal,
                    'return_reason' => $item->return_reason,
                    'restock_to_inventory' => (bool) $item->restock_to_inventory,
                ];
            })->values(),
            /** @var list<array{id: int, product_id: int, product: array{id: int, title: string, barcode: string, sku: string|null}|null, qty: int, unit_price: int, subtotal: int}> */
            'exchange_items' => $salesReturn->exchangeItems->map(function (SalesReturnExchangeItem $item) {
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product' => $item->product ? [
                        'id' => $item->product->id,
                        'title' => $item->product->title,
                        'barcode' => $item->product->barcode,
                        'sku' => $item->product->sku,
                    ] : null,
                    'qty' => (int) $item->qty,
                    'unit_price' => (int) $item->unit_price,
                    'subtotal' => (int) $item->subtotal,
                ];
            })->values(),
        ];
    }

    public function hasReturnableItems(Transaction $transaction): bool
    {
        return $transaction->details->contains(function (TransactionDetail $detail) {
            $completedReturnedQty = (int) $detail->salesReturnItems
                ->filter(fn (SalesReturnItem $item) => $item->salesReturn?->status === 'completed')
                ->sum('qty_return');

            return $completedReturnedQty < (int) $detail->qty;
        });
    }

    private function salesReturnAuditPayload(SalesReturn $salesReturn): array
    {
        return [
            'code' => $salesReturn->code,
            'status' => $salesReturn->status,
            'return_type' => $salesReturn->return_type,
            'refund_amount' => (int) $salesReturn->refund_amount,
            'credited_amount' => (int) $salesReturn->credited_amount,
            'total_return_amount' => (int) $salesReturn->total_return_amount,
            'total_exchange_amount' => (int) $salesReturn->total_exchange_amount,
            'extra_payment_amount' => (int) $salesReturn->extra_payment_amount,
            'transaction_id' => (int) $salesReturn->transaction_id,
            'items_summary' => $salesReturn->items->map(fn (SalesReturnItem $item) => [
                'product_id' => $item->product_id,
                'product_title' => $item->product?->title,
                'qty_return' => (int) $item->qty_return,
                'subtotal_return' => (int) $item->subtotal_return,
                'restock_to_inventory' => (bool) $item->restock_to_inventory,
            ])->values()->all(),
            'exchange_items_summary' => $salesReturn->exchangeItems->map(fn (SalesReturnExchangeItem $item) => [
                'product_id' => $item->product_id,
                'product_title' => $item->product?->title,
                'qty' => (int) $item->qty,
                'subtotal' => (int) $item->subtotal,
            ])->values()->all(),
        ];
    }

    private function ensureDraft(SalesReturn $salesReturn): void
    {
        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'sales_return' => 'Retur penjualan yang sudah selesai tidak dapat diubah lagi.',
            ]);
        }
    }
}
