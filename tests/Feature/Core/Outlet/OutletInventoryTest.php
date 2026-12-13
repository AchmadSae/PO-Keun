<?php

namespace Tests\Feature\Core\Outlet;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Catalog\Services\PricingService;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P3-02 part 3 (ADR-0004): stock and selling price are per outlet. Every stock movement
 * changes one outlet's row in product_outlet_settings and writes a ledger row for that
 * outlet; products.stock stays the total over outlets.
 */
class OutletInventoryTest extends TestCase
{
    private Outlet $default;

    private Outlet $branch;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'transactions-access', 'cashier-shifts-access', 'cashier-shifts-open',
            'stock-opnames-access', 'stock-opnames-create', 'stock-opnames-finalize',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->default = Outlet::default();
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
    }

    public function test_a_new_product_holds_its_opening_stock_at_the_default_outlet(): void
    {
        $product = $this->product(stock: 50);

        $this->assertSame(50, $product->stockAt($this->default->id));
        $this->assertSame(0, $product->stockAt($this->branch->id));
        $this->assertStockIsTheSumOverOutlets($product);
    }

    public function test_a_sale_takes_stock_from_the_outlet_of_the_shift_only(): void
    {
        $product = $this->product(stock: 50);
        $this->stockAt($product, $this->branch, 10);
        $cashier = $this->cashierAt($this->branch);

        $this->openShift($cashier, $this->branch);
        Cart::create(['outlet_id' => $this->branch->id, 'cashier_id' => $cashier->id, 'product_id' => $product->id, 'qty' => 2, 'price' => $product->sell_price * 2]);
        $this->actingAs($cashier)->post(route('transactions.store'), ['cash' => 500000, 'discount' => 0])
            ->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(8, $product->stockAt($this->branch->id));
        $this->assertSame(50, $product->stockAt($this->default->id));
        $this->assertSame(58, (int) $product->stock);
        $this->assertStockIsTheSumOverOutlets($product);

        $sale = StockMutation::withoutOutletScope()->where('product_id', $product->id)->where('reference_type', 'sale')->sole();
        $this->assertSame($this->branch->id, $sale->outlet_id);
        $this->assertSame([10, 8], [(int) $sale->stock_before, (int) $sale->stock_after]);
    }

    public function test_the_pos_grid_shows_the_outlet_stock_and_price_and_hides_what_the_outlet_does_not_sell(): void
    {
        $sold = $this->product(stock: 50, title: 'Dijual');
        $this->stockAt($sold, $this->branch, 7, price: 55000);
        $unavailable = $this->product(stock: 50, title: 'Tidak dijual');
        $this->stockAt($unavailable, $this->branch, 5, available: false);
        $this->product(stock: 50, title: 'Tidak ada di cabang');

        $cashier = $this->cashierAt($this->branch);
        $this->openShift($cashier, $this->branch);

        $this->actingAs($cashier)->get(route('transactions.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('products', 1)
                ->where('products.0.id', $sold->id)
                ->where('products.0.stock', 7)
                ->where('products.0.sell_price', 55000));
    }

    public function test_add_to_cart_checks_availability_and_stock_at_the_outlet(): void
    {
        $product = $this->product(stock: 50);
        $this->stockAt($product, $this->branch, 1, price: 55000);
        $hidden = $this->product(stock: 50);
        $this->stockAt($hidden, $this->branch, 5, available: false);
        $cashier = $this->cashierAt($this->branch);
        $this->openShift($cashier, $this->branch);

        $this->actingAs($cashier)->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 2, 'sell_price' => 55000])
            ->assertSessionHas('error');
        $this->actingAs($cashier)->post(route('transactions.addToCart'), ['product_id' => $hidden->id, 'qty' => 1, 'sell_price' => 60000])
            ->assertSessionHas('error');
        $this->assertSame(0, Cart::withoutOutletScope()->count());

        $this->actingAs($cashier)->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 1, 'sell_price' => 55000])
            ->assertSessionMissing('error');
        $this->assertSame($this->branch->id, Cart::withoutOutletScope()->sole()->outlet_id);
    }

    public function test_a_stock_opname_counts_and_adjusts_the_stock_of_its_outlet(): void
    {
        $product = $this->product(stock: 50);
        $this->stockAt($product, $this->branch, 10);
        $user = $this->userAt($this->branch, ['stock-opnames-access', 'stock-opnames-create', 'stock-opnames-finalize']);

        $session = [ResolveCurrentOutlet::SESSION_KEY => $this->branch->id];
        $this->actingAs($user)->withSession($session)->post(route('stock-opnames.store'), ['notes' => 'Opname cabang']);
        $opname = StockOpname::withoutOutletScope()->sole();
        $this->assertSame($this->branch->id, $opname->outlet_id);

        $this->actingAs($user)->withSession($session)->post(route('stock-opnames.items.store', $opname), ['product_id' => $product->id]);
        $item = $opname->items()->sole();
        $this->assertSame(10, (int) $item->system_stock);

        $this->actingAs($user)->withSession($session)->patch(route('stock-opnames.items.update', [$opname, $item]), ['physical_stock' => 4, 'adjustment_reason' => 'Rusak']);
        $this->actingAs($user)->withSession($session)->post(route('stock-opnames.finalize', $opname))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(4, $product->stockAt($this->branch->id));
        $this->assertSame(50, $product->stockAt($this->default->id));
        $this->assertStockIsTheSumOverOutlets($product);
        $this->assertSame($this->branch->id, StockMutation::withoutOutletScope()->where('reference_type', 'stock_opname')->sole()->outlet_id);
    }

    public function test_goods_receiving_and_supplier_returns_move_stock_at_their_outlet(): void
    {
        $product = $this->product(stock: 50);
        $supplier = Supplier::create(['name' => 'Pemasok', 'phone' => '0811', 'address' => 'Jl. Uji']);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'document_number' => 'PO-'.Str::random(6), 'status' => 'ordered']);
        $receiving = GoodsReceiving::create(['outlet_id' => $this->branch->id, 'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'document_number' => 'GR-'.Str::random(6)]);
        $return = SupplierReturn::create(['outlet_id' => $this->branch->id, 'supplier_id' => $supplier->id, 'goods_receiving_id' => $receiving->id, 'document_number' => 'SR-'.Str::random(6)]);

        $service = app(StockMutationService::class);
        $service->recordPurchaseInbound($product, $receiving, 12, null);
        $service->recordSupplierReturnOut($product, $return, 3, null);

        $product->refresh();
        $this->assertSame(9, $product->stockAt($this->branch->id));
        $this->assertSame(50, $product->stockAt($this->default->id));
        $this->assertSame(59, (int) $product->stock);
        $this->assertStockIsTheSumOverOutlets($product);
        $this->assertEqualsCanonicalizing(
            [$this->branch->id, $this->branch->id],
            StockMutation::withoutOutletScope()->where('product_id', $product->id)->pluck('outlet_id')->all(),
        );
    }

    public function test_a_pricing_rule_limited_to_an_outlet_only_applies_there(): void
    {
        $product = $this->product(stock: 50);
        PricingRule::create([
            'name' => 'Promo cabang',
            'is_active' => true,
            'priority' => 200,
            'target_type' => 'product',
            'product_id' => $product->id,
            'outlet_id' => $this->branch->id,
            'customer_scope' => 'all',
            'discount_type' => 'fixed_amount',
            'discount_value' => 10000,
        ]);

        $outlet = app(CurrentOutlet::class);

        $outlet->set($this->branch->id);
        $this->assertSame(50000, app(PricingService::class)->calculateProductPrice($product)['effective_unit_price']);

        $outlet->set($this->default->id);
        $this->assertSame(60000, app(PricingService::class)->calculateProductPrice($product)['effective_unit_price']);

        $outlet->forget();
    }

    public function test_the_outlet_price_override_is_the_base_price_at_that_outlet(): void
    {
        $product = $this->product(stock: 50);
        $this->stockAt($product, $this->branch, 5, price: 45000);
        $outlet = app(CurrentOutlet::class);

        $outlet->set($this->branch->id);
        $this->assertSame(45000, app(PricingService::class)->calculateProductPrice($product)['base_unit_price']);

        $outlet->set($this->default->id);
        $this->assertSame(60000, app(PricingService::class)->calculateProductPrice($product)['base_unit_price']);

        $outlet->forget();
    }

    public function test_low_stock_notifications_use_the_stock_of_the_current_outlet(): void
    {
        $emptyHere = $this->product(stock: 50, title: 'Habis di cabang');
        $this->stockAt($emptyHere, $this->branch, 0);
        $stocked = $this->product(stock: 0, title: 'Ada di cabang');
        $this->stockAt($stocked, $this->branch, 4);
        $cashier = $this->cashierAt($this->branch);
        $this->openShift($cashier, $this->branch);

        $this->actingAs($cashier)->get(route('transactions.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('lowStockNotifications', 1)
                ->where('lowStockNotifications.0.id', $emptyHere->id)
                ->where('lowStockNotifications.0.stock', 0));
    }

    private function assertStockIsTheSumOverOutlets(Product $product): void
    {
        $this->assertSame(
            (int) DB::table('products')->where('id', $product->id)->value('stock'),
            (int) ProductOutletSetting::query()->where('product_id', $product->id)->sum('stock'),
        );
    }

    /** Puts $qty at $outlet the way a receiving would, keeping products.stock the total. */
    private function stockAt(Product $product, Outlet $outlet, int $qty, ?int $price = null, bool $available = true): void
    {
        ProductOutletSetting::query()->updateOrCreate(
            ['product_id' => $product->id, 'outlet_id' => $outlet->id],
            ['stock' => $qty, 'sell_price' => $price, 'available' => $available],
        );
        Product::query()->whereKey($product->id)->increment('stock', $qty);
    }

    private function userAt(Outlet $outlet, array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $outlet->users()->attach($user->id);

        return $user;
    }

    private function cashierAt(Outlet $outlet): User
    {
        return $this->userAt($outlet, ['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open']);
    }

    private function openShift(User $cashier, Outlet $outlet): void
    {
        CashierShift::create([
            'outlet_id' => $outlet->id,
            'user_id' => $cashier->id,
            'opened_by' => $cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
    }

    private function product(int $stock, string $title = 'Produk'): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => $title.' '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => 60000,
            'stock' => $stock,
        ]);
    }
}
