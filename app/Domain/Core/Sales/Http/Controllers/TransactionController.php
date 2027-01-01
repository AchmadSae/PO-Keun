<?php

namespace App\Domain\Core\Sales\Http\Controllers;

use App\Domain\Core\Sales\Http\Requests\AddCartItemRequest;
use App\Domain\Core\Sales\Http\Requests\CheckoutRequest;
use App\Domain\Core\Sales\Http\Requests\PricingPreviewRequest;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\CartPricingService;
use App\Domain\Core\Sales\Services\CartService;
use App\Domain\Core\Sales\Services\CheckoutService;
use App\Domain\Core\Sales\Services\PosCatalogService;
use App\Domain\Core\Sales\Services\TransactionPaymentService;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function __construct(
        private readonly CartPricingService $cartPricing,
        private readonly CartService $cartService,
        private readonly PosCatalogService $posCatalog,
        private readonly CheckoutService $checkoutService,
        private readonly TransactionPaymentService $transactionPayments
    ) {}

    /**
     * index
     *
     * @return void
     */
    public function index()
    {
        $userId = auth()->user()->id;

        // P5-01/P5-02: a variant or unit line shows its label next to the product title.
        $carts = $this->cartService->label($this->cartService->activeLines($userId));
        $initialPricingPreview = $this->cartPricing->initialPreview($carts);

        // Get held carts grouped by hold_id
        $heldCarts = $this->cartService->held($userId)
            ->map(function ($items, $holdId) {
                $first = $items->first();

                return [
                    'hold_id' => $holdId,
                    'label' => $first->hold_label,
                    'held_at' => $first->held_at?->toISOString(),
                    'items_count' => $items->sum('qty'),
                    'total' => $items->sum('price'),
                ];
            })
            ->values();

        // get all customers
        $customers = $this->cartPricing->customers();

        $products = $this->posCatalog->grid();
        $categories = $this->posCatalog->categories();

        $carts_total = 0;
        foreach ($carts as $cart) {
            $carts_total += $cart->price;
        }

        // Shift summary, payment gateways and bank accounts (CheckoutService owns the payment options).
        $checkoutContext = $this->checkoutService->screenContext($userId);

        return Inertia::render('Dashboard/Transactions/Index', [
            'carts' => $carts,
            'carts_total' => $carts_total,
            'heldCarts' => $heldCarts,
            'customers' => $customers,
            'products' => $products,
            'categories' => $categories,
            'initialPricingPreview' => $initialPricingPreview,
            'paymentGateways' => $checkoutContext['paymentGateways'],
            'defaultPaymentGateway' => $checkoutContext['defaultPaymentGateway'],
            'bankAccounts' => $checkoutContext['bankAccounts'],
            'shiftSummary' => $checkoutContext['shiftSummary'],
            'loyaltyTierOptions' => $this->cartPricing->tierOptions(),
        ]);
    }

    /** Cari produk, varian, atau satuan dari kode yang dipindai */
    public function searchProduct(Request $request)
    {
        $match = $this->posCatalog->findByCode(trim((string) $request->barcode));

        return response()->json(['success' => $match !== null, 'data' => $match]);
    }

    public function previewPricing(PricingPreviewRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->cartService->preview($request->user()->id, $request->validated()),
        ]);
    }

    public function addToCart(AddCartItemRequest $request)
    {
        try {
            $this->cartService->add(
                $request->user()->id,
                $request->integer('product_id'),
                $request->integer('qty'),
                $request->integer('product_variant_id') ?: null,
                $request->integer('product_unit_id') ?: null,
            );
        } catch (ApiException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->route('transactions.index')->with('success', 'Product Added Successfully!.');
    }

    public function destroyCart($cart_id)
    {
        $this->cartService->remove(auth()->user()->id, (int) $cart_id);

        return back();
    }

    /**
     * updateCart - Update cart item quantity
     */
    public function updateCart(Request $request, $cart_id)
    {
        $request->validate([
            'qty' => 'required|integer|min:1',
        ]);

        try {
            $this->cartService->updateQty($request->user()->id, (int) $cart_id, $request->integer('qty'));
        } catch (ApiException $exception) {
            return $this->refused($exception);
        }

        return back()->with('success', 'Quantity updated successfully');
    }

    /**
     * holdCart - Hold current cart items for later
     */
    public function holdCart(Request $request)
    {
        $request->validate([
            'label' => 'nullable|string|max:50',
        ]);

        try {
            $hold = $this->cartService->hold($request->user()->id, $request->label);
        } catch (ApiException $exception) {
            return $this->refused($exception);
        }

        return back()->with('success', 'Transaksi ditahan: '.$hold['label']);
    }

    /**
     * resumeCart - Resume a held cart
     */
    public function resumeCart(string $holdId)
    {
        try {
            $this->cartService->resume(auth()->user()->id, $holdId);
        } catch (ApiException $exception) {
            return $this->refused($exception);
        }

        return back()->with('success', 'Transaksi dilanjutkan');
    }

    /**
     * clearHold - Delete a held cart
     */
    public function clearHold(string $holdId)
    {
        try {
            $this->cartService->clearHold(auth()->user()->id, $holdId);
        } catch (ApiException $exception) {
            return request()->wantsJson()
                ? $this->refused($exception)
                : back()->with('error', $exception->getMessage());
        }

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi ditahan berhasil dihapus',
            ]);
        }

        return back()->with('success', 'Transaksi ditahan berhasil dihapus');
    }

    /**
     * getHeldCarts - Get all held carts for current user
     *
     * @return JsonResponse
     */
    public function getHeldCarts()
    {
        $heldCarts = $this->cartService->held(auth()->user()->id)
            ->map(function ($items, $holdId) {
                $first = $items->first();

                return [
                    'hold_id' => $holdId,
                    'label' => $first->hold_label,
                    'held_at' => $first->held_at,
                    'items_count' => $items->sum('qty'),
                    'total' => $items->sum('price'),
                    'items' => $items->map(fn ($item) => [
                        'id' => $item->id,
                        'product' => $item->product,
                        'qty' => $item->qty,
                        'price' => $item->price,
                    ]),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'held_carts' => $heldCarts,
        ]);
    }

    /**
     * store: POS checkout. Input shapes are validated by CheckoutRequest (P6-10); the
     * business rules live in CheckoutService (P3-09).
     */
    public function store(CheckoutRequest $request)
    {
        $result = $this->checkoutService->checkout($request->toInput());

        if (! $result->transaction) {
            return redirect()
                ->route('transactions.index')
                ->with('error', $result->error);
        }

        if ($result->error) {
            return redirect()
                ->route('transactions.print', $result->transaction->invoice)
                ->with('error', $result->error);
        }

        return to_route('transactions.print', $result->transaction->invoice);
    }

    public function print($invoice)
    {
        // get transaction
        // ADR-0004 (P3-08): the receipt shows the outlet of the sale.
        $transaction = Transaction::with('details.product', 'details.pricingRule', 'cashier', 'customer', 'receivable', 'bankAccount', 'outlet:id,name,address,phone')
            ->where('invoice', $invoice)
            ->firstOrFail();

        return Inertia::render('Dashboard/Transactions/Print', [
            'transaction' => $transaction,
        ]);
    }

    /**
     * Display transaction history.
     */
    public function history(Request $request)
    {
        $salesReturnTablesReady = Schema::hasTable('sales_returns') && Schema::hasTable('sales_return_items');

        $filters = [
            'invoice' => $request->input('invoice'),
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ];

        $query = Transaction::query()
            ->with([
                'cashier:id,name',
                'cashierShift:id,opened_at,status',
                'customer:id,name',
                'receivable',
            ])
            ->withSum('details as total_items', 'qty')
            ->withSum('profits as total_profit', 'total')
            ->orderByDesc('created_at');

        if ($salesReturnTablesReady) {
            $query->with('details.salesReturnItems.salesReturn:id,status');
        }

        if (! $request->user()->isSuperAdmin()) {
            $query->where('cashier_id', $request->user()->id);
        }

        $query
            ->when($filters['invoice'], function (Builder $builder, $invoice) {
                $builder->whereLike('invoice', '%'.$invoice.'%');
            })
            ->when($filters['start_date'], function (Builder $builder, $date) {
                $builder->whereDate('created_at', '>=', $date);
            })
            ->when($filters['end_date'], function (Builder $builder, $date) {
                $builder->whereDate('created_at', '<=', $date);
            });

        $transactions = $query->paginate(10)->withQueryString();
        $transactions->through(function (Transaction $transaction) use ($salesReturnTablesReady) {
            $canCreateSalesReturn = false;

            if ($salesReturnTablesReady) {
                $allReturned = true;

                foreach ($transaction->details as $detail) {
                    $returnedQty = (int) $detail->salesReturnItems
                        ->filter(fn ($item) => $item->salesReturn?->status === 'completed')
                        ->sum('qty_return');

                    if ($returnedQty < (int) $detail->qty) {
                        $allReturned = false;
                        break;
                    }
                }

                $canCreateSalesReturn = $transaction->details->isNotEmpty() && ! $allReturned;
            }

            return [
                ...$transaction->toArray(),
                'can_create_sales_return' => $canCreateSalesReturn,
            ];
        });

        return Inertia::render('Dashboard/Transactions/History', [
            'transactions' => $transactions,
            'filters' => $filters,
            'salesReturnFeatureReady' => $salesReturnTablesReady,
        ]);
    }

    /**
     * Confirm payment for bank transfer transactions
     */
    public function confirmPayment(Transaction $transaction)
    {
        if (! $this->transactionPayments->confirm($transaction)) {
            return redirect()
                ->back()
                ->with('error', 'Transaksi sudah dibayar.');
        }

        return redirect()
            ->back()
            ->with('success', "Pembayaran untuk invoice {$transaction->invoice} berhasil dikonfirmasi.");
    }

    private function refused(ApiException $exception): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $exception->getMessage()], $exception->getStatusCode());
    }
}
