<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-04 (#43): tukar barang (exchange), retail_store profile only. Returned items settle
 * against replacement items' value instead of a plain refund/credit.
 */
class SalesReturnExchangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
            'sales-returns-complete',
            'cashier-shifts-access',
            'cashier-shifts-open',
            'cashier-shifts-close',
        ] as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }

    public function test_exchange_is_denied_outside_retail_store_profile(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
        ]);

        [$transaction, $detail] = $this->createTransaction($user);
        $replacement = $this->createReplacementProduct();

        $response = $this
            ->actingAs($user)
            ->post(route('sales-returns.store', $transaction), [
                'return_type' => 'exchange',
                'items' => [
                    [
                        'transaction_detail_id' => $detail->id,
                        'qty_return' => 1,
                        'return_reason' => 'Tukar barang',
                        'restock_to_inventory' => true,
                    ],
                ],
                'exchange_items' => [
                    ['product_id' => $replacement->id, 'qty' => 1],
                ],
            ]);

        $response->assertInvalid(['return_type']);
        $this->assertDatabaseCount('sales_returns', 0);
    }

    public function test_exchange_with_pricier_replacement_collects_an_extra_cash_payment(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
            'sales-returns-complete',
        ]);

        [$transaction, $detail, $product] = $this->createTransaction($user, stock: 5);
        $replacement = $this->createReplacementProduct(sellPrice: 90000, buyPrice: 50000, stock: 3);
        $shift = $this->openShiftFor($user);

        $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar ukuran',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $replacement->id, 'qty' => 1],
            ],
        ]);

        $salesReturn = SalesReturn::firstOrFail();
        $this->assertSame('exchange', $salesReturn->return_type);
        $this->assertSame(60000, $salesReturn->total_return_amount);
        $this->assertSame(90000, $salesReturn->total_exchange_amount);
        $this->assertSame(30000, $salesReturn->extra_payment_amount);
        $this->assertSame(0, $salesReturn->refund_amount);
        $this->assertSame(0, $salesReturn->credited_amount);

        $response = $this->actingAs($user)->post(route('sales-returns.complete', $salesReturn));
        $response->assertSessionDoesntHaveErrors();

        $this->assertSame(6, $product->fresh()->stock);
        $this->assertSame(2, $replacement->fresh()->stock);

        $this->assertDatabaseHas('stock_mutations', [
            'product_id' => $replacement->id,
            'reference_type' => 'sales_return_exchange',
            'reference_id' => $salesReturn->id,
            'mutation_type' => 'out',
            'qty' => 1,
        ]);

        $this->assertDatabaseHas('profits', [
            'transaction_id' => $transaction->id,
            'total' => -15000,
        ]);
        $this->assertDatabaseHas('profits', [
            'transaction_id' => $transaction->id,
            'total' => 40000,
        ]);

        $summary = app(CashierShiftService::class)->calculateSummary($shift->fresh());
        $this->assertSame(30000, $summary['extra_payment_total']);
        $this->assertSame(130000, $summary['expected_cash']);
    }

    public function test_exchange_with_cheaper_replacement_refunds_the_difference_in_cash(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
            'sales-returns-complete',
        ]);

        [$transaction, $detail] = $this->createTransaction($user, stock: 5);
        $replacement = $this->createReplacementProduct(sellPrice: 20000, buyPrice: 10000, stock: 5);
        $shift = $this->openShiftFor($user);

        $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar ke barang lebih murah',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $replacement->id, 'qty' => 1],
            ],
        ]);

        $salesReturn = SalesReturn::firstOrFail();
        $this->assertSame(40000, $salesReturn->refund_amount);
        $this->assertSame(0, $salesReturn->credited_amount);
        $this->assertSame(0, $salesReturn->extra_payment_amount);

        $this->actingAs($user)->post(route('sales-returns.complete', $salesReturn));

        $summary = app(CashierShiftService::class)->calculateSummary($shift->fresh());
        $this->assertSame(40000, $summary['cash_refund_total']);
        $this->assertSame(60000, $summary['expected_cash']);
    }

    public function test_exchange_with_cheaper_replacement_can_settle_the_difference_as_store_credit(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
            'sales-returns-complete',
        ]);

        [$transaction, $detail, , $customer] = $this->createTransaction($user, stock: 5);
        $replacement = $this->createReplacementProduct(sellPrice: 20000, buyPrice: 10000, stock: 5);
        $this->openShiftFor($user);

        $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'exchange_refund_type' => 'store_credit',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar, sisa jadi saldo toko',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $replacement->id, 'qty' => 1],
            ],
        ]);

        $salesReturn = SalesReturn::firstOrFail();
        $this->assertSame(0, $salesReturn->refund_amount);
        $this->assertSame(40000, $salesReturn->credited_amount);

        $this->actingAs($user)->post(route('sales-returns.complete', $salesReturn));

        $this->assertDatabaseHas('customer_credits', [
            'customer_id' => $customer->id,
            'sales_return_id' => $salesReturn->id,
            'amount' => 40000,
            'balance' => 40000,
        ]);
    }

    public function test_exchange_is_rejected_for_pay_later_transactions(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
        ]);

        [$transaction, $detail] = $this->createTransaction(
            $user,
            paymentMethod: 'pay_later',
            paymentStatus: 'paid',
            withReceivable: true
        );
        $replacement = $this->createReplacementProduct();

        $response = $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar barang',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $replacement->id, 'qty' => 1],
            ],
        ]);

        $response->assertInvalid(['return_type']);
        $this->assertDatabaseCount('sales_returns', 0);
    }

    public function test_exchange_rejects_a_replacement_product_that_has_variants(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
        ]);

        [$transaction, $detail] = $this->createTransaction($user);

        $variantParent = Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PARENT-'.Str::upper(Str::random(10)),
            'sku' => 'PARENT-'.Str::upper(Str::random(10)),
            'title' => 'Kaos Varian',
            'description' => 'Produk dengan varian.',
            'buy_price' => 30000,
            'sell_price' => 50000,
            'stock' => 0,
        ]);

        $colorAttribute = ProductAttribute::firstOrCreate(['name' => 'Warna']);

        app(ProductVariantService::class)->create($variantParent, [
            'sku' => 'VAR-'.Str::upper(Str::random(10)),
            'barcode' => 'VARBC-'.Str::upper(Str::random(10)),
            'buy_price' => 30000,
            'sell_price' => 50000,
            'stock' => 10,
            'attributes' => [
                ['product_attribute_id' => $colorAttribute->id, 'value' => 'Merah'],
            ],
        ]);

        $response = $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar barang',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $variantParent->id, 'qty' => 1],
            ],
        ]);

        $response->assertInvalid(['exchange_items']);
        $this->assertDatabaseCount('sales_returns', 0);
    }

    public function test_completing_an_exchange_fails_when_the_replacement_has_insufficient_stock(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $user = $this->createUserWithPermissions([
            'transactions-access',
            'sales-returns-access',
            'sales-returns-create',
            'sales-returns-complete',
        ]);

        [$transaction, $detail, $product] = $this->createTransaction($user, stock: 5);
        $replacement = $this->createReplacementProduct(stock: 0);
        $this->openShiftFor($user);

        $this->actingAs($user)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'exchange',
            'items' => [
                [
                    'transaction_detail_id' => $detail->id,
                    'qty_return' => 1,
                    'return_reason' => 'Tukar barang',
                    'restock_to_inventory' => true,
                ],
            ],
            'exchange_items' => [
                ['product_id' => $replacement->id, 'qty' => 1],
            ],
        ]);

        $salesReturn = SalesReturn::firstOrFail();

        $response = $this->actingAs($user)->post(route('sales-returns.complete', $salesReturn));

        $response->assertInvalid(['sales_return']);
        $this->assertSame('draft', $salesReturn->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(0, $replacement->fresh()->stock);
        // Only the original sale's profit row exists; the failed completion added none (atomicity).
        $this->assertSame(1, Profit::where('transaction_id', $transaction->id)->count());
        $this->assertDatabaseMissing('stock_mutations', [
            'reference_type' => 'sales_return_exchange',
            'reference_id' => $salesReturn->id,
        ]);
    }

    private function createUserWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'Kategori Uji Tukar'], ['description' => 'Kategori pengujian', 'image' => 'category.png']);
    }

    private function createReplacementProduct(int $sellPrice = 70000, int $buyPrice = 40000, int $stock = 10): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'REPL-'.Str::upper(Str::random(10)),
            'sku' => 'REPL-'.Str::upper(Str::random(10)),
            'title' => 'Barang Pengganti '.Str::upper(Str::random(4)),
            'description' => 'Deskripsi barang pengganti.',
            'buy_price' => $buyPrice,
            'sell_price' => $sellPrice,
            'stock' => $stock,
        ]);
    }

    private function createTransaction(
        User $user,
        int $qty = 1,
        int $stock = 10,
        bool $withCustomer = true,
        string $paymentMethod = 'cash',
        string $paymentStatus = 'paid',
        bool $withReceivable = false
    ): array {
        $product = Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'BRCD-'.Str::upper(Str::random(10)),
            'sku' => 'SKU-'.Str::upper(Str::random(10)),
            'title' => 'Produk Uji '.Str::upper(Str::random(4)),
            'description' => 'Deskripsi produk uji.',
            'buy_price' => 45000,
            'sell_price' => 60000,
            'stock' => $stock,
        ]);

        $customer = $withCustomer
            ? Customer::create([
                'name' => 'Customer Test',
                'no_telp' => '08123456789',
                'address' => 'Jalan Test',
            ])
            : null;

        $transaction = Transaction::create([
            'cashier_id' => $user->id,
            'cashier_shift_id' => null,
            'customer_id' => $customer?->id,
            'invoice' => 'TRX-'.Str::upper(Str::random(8)),
            'cash' => 60000 * $qty,
            'change' => 0,
            'discount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 60000 * $qty,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'payment_reference' => null,
            'payment_url' => null,
            'bank_account_id' => null,
        ]);

        $detail = $transaction->details()->create([
            'product_id' => $product->id,
            'qty' => $qty,
            'price' => 60000,
        ]);

        $transaction->profits()->create([
            'total' => 15000 * $qty,
        ]);

        if ($withReceivable) {
            Receivable::create([
                'customer_id' => $customer?->id,
                'transaction_id' => $transaction->id,
                'invoice' => $transaction->invoice,
                'total' => $transaction->grand_total,
                'paid' => $transaction->grand_total,
                'due_date' => now()->addDays(7),
                'status' => 'paid',
            ]);
        }

        return [$transaction->fresh(['details', 'receivable']), $detail, $product, $customer];
    }

    private function openShiftFor(User $user): CashierShift
    {
        return CashierShift::create([
            'user_id' => $user->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
    }
}
