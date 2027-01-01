<?php

namespace App\Domain\Core\Sales\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Http\Requests\CheckoutRequest;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\CartPricingService;
use App\Domain\Core\Sales\Services\CheckoutInput;
use App\Domain\Core\Sales\Services\CheckoutService;
use App\Domain\Core\Sales\Services\TransactionPaymentService;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly CartPricingService $cartPricing,
        private readonly CheckoutService $checkoutService,
        private readonly TransactionPaymentService $transactionPayments,
        private readonly CurrentOutlet $currentOutlet,
        private readonly CapabilityChecker $capabilities,
        private readonly VariantLookup $variantLookup,
        private readonly UnitLookup $unitLookup
    ) {}

    /**
     * index
     *
     * @return void
     */
    public function index()
    {
        $userId = auth()->user()->id;

        // Get active cart items (not held)
        $carts = Cart::with('product')
            ->where('cashier_id', $userId)
            ->active()
            ->latest()
            ->get();

        // P5-01: the title shown for a variant line adds its attribute label (e.g. "Merah / L").
        // P5-02: a line sold by an alternate unit (e.g. "Dus") shows that unit's name the same way.
        $carts->each(function (Cart $cart) {
            if ($cart->product_variant_id) {
                $variant = $this->variantLookup->get($cart->product_variant_id, null);
                $cart->setAttribute('variant_label', $variant['variant_label'] ?? null);
            }

            if ($cart->product_unit_id) {
                $unit = $this->unitLookup->get($cart->product_unit_id);
                $cart->setAttribute('unit_label', $unit['name'] ?? null);
            }
        });

        $initialPricingPreview = $this->cartPricing->initialPreview($carts);

        // Get held carts grouped by hold_id
        $heldCarts = Cart::with('product:id,title,sell_price,image')
            ->where('cashier_id', $userId)
            ->held()
            ->get()
            ->groupBy('hold_id')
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

        // get all products with categories for product grid
        // ADR-0004: the grid shows stock and price of the outlet the cashier works in.
        $outletId = $this->currentOutlet->id();
        $products = Product::with('category:id,name')
            ->select('id', 'barcode', 'title', 'description', 'image', 'buy_price', 'sell_price', 'stock', 'category_id')
            ->inStockAt($outletId)
            ->when($outletId !== null, fn ($query) => $query->withOutletFigures($outletId))
            ->orderBy('title')
            ->get()
            ->each(fn (Product $product) => $this->applyOutletFigures($product, $outletId));

        // P5-01: a product with variants is not directly sellable (the grid tile has no variant
        // picker yet); it is reachable only through barcode/SKU search, which resolves the variant.
        $variantProductIds = $this->variantLookup->productIdsWithVariants($products->pluck('id')->all());
        if ($variantProductIds !== []) {
            $products = $products->reject(fn (Product $product) => in_array($product->id, $variantProductIds, true))->values();
        }

        // P5-02: a product with alternate selling units (e.g. "Dus") carries them so the grid can
        // offer a unit picker; without the capability (or for a product with none) this is empty,
        // and the tile behaves exactly as before.
        $unitsByProduct = $this->capabilities->allows('retail.uom.manage')
            ? $this->unitLookup->unitsForProducts($products->pluck('id')->all())
            : [];

        $pricingBadges = $this->cartPricing->productBadges($products);
        $products = $products->map(function (Product $product) use ($pricingBadges, $unitsByProduct) {
            $pricing = $pricingBadges->get($product->id);

            return [
                ...$product->toArray(),
                'units' => $unitsByProduct[$product->id] ?? [],
                'pricing_badge' => $pricing && ! empty($pricing['pricing_rule']) ? [
                    'label' => $pricing['pricing_rule']['label'],
                    'promo_price' => $pricing['pricing_rule']['price_context']
                        ? $pricing['effective_unit_price']
                        : null,
                    'base_price' => $pricing['base_unit_price'],
                    'kind' => $pricing['pricing_rule']['kind'],
                ] : null,
            ];
        });

        // get all categories
        $categories = Category::select('id', 'name', 'image')
            ->orderBy('name')
            ->get();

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

    /**
     * searchProduct
     *
     * @param  mixed  $request
     * @return void
     */
    public function searchProduct(Request $request)
    {
        $code = trim((string) $request->barcode);
        $outletId = $this->currentOutlet->id();

        // P5-01: SKU and variant lookup is a retail capability; without it this behaves
        // exactly as before (plain barcode-only match against a simple product).
        $skuAndVariantAllowed = $this->capabilities->allows('retail.barcode.scan');

        $product = Product::where('barcode', $code)
            ->when($skuAndVariantAllowed, fn (Builder $query) => $query->orWhere('sku', $code))
            ->first();

        if ($product && $this->variantLookup->productIdsWithVariants([$product->id]) === []) {
            $this->applyOutletFigures($product, $outletId);

            return response()->json([
                'success' => true,
                'data' => $product,
            ]);
        }

        if ($skuAndVariantAllowed) {
            $variantMatch = $this->variantLookup->findByCode($code, $outletId);

            if ($variantMatch) {
                return response()->json([
                    'success' => true,
                    'data' => $variantMatch,
                ]);
            }

            // P5-02: a code can also be an alternate unit's own barcode (e.g. a "Dus" label).
            $unitMatch = $this->unitLookup->findByCode($code);

            if ($unitMatch) {
                $unitProduct = Product::find($unitMatch['product_id']);

                if ($unitProduct) {
                    $this->applyOutletFigures($unitProduct, $outletId);

                    return response()->json([
                        'success' => true,
                        'data' => [
                            'product_id' => $unitProduct->id,
                            'product_unit_id' => $unitMatch['product_unit_id'],
                            'title' => $unitProduct->title,
                            'unit_label' => $unitMatch['name'],
                            'sell_price' => $unitMatch['sell_price'],
                            'stock' => intdiv($unitProduct->stock, max(1, $unitMatch['conversion_factor'])),
                        ],
                    ]);
                }
            }
        }

        return response()->json([
            'success' => false,
            'data' => null,
        ]);
    }

    public function previewPricing(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'shipping_cost' => ['nullable', 'integer', 'min:0'],
            'redeem_points' => ['nullable', 'integer', 'min:0'],
            'customer_voucher_id' => ['nullable', 'integer', 'exists:customer_vouchers,id'],
        ]);

        $customer = isset($validated['customer_id'])
            ? $this->cartPricing->findCustomer((int) $validated['customer_id'])
            : null;
        $voucher = isset($validated['customer_voucher_id'])
            ? $this->cartPricing->findVoucher((int) $validated['customer_voucher_id'])
            : null;

        $carts = Cart::with('product.category')
            ->where('cashier_id', $request->user()->id)
            ->active()
            ->latest()
            ->get();

        [, $checkoutPreview] = $this->cartPricing->preview($carts, $customer, [
            'manual_discount' => (int) ($validated['discount'] ?? 0),
            'shipping_cost' => (int) ($validated['shipping_cost'] ?? 0),
            'redeem_points' => (int) ($validated['redeem_points'] ?? 0),
            'voucher' => $voucher,
        ]);

        return response()->json([
            'success' => true,
            'data' => $checkoutPreview,
        ]);
    }

    /**
     * addToCart
     *
     * @param  mixed  $request
     * @return void
     */
    public function addToCart(Request $request)
    {
        // P3-11: only the product and quantity come from the client; the price is the server's.
        $request->validate([
            'product_id' => ['required', 'integer'],
            'product_variant_id' => ['nullable', 'integer'],
            'product_unit_id' => ['nullable', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        // Cari produk berdasarkan ID yang diberikan
        $product = Product::whereId($request->product_id)->first();

        // Jika produk tidak ditemukan, redirect dengan pesan error
        if (! $product) {
            return redirect()->back()->with('error', 'Product not found.');
        }

        $outletId = $this->currentOutlet->id();
        $variantId = $request->integer('product_variant_id') ?: null;
        $unitId = $request->integer('product_unit_id') ?: null;

        if ($variantId && $unitId) {
            return redirect()->back()->with('error', 'Varian dan satuan jual tidak bisa dipilih bersamaan.');
        }

        if ($variantId) {
            // P5-01: a variant carries its own stock/price; the parent product's are not used for selling.
            $variant = $this->variantLookup->get($variantId, $outletId);

            if (! $variant || $variant['product_id'] !== $product->id) {
                return redirect()->back()->with('error', 'Varian tidak ditemukan.');
            }

            if ($variant['stock'] < $request->qty) {
                return redirect()->back()->with('error', 'Out of Stock Product!.');
            }

            $unitPrice = $variant['sell_price'];
        } elseif ($unitId) {
            // P5-02: the chosen quantity is in the unit's own packaging; stock is still the
            // product's own base-unit stock, so the check multiplies by the conversion factor.
            if (! $this->capabilities->allows('retail.uom.manage')) {
                return redirect()->back()->with('error', 'Satuan jual tidak tersedia.');
            }

            $unit = $this->unitLookup->get($unitId);

            if (! $unit || $unit['product_id'] !== $product->id) {
                return redirect()->back()->with('error', 'Satuan jual tidak ditemukan.');
            }

            if ($product->stockAt($outletId) < $request->qty * $unit['conversion_factor']) {
                return redirect()->back()->with('error', 'Out of Stock Product!.');
            }

            $unitPrice = $unit['sell_price'];
        } else {
            if (! $product->isAvailableAt($outletId)) {
                return redirect()->back()->with('error', 'Produk tidak dijual di outlet ini.');
            }

            // Cek stok produk di outlet ini (ADR-0004)
            if ($product->stockAt($outletId) < $request->qty) {
                return redirect()->back()->with('error', 'Out of Stock Product!.');
            }

            $unitPrice = $product->priceAt($outletId);
        }

        // Cek keranjang (satu baris per produk, varian DAN satuan, agar baris berbeda tidak tergabung)
        $cart = Cart::with('product')
            ->where('product_id', $request->product_id)
            ->where('product_variant_id', $variantId)
            ->where('product_unit_id', $unitId)
            ->where('cashier_id', auth()->user()->id)
            ->first();

        if ($cart) {
            // Tingkatkan qty
            $cart->increment('qty', $request->qty);

            // Jumlahkan harga * kuantitas
            $cart->price = $unitPrice * $cart->qty;

            $cart->save();
        } else {
            // Insert ke keranjang. Harga dari server (harga outlet), bukan sell_price kiriman klien.
            Cart::create([
                'cashier_id' => auth()->user()->id,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'product_unit_id' => $unitId,
                'qty' => (int) $request->qty,
                'price' => $unitPrice * (int) $request->qty,
            ]);
        }

        return redirect()->route('transactions.index')->with('success', 'Product Added Successfully!.');
    }

    /**
     * destroyCart
     *
     * @param  mixed  $request
     * @return void
     */
    public function destroyCart($cart_id)
    {
        // P3-12: a cashier may only remove lines from their own cart. Another cashier's
        // line answers the same as a missing one (404), like updateCart.
        $cart = Cart::whereId($cart_id)
            ->where('cashier_id', auth()->user()->id)
            ->first();

        abort_if(! $cart, 404);

        $cart->delete();

        return back();
    }

    /**
     * updateCart - Update cart item quantity
     *
     * @param  mixed  $request
     * @param  int  $cart_id
     * @return void
     */
    public function updateCart(Request $request, $cart_id)
    {
        $request->validate([
            'qty' => 'required|integer|min:1',
        ]);

        $cart = Cart::with('product')->whereId($cart_id)
            ->where('cashier_id', auth()->user()->id)
            ->first();

        if (! $cart) {
            return response()->json([
                'success' => false,
                'message' => 'Cart item not found',
            ], 404);
        }

        // Check stock availability at this outlet (ADR-0004)
        $outletId = $this->currentOutlet->id();

        if ($cart->product_variant_id) {
            $variant = $this->variantLookup->get($cart->product_variant_id, $outletId);
            $available = $variant['stock'] ?? 0;
            $unitPrice = $variant['sell_price'] ?? 0;
        } elseif ($cart->product_unit_id) {
            // P5-02: qty is in the unit's own packaging; availability divides the product's
            // base-unit stock by the conversion factor.
            $unit = $this->unitLookup->get($cart->product_unit_id);
            $factor = max(1, (int) ($unit['conversion_factor'] ?? 1));
            $available = intdiv($cart->product->stockAt($outletId), $factor);
            $unitPrice = $unit['sell_price'] ?? 0;
        } else {
            $available = $cart->product->stockAt($outletId);
            $unitPrice = $cart->product->priceAt($outletId);
        }

        if ($available < $request->qty) {
            return response()->json([
                'success' => false,
                'message' => 'Stok tidak mencukupi. Tersedia: '.$available,
            ], 422);
        }

        // Update quantity and price
        $cart->qty = $request->qty;
        $cart->price = $unitPrice * $request->qty;
        $cart->save();

        return back()->with('success', 'Quantity updated successfully');
    }

    /**
     * holdCart - Hold current cart items for later
     *
     * @return JsonResponse
     */
    public function holdCart(Request $request)
    {
        $request->validate([
            'label' => 'nullable|string|max:50',
        ]);

        $userId = auth()->user()->id;

        // Get active cart items
        $activeCarts = Cart::where('cashier_id', $userId)
            ->active()
            ->get();

        if ($activeCarts->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Keranjang kosong, tidak ada yang bisa ditahan',
            ], 422);
        }

        // Generate unique hold ID
        $holdId = 'HOLD-'.strtoupper(uniqid());
        $label = $request->label ?: 'Transaksi '.now()->format('H:i');

        // Mark all active cart items as held
        Cart::where('cashier_id', $userId)
            ->active()
            ->update([
                'hold_id' => $holdId,
                'hold_label' => $label,
                'held_at' => now(),
            ]);

        return back()->with('success', 'Transaksi ditahan: '.$label);
    }

    /**
     * resumeCart - Resume a held cart
     *
     * @param  string  $holdId
     * @return JsonResponse
     */
    public function resumeCart($holdId)
    {
        $userId = auth()->user()->id;

        // Check if there are any active carts (not held)
        $activeCarts = Cart::where('cashier_id', $userId)
            ->active()
            ->count();

        if ($activeCarts > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Selesaikan atau tahan transaksi aktif terlebih dahulu',
            ], 422);
        }

        // Get held carts
        $heldCarts = Cart::where('cashier_id', $userId)
            ->forHold($holdId)
            ->get();

        if ($heldCarts->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi ditahan tidak ditemukan',
            ], 404);
        }

        // Resume by clearing hold info
        Cart::where('cashier_id', $userId)
            ->forHold($holdId)
            ->update([
                'hold_id' => null,
                'hold_label' => null,
                'held_at' => null,
            ]);

        return back()->with('success', 'Transaksi dilanjutkan');
    }

    /**
     * clearHold - Delete a held cart
     *
     * @param  string  $holdId
     * @return JsonResponse
     */
    public function clearHold($holdId)
    {
        $userId = auth()->user()->id;

        $deleted = Cart::where('cashier_id', $userId)
            ->forHold($holdId)
            ->delete();

        if ($deleted === 0) {
            return request()->wantsJson()
                ? response()->json([
                    'success' => false,
                    'message' => 'Transaksi ditahan tidak ditemukan',
                ], 404)
                : back()->with('error', 'Transaksi ditahan tidak ditemukan');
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
        $userId = auth()->user()->id;

        $heldCarts = Cart::with('product:id,title,sell_price,image')
            ->where('cashier_id', $userId)
            ->held()
            ->get()
            ->groupBy('hold_id')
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
        $result = $this->checkoutService->checkout(new CheckoutInput(
            cashierId: auth()->user()->id,
            payLater: $request->boolean('pay_later'),
            paymentGateway: $request->input('payment_gateway'),
            hasDueDate: $request->filled('due_date'),
            dueDate: $request->due_date,
            manualDiscount: (int) $request->input('discount', 0),
            shippingCost: (int) $request->input('shipping_cost', 0),
            redeemPoints: (int) $request->input('redeem_points', 0),
            cash: (int) $request->cash,
            customerId: $request->customer_id,
            customerLookupId: $request->filled('customer_id') ? $request->integer('customer_id') : null,
            voucherId: $request->filled('customer_voucher_id') ? $request->integer('customer_voucher_id') : null,
            bankAccountId: $request->bank_account_id,
        ));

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
        // Same path as the webhooks (P7-07.1): a QR order takes its stock out here, once.
        $beforeStatus = $this->transactionPayments->applyStatus($transaction, 'paid');

        if ($beforeStatus === 'paid') {
            return redirect()
                ->back()
                ->with('error', 'Transaksi sudah dibayar.');
        }

        $this->auditLogService->log(
            event: 'transaction.payment_confirmed',
            module: 'transactions',
            auditable: $transaction,
            description: "Pembayaran untuk invoice {$transaction->invoice} dikonfirmasi.",
            before: [
                'invoice' => $transaction->invoice,
                'payment_method' => $transaction->payment_method,
                'payment_status' => $beforeStatus,
                'bank_account_id' => $transaction->bank_account_id,
            ],
            after: [
                'invoice' => $transaction->invoice,
                'payment_method' => $transaction->payment_method,
                'payment_status' => 'paid',
                'bank_account_id' => $transaction->bank_account_id,
            ],
            meta: [
                'invoice' => $transaction->invoice,
                'bank_account_id' => $transaction->bank_account_id,
            ],
        );

        return redirect()
            ->back()
            ->with('success', "Pembayaran untuk invoice {$transaction->invoice} berhasil dikonfirmasi.");
    }

    /** Show the product with the stock and price of $outletId (ADR-0004). */
    private function applyOutletFigures(Product $product, ?int $outletId): void
    {
        if ($outletId === null) {
            return;
        }

        $hasFigures = array_key_exists('outlet_stock', $product->getAttributes());
        $stock = $hasFigures ? (int) $product->outlet_stock : $product->stockAt($outletId);
        $price = $hasFigures ? ($product->outlet_sell_price ?? $product->sell_price) : $product->priceAt($outletId);

        $product->setAttribute('stock', $stock);
        $product->setAttribute('sell_price', (int) $price);
        $product->offsetUnset('outlet_stock');
        $product->offsetUnset('outlet_sell_price');
    }
}
