<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P3-11 (#67): the cart price is computed by the server from the outlet price. A
 * sell_price sent by the client is ignored.
 */
class CartPriceIntegrityTest extends TestCase
{
    private Outlet $outlet;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->outlet = Outlet::default();
        $this->cashier = User::factory()->create();
        $this->cashier->givePermissionTo(['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open']);
        $this->outlet->users()->attach($this->cashier->id);

        CashierShift::create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $this->cashier->id,
            'opened_by' => $this->cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
    }

    public function test_a_forged_sell_price_is_ignored_and_the_product_price_is_stored(): void
    {
        $product = $this->product(sellPrice: 60000);

        $this->actingAs($this->cashier)
            ->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 2, 'sell_price' => 1])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $cart = Cart::withoutOutletScope()->sole();
        $this->assertSame(120000, (int) $cart->price);
        $this->assertSame(2, (int) $cart->qty);
    }

    public function test_the_outlet_price_override_is_used(): void
    {
        $product = $this->product(sellPrice: 60000);
        ProductOutletSetting::query()
            ->where('product_id', $product->id)
            ->where('outlet_id', $this->outlet->id)
            ->update(['sell_price' => 55000]);

        $this->actingAs($this->cashier)
            ->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 3, 'sell_price' => 999999])
            ->assertSessionMissing('error');

        $this->assertSame(165000, (int) Cart::withoutOutletScope()->sole()->price);
    }

    public function test_a_missing_or_invalid_quantity_is_rejected(): void
    {
        $product = $this->product(sellPrice: 60000);

        $this->actingAs($this->cashier)
            ->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 0])
            ->assertSessionHasErrors('qty');
        $this->actingAs($this->cashier)
            ->post(route('transactions.addToCart'), ['qty' => 1])
            ->assertSessionHasErrors('product_id');

        $this->assertSame(0, Cart::withoutOutletScope()->count());
    }

    private function product(int $sellPrice): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => $sellPrice,
            'stock' => 50,
        ]);
    }
}
