<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P3-12 (#68): a cashier can only remove lines from their own cart.
 */
class CartOwnershipTest extends TestCase
{
    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->outlet = Outlet::default();
    }

    public function test_a_cashier_cannot_remove_another_cashiers_cart_line(): void
    {
        $owner = $this->cashierWithShift();
        $other = $this->cashierWithShift();
        $cart = $this->cartFor($owner);

        $this->actingAs($other)
            ->delete(route('transactions.destroyCart', $cart->id))
            ->assertNotFound();

        $this->assertTrue(Cart::withoutOutletScope()->whereKey($cart->id)->exists());
    }

    public function test_a_cashier_removes_their_own_cart_line(): void
    {
        $owner = $this->cashierWithShift();
        $cart = $this->cartFor($owner);

        $this->actingAs($owner)
            ->from(route('transactions.index'))
            ->delete(route('transactions.destroyCart', $cart->id))
            ->assertRedirect(route('transactions.index'));

        $this->assertFalse(Cart::withoutOutletScope()->whereKey($cart->id)->exists());
    }

    public function test_a_missing_cart_line_is_not_found(): void
    {
        $owner = $this->cashierWithShift();

        $this->actingAs($owner)
            ->delete(route('transactions.destroyCart', 999999))
            ->assertNotFound();
    }

    private function cashierWithShift(): User
    {
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open']);
        $this->outlet->users()->attach($cashier->id);

        CashierShift::create([
            'outlet_id' => $this->outlet->id,
            'user_id' => $cashier->id,
            'opened_by' => $cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);

        return $cashier;
    }

    private function cartFor(User $cashier): Cart
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);
        $product = Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => 60000,
            'stock' => 50,
        ]);

        return Cart::create([
            'outlet_id' => $this->outlet->id,
            'cashier_id' => $cashier->id,
            'product_id' => $product->id,
            'qty' => 1,
            'price' => 60000,
        ]);
    }
}
