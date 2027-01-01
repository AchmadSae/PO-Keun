<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.3 (#146): a cashier runs a whole shift over /api/v1. */
class CashierApiTest extends TestCase
{
    private const PERMISSIONS = [
        'transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close',
        'sales-returns-access', 'sales-returns-create', 'sales-returns-complete',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([...self::PERMISSIONS, 'cashier-shifts-force-close', 'transactions-confirm-payment'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    public function test_a_whole_shift_runs_over_the_api(): void
    {
        $product = $this->product(['title' => 'Kopi Susu', 'barcode' => 'KOPI-1', 'sell_price' => 20000, 'stock' => 10]);
        $this->actingAs($this->cashier());

        $shift = $this->post('/api/v1/cashier-shifts', ['opening_cash' => 100000])->assertCreated()
            ->assertJsonPath('data.status', 'open')->json('data.id');
        $this->post('/api/v1/cashier-shifts', ['opening_cash' => 1])->assertStatus(422)->assertJsonPath('code', 'validation_failed');

        $this->get('/api/v1/pos/context')->assertOk()
            ->assertJsonPath('data.default_payment_gateway', 'cash')
            ->assertJsonPath('data.active_shift.id', $shift);
        $this->get('/api/v1/pos/products?search=kopi&in_stock=1')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.stock', 10)
            ->assertJsonPath('data.0.has_variants', false)
            ->assertJsonMissingPath('data.0.buy_price');
        $this->get('/api/v1/pos/products/lookup?code=KOPI-1')->assertOk()->assertJsonPath('data.product_id', $product->id);
        $this->get('/api/v1/pos/products/lookup?code=TIDAK-ADA')->assertNotFound()->assertJsonPath('code', 'not_found');

        $item = $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated()->json('data.items.0.id');
        $this->patch("/api/v1/cart/items/{$item}", ['qty' => 3])->assertOk()
            ->assertJsonPath('data.items.0.qty', 3)
            ->assertJsonPath('data.summary.grand_total', 60000);
        $this->patch("/api/v1/cart/items/{$item}", ['qty' => 11])->assertStatus(422)->assertJsonPath('code', 'insufficient_stock');

        $hold = $this->post('/api/v1/held-carts', ['label' => 'Meja 4'])->assertCreated()->json('data.hold_id');
        $this->get('/api/v1/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $this->get('/api/v1/held-carts')->assertOk()->assertJsonPath('data.0.label', 'Meja 4')->assertJsonPath('data.0.items_count', 3);
        $this->post("/api/v1/held-carts/{$hold}/resume")->assertNoContent();

        $sale = $this->post('/api/v1/transactions', ['cash' => 100000])->assertCreated()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.grand_total', 60000)
            ->assertJsonPath('data.change', 40000)
            ->assertJsonPath('data.payment_error', null)
            ->assertJsonMissingPath('data.total_profit')
            ->json('data');
        $this->assertSame(7, $product->fresh()->stock);
        $this->assertStringStartsWith('/api/v1/documents/', $sale['documents']['receipt_58']);
        $this->get($sale['documents']['receipt_58'])->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->get('/api/v1/transactions?invoice='.$sale['invoice'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->get("/api/v1/transactions/{$sale['id']}")->assertOk()
            ->assertJsonPath('data.items.0.title', 'Kopi Susu')
            ->assertJsonPath('data.items.0.returnable_qty', 3);

        $return = ['return_type' => 'refund_cash', 'items' => [['transaction_detail_id' => $sale['items'][0]['id'], 'qty_return' => 2, 'return_reason' => 'Tumpah', 'restock_to_inventory' => true]]];
        $returnId = $this->post("/api/v1/transactions/{$sale['id']}/sales-returns", $return)->assertCreated()
            ->assertJsonPath('data.status', 'draft')->json('data.id');
        $return['items'][0]['qty_return'] = 1;
        $this->patch("/api/v1/sales-returns/{$returnId}", $return)->assertOk()->assertJsonPath('data.refund_amount', 20000);
        $this->post("/api/v1/sales-returns/{$returnId}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->post("/api/v1/sales-returns/{$returnId}/complete")->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->get('/api/v1/sales-returns')->assertOk()->assertJsonPath('data.0.id', $returnId);
        $this->get("/api/v1/transactions/{$sale['id']}")->assertJsonPath('data.items.0.returnable_qty', 2);
        $this->assertSame(8, $product->fresh()->stock);

        // 100.000 + 60.000 sold - 20.000 refunded.
        $this->get("/api/v1/cashier-shifts/{$shift}")->assertOk()->assertJsonPath('data.expected_cash', 140000);
        $this->post("/api/v1/cashier-shifts/{$shift}/close", ['actual_cash' => 139000])->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.cash_difference', -1000);
        $this->get('/api/v1/cashier-shifts?status=closed')->assertOk()->assertJsonPath('data.0.id', $shift);
        $this->get('/api/v1/me')->assertJsonPath('data.active_shift', null);
    }

    public function test_the_preview_total_is_the_checkout_total(): void
    {
        $cashier = $this->cashierWithShift();
        [$bundled, $plain] = [$this->product(['sell_price' => 33333]), $this->product(['sell_price' => 12500])];
        $customer = Customer::create(['name' => 'Budi', 'no_telp' => 62811, 'address' => 'Jl. Uji']);
        PricingRule::create([
            'name' => 'Promo 7%', 'is_active' => true, 'priority' => 100, 'target_type' => 'product', 'product_id' => $bundled->id,
            'customer_scope' => 'registered', 'discount_type' => 'percentage', 'discount_value' => 7,
        ]);
        $voucher = CustomerVoucher::create([
            'customer_id' => $customer->id, 'code' => 'V-'.Str::random(6), 'name' => 'Voucher', 'is_active' => true,
            'discount_type' => CustomerVoucher::TYPE_FIXED_AMOUNT, 'discount_value' => 5000, 'minimum_order' => 0,
        ]);
        $options = ['customer_id' => $customer->id, 'customer_voucher_id' => $voucher->id, 'discount' => 1500, 'shipping_cost' => 9000];

        $this->actingAs($cashier);
        $this->post('/api/v1/cart/items', ['product_id' => $bundled->id, 'qty' => 3])->assertCreated();
        $this->post('/api/v1/cart/items', ['product_id' => $plain->id, 'qty' => 2])->assertCreated();

        $summary = $this->post('/api/v1/cart/preview', $options)->assertOk()->json('data.summary');
        $this->assertGreaterThan(0, $summary['promo_discount_total']);
        $this->assertSame(5000, $summary['voucher_discount_total']);

        // One rupiah less than the preview is refused, exactly the preview is accepted.
        $this->post('/api/v1/transactions', [...$options, 'cash' => $summary['grand_total'] - 1])
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['cash']]);
        $this->assertSame(0, Transaction::count());
        $this->post('/api/v1/transactions', [...$options, 'cash' => $summary['grand_total']])->assertCreated()
            ->assertJsonPath('data.grand_total', $summary['grand_total'])
            ->assertJsonPath('data.change', 0);
    }

    public function test_selling_without_an_open_shift_is_shift_required(): void
    {
        $product = $this->product();
        $sale = $this->saleOf($this->cashierWithShift(), $product);
        $cashier = $this->cashier();
        $this->actingAs($cashier);

        foreach ([
            ['get', 'pos/products', []], ['get', 'pos/products/lookup?code=x', []], ['get', 'cart', []],
            ['post', 'cart/items', ['product_id' => $product->id, 'qty' => 1]], ['patch', 'cart/items/1', ['qty' => 1]],
            ['delete', 'cart/items/1', []], ['post', 'cart/preview', []], ['get', 'held-carts', []], ['post', 'held-carts', []],
            ['post', 'held-carts/HOLD-1/resume', []], ['delete', 'held-carts/HOLD-1', []], ['post', 'transactions', ['cash' => 1]],
        ] as [$method, $path, $body]) {
            $this->json($method, "/api/v1/{$path}", $body)->assertStatus(422)->assertJsonPath('code', 'shift_required');
        }

        // A return is paid out of a drawer too.
        $sale->update(['cashier_id' => $cashier->id]);
        $return = $this->post("/api/v1/transactions/{$sale->id}/sales-returns", $this->returnOf($sale))->assertCreated()->json('data.id');
        $this->post("/api/v1/sales-returns/{$return}/complete")->assertStatus(422)->assertJsonPath('code', 'shift_required');
    }

    public function test_a_second_checkout_click_sells_nothing_twice(): void
    {
        $product = $this->product(['sell_price' => 10000, 'stock' => 5]);
        $this->actingAs($this->cashierWithShift());
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 2])->assertCreated();

        $this->post('/api/v1/transactions', ['cash' => 20000])->assertCreated();
        $this->post('/api/v1/transactions', ['cash' => 20000])->assertStatus(422)->assertJsonPath('code', 'cart_empty');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_stock_sold_in_the_meantime_refuses_the_checkout_and_keeps_the_cart(): void
    {
        $product = $this->product(['title' => 'Roti', 'sell_price' => 10000, 'stock' => 5]);
        $this->actingAs($this->cashierWithShift());
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 4])->assertCreated();

        ProductOutletSetting::where('product_id', $product->id)->update(['stock' => 3]);

        $response = $this->post('/api/v1/transactions', ['cash' => 40000])->assertStatus(422)->assertJsonPath('code', 'insufficient_stock');
        $this->assertStringContainsString('Roti', $response->json('message'));
        $this->assertSame(0, Transaction::count());
        $this->assertSame(3, $product->stockAt(Outlet::default()->id));
        $this->get('/api/v1/cart')->assertJsonPath('data.items.0.qty', 4);
    }

    public function test_a_failing_gateway_keeps_the_sale_and_says_so(): void
    {
        PaymentSetting::create(['default_gateway' => 'midtrans', 'midtrans_enabled' => true, 'midtrans_server_key' => 's', 'midtrans_client_key' => 'c']);
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);
        $this->actingAs($this->cashierWithShift());
        $this->post('/api/v1/cart/items', ['product_id' => $this->product()->id, 'qty' => 1])->assertCreated();

        $this->post('/api/v1/transactions', ['payment_gateway' => 'xendit'])->assertStatus(422)->assertJsonPath('code', 'payment_gateway_unavailable');
        $this->assertSame(0, Transaction::count());

        $response = $this->post('/api/v1/transactions', ['payment_gateway' => 'midtrans'])->assertCreated()
            ->assertJsonPath('data.payment_status', 'pending')->assertJsonPath('data.payment_url', null);
        $this->assertNotEmpty($response->json('data.payment_error'));
        $this->assertSame(1, Transaction::count());
    }

    public function test_pay_later_needs_a_customer_and_a_due_date(): void
    {
        $this->actingAs($this->cashierWithShift());
        $this->post('/api/v1/cart/items', ['product_id' => $this->product(['sell_price' => 15000])->id, 'qty' => 1]);

        $this->post('/api/v1/transactions', ['pay_later' => true])->assertStatus(422)->assertJsonStructure(['errors' => ['customer_id', 'due_date']]);

        $customer = Customer::create(['name' => 'Budi', 'no_telp' => 62812, 'address' => 'Jl. Uji']);
        $this->post('/api/v1/transactions', ['pay_later' => true, 'customer_id' => $customer->id, 'due_date' => now()->addWeek()->toDateString()])
            ->assertCreated()->assertJsonPath('data.payment_status', 'unpaid')->assertJsonPath('data.receivable.total', 15000);
    }

    public function test_another_cashiers_cart_holds_sales_and_shift_are_out_of_reach(): void
    {
        $owner = $this->cashierWithShift();
        $product = $this->product();
        $sale = $this->saleOf($owner, $product);
        $this->actingAs($owner);
        $return = $this->post("/api/v1/transactions/{$sale->id}/sales-returns", $this->returnOf($sale))->assertCreated()->json('data.id');
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1]);
        $hold = $this->post('/api/v1/held-carts')->assertCreated()->json('data.hold_id');
        $item = $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 2])->json('data.items.0.id');
        $shift = CashierShift::where('user_id', $owner->id)->value('id');

        $this->actingAs($this->cashierWithShift());
        foreach ([
            ['patch', "cart/items/{$item}", ['qty' => 1]], ['delete', "cart/items/{$item}", []],
            ['post', "held-carts/{$hold}/resume", []], ['delete', "held-carts/{$hold}", []],
            ['get', "transactions/{$sale->id}", []], ['post', "transactions/{$sale->id}/sales-returns", $this->returnOf($sale)],
            ['get', "sales-returns/{$return}", []], ['post', "sales-returns/{$return}/complete", []],
            ['get', "cashier-shifts/{$shift}", []], ['post', "cashier-shifts/{$shift}/close", ['actual_cash' => 0]],
        ] as [$method, $path, $body]) {
            $this->json($method, "/api/v1/{$path}", $body)->assertStatus(404)->assertJsonPath('code', 'not_found');
        }
        $this->get('/api/v1/cart')->assertJsonCount(0, 'data.items');
        $this->get('/api/v1/held-carts')->assertJsonCount(0, 'data');
        $this->get('/api/v1/transactions')->assertJsonPath('meta.total', 0);
        $this->get('/api/v1/sales-returns')->assertJsonPath('meta.total', 0);

        $this->assertSame(2, Cart::where('cashier_id', $owner->id)->count());
        $this->assertTrue(CashierShift::find($shift)->isOpen());
    }

    public function test_another_outlets_records_are_out_of_reach(): void
    {
        $owner = $this->cashierWithShift();
        $product = $this->product(['stock' => 9]);
        $sale = $this->saleOf($owner, $product);
        $this->actingAs($owner)->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated();
        $shift = CashierShift::where('user_id', $owner->id)->firstOrFail();

        // The same cashier, now working at a branch.
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $branch->users()->attach($owner);
        $shift->update(['status' => 'closed', 'closed_at' => now()]);
        $owner->givePermissionTo('transactions-confirm-payment');
        $this->post('/api/v1/outlets/switch', ['outlet_id' => $branch->id])->assertOk();
        $this->post('/api/v1/cashier-shifts', ['opening_cash' => 0])->assertCreated();

        $this->get('/api/v1/cart')->assertOk()->assertJsonCount(0, 'data.items');
        $this->get('/api/v1/transactions')->assertJsonPath('meta.total', 0);
        $this->get("/api/v1/transactions/{$sale->id}")->assertNotFound();
        $this->get("/api/v1/documents/transactions/{$sale->invoice}/invoice")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->post("/api/v1/transactions/{$sale->id}/sales-returns", $this->returnOf($sale))->assertNotFound();
        $this->withSession(['auth.password_confirmed_at' => time()])->patch("/api/v1/transactions/{$sale->id}/confirm-payment")->assertNotFound();
        $this->get("/api/v1/cashier-shifts/{$shift->id}")->assertNotFound();
        // The stock of the first outlet cannot be sold here.
        $this->get('/api/v1/pos/products?search='.$product->barcode)->assertJsonPath('data.0.stock', 0);
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertStatus(422)->assertJsonPath('code', 'insufficient_stock');
    }

    public function test_confirming_a_payment_needs_permission_and_the_password_and_works_once(): void
    {
        $cashier = $this->cashierWithShift();
        $sale = $this->saleOf($cashier, $this->product());
        $sale->update(['payment_status' => 'pending', 'payment_method' => 'bank_transfer']);
        $url = "/api/v1/transactions/{$sale->id}/confirm-payment";
        $this->actingAs($cashier);

        $this->patch($url)->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $cashier->givePermissionTo('transactions-confirm-payment');
        $this->patch($url)->assertStatus(423)->assertJsonPath('code', 'password_confirmation_required');

        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->patch($url)->assertOk()->assertJsonPath('data.payment_status', 'paid');
        $this->patch($url)->assertStatus(422)->assertJsonPath('code', 'already_paid');
        $this->assertDatabaseHas('audit_logs', ['event' => 'transaction.payment_confirmed']);
    }

    public function test_force_closing_another_cashiers_shift_needs_the_password(): void
    {
        $shift = CashierShift::where('user_id', $this->cashierWithShift()->id)->firstOrFail();
        $supervisor = $this->cashier();
        $supervisor->givePermissionTo('cashier-shifts-force-close');
        $url = "/api/v1/cashier-shifts/{$shift->id}/close";

        $this->actingAs($supervisor)->post($url, ['actual_cash' => 0])->assertStatus(423)->assertJsonPath('code', 'password_confirmation_required');
        $this->assertTrue($shift->fresh()->isOpen());

        $this->withSession(['auth.password_confirmed_at' => time()])->post($url, ['actual_cash' => 0])
            ->assertOk()->assertJsonPath('data.status', 'force_closed');
    }

    public function test_a_held_cart_keeps_its_own_lines_and_refusals_have_a_code(): void
    {
        $product = $this->product();
        $this->actingAs($this->cashierWithShift());

        $this->post('/api/v1/held-carts')->assertStatus(422)->assertJsonPath('code', 'cart_empty');
        $this->post('/api/v1/cart/items', ['product_id' => 999999, 'qty' => 1])->assertStatus(422)->assertJsonPath('code', 'product_unavailable');

        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1]);
        $hold = $this->post('/api/v1/held-carts')->json('data.hold_id');
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 2])->assertJsonPath('data.items.0.qty', 2);
        $this->get('/api/v1/held-carts')->assertJsonPath('data.0.items_count', 1);
        $this->post("/api/v1/held-carts/{$hold}/resume")->assertStatus(422)->assertJsonPath('code', 'active_cart_exists');

        $this->delete("/api/v1/held-carts/{$hold}")->assertNoContent();
        $this->delete("/api/v1/held-carts/{$hold}")->assertNotFound();
        $this->delete('/api/v1/cart/items/'.$this->get('/api/v1/cart')->json('data.items.0.id'))->assertNoContent();
        $this->assertSame(0, Cart::count());
    }

    public function test_retail_sells_a_variant_by_its_code_and_exchanges_goods(): void
    {
        $cashier = $this->cashierWithShift();
        $sale = $this->saleOf($cashier, $this->product(['sell_price' => 10000]));
        $this->actingAs($cashier);
        $this->get("/api/v1/transactions/{$sale->id}/exchange-products?search=Baju")->assertStatus(403)->assertJsonPath('code', 'capability_unavailable');

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');
        $parent = $this->product(['title' => 'Kaos']);
        $variant = app(ProductVariantService::class)->create($parent, [
            'sku' => 'KAOS-M', 'barcode' => 'BC-KAOS-M', 'buy_price' => 1000, 'sell_price' => 50000, 'stock' => 2,
            'attributes' => [['product_attribute_id' => ProductAttribute::firstOrCreate(['name' => 'Warna'])->id, 'value' => 'Merah']],
        ]);
        $this->get('/api/v1/pos/products?search=Kaos')->assertJsonPath('data.0.has_variants', true);
        $this->post('/api/v1/cart/items', ['product_id' => $parent->id, 'qty' => 1])->assertStatus(422)->assertJsonPath('code', 'product_unavailable');

        $match = $this->get('/api/v1/pos/products/lookup?code=KAOS-M')->assertOk()->assertJsonPath('data.product_variant_id', $variant->id)->json('data');
        $line = ['product_id' => $match['product_id'], 'product_variant_id' => $match['product_variant_id']];
        $this->post('/api/v1/cart/items', [...$line, 'qty' => 3])->assertStatus(422)->assertJsonPath('code', 'insufficient_stock');
        $this->post('/api/v1/cart/items', [...$line, 'qty' => 2])->assertCreated()->assertJsonPath('data.items.0.variant_label', $match['variant_label']);
        // Tapping again passes the per-tap stock check; the checkout still refuses to oversell the variant.
        $this->post('/api/v1/cart/items', [...$line, 'qty' => 1])->assertCreated();
        $this->post('/api/v1/transactions', ['cash' => 150000])->assertStatus(422)->assertJsonPath('code', 'insufficient_stock');

        $replacement = $this->product(['title' => 'Baju Baru', 'sell_price' => 15000]);
        $this->get("/api/v1/transactions/{$sale->id}/exchange-products?search=Baju")->assertOk()->assertJsonPath('data.0.id', $replacement->id);
        $return = $this->post("/api/v1/transactions/{$sale->id}/sales-returns", [
            ...$this->returnOf($sale), 'return_type' => 'exchange', 'exchange_items' => [['product_id' => $replacement->id, 'qty' => 1]],
        ])->assertCreated()->json('data.id');
        $this->post("/api/v1/sales-returns/{$return}/complete")->assertOk()->assertJsonPath('data.extra_payment_amount', 5000);
        $this->assertSame('completed', SalesReturn::find($return)->status);
    }

    private function cashier(): User
    {
        return User::factory()->create()->givePermissionTo(self::PERMISSIONS);
    }

    private function cashierWithShift(): User
    {
        $cashier = $this->cashier();
        CashierShift::create([
            'outlet_id' => Outlet::default()->id, 'user_id' => $cashier->id, 'opened_by' => $cashier->id, 'opened_at' => now(),
            'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
        ]);

        return $cashier;
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(6), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::upper(Str::random(10)), 'sku' => 'S-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(6), 'description' => 'Uji', 'buy_price' => 1000, 'sell_price' => 10000, 'stock' => 20, ...$attributes,
        ]);
    }

    /** One unit of $product sold by $cashier over the API. */
    private function saleOf(User $cashier, Product $product): Transaction
    {
        $this->actingAs($cashier)->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated();

        return Transaction::findOrFail($this->post('/api/v1/transactions', ['cash' => 1000000])->assertCreated()->json('data.id'));
    }

    private function returnOf(Transaction $sale): array
    {
        return ['return_type' => 'refund_cash', 'items' => [
            ['transaction_detail_id' => $sale->details()->value('id'), 'qty_return' => 1, 'return_reason' => 'Tumpah', 'restock_to_inventory' => true],
        ]];
    }
}
