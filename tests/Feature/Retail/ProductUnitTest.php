<?php

namespace Tests\Feature\Retail;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Services\ProductUnitService;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-02 (#41): optional alternate selling units for a product (e.g. "Dus" = 12 "Pcs").
 *
 * - A unit does not carry its own stock: a sale still deducts the SAME product's base-unit
 *   stock, scaled by the unit's conversion factor.
 * - A unit's own sell price is used, not the base price times the factor.
 * - Only a product without variants may carry a unit (P5-01: a product with variants is not
 *   directly sellable at all).
 */
class ProductUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'transactions-access', 'cashier-shifts-access', 'products-access', 'products-create', 'products-edit', 'products-delete'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_a_product_with_a_unit_is_sold_at_the_units_price_and_deducts_scaled_base_stock(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $product = $this->product(stock: 24);
        $unit = $this->unit($product, 'Dus', conversionFactor: 12, sellPrice: 100000);

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        $this->actingAs($cashier)->post(route('transactions.addToCart'), [
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'qty' => 1,
        ])->assertRedirect();

        $cart = Cart::where('cashier_id', $cashier->id)->sole();
        $this->assertSame($unit->id, $cart->product_unit_id);
        $this->assertSame(100000, $cart->price);

        $checkout = $this->actingAs($cashier)->post(route('transactions.store'), [
            'customer_id' => null,
            'discount' => 0,
            'grand_total' => 100000,
            'cash' => 100000,
            'change' => 0,
        ]);

        $transaction = Transaction::latest('id')->first();
        $checkout->assertRedirect(route('transactions.print', $transaction->invoice));

        $detail = $transaction->details()->sole();
        $this->assertSame($unit->id, $detail->product_unit_id);
        $this->assertSame('Dus', $detail->unit_label);
        $this->assertSame(100000, (int) $detail->price);

        // Qty sold is 1 "Dus", but base-unit stock drops by the conversion factor (12).
        $this->assertSame(12, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_mutations', [
            'product_id' => $product->id,
            'mutation_type' => 'out',
            'qty' => 12,
            'reference_type' => 'sale',
        ]);
    }

    public function test_a_unit_is_found_by_its_own_barcode(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $product = $this->product(stock: 24);
        $unit = $this->unit($product, 'Dus', conversionFactor: 12, sellPrice: 100000);

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        $response = $this->actingAs($cashier)->postJson(route('transactions.searchProduct'), [
            'barcode' => $unit->barcode,
        ])->assertOk();

        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.product_unit_id', $unit->id);
        $response->assertJsonPath('data.product_id', $product->id);
        $response->assertJsonPath('data.unit_label', 'Dus');
    }

    public function test_a_product_with_variants_cannot_be_given_a_unit(): void
    {
        $product = $this->product();
        $attribute = ProductAttribute::create(['name' => 'Warna']);
        app(ProductVariantService::class)->create($product, [
            'sku' => 'VAR-'.Str::upper(Str::random(8)),
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => 1,
            'attributes' => [['product_attribute_id' => $attribute->id, 'value' => 'Merah']],
        ]);

        $this->expectException(ValidationException::class);
        app(ProductUnitService::class)->create($product, [
            'name' => 'Dus',
            'conversion_factor' => 12,
            'sell_price' => 100000,
        ]);
    }

    public function test_unit_management_routes_need_the_capability(): void
    {
        // Default test tenant profile is fnb; retail.uom.manage is not enabled.
        $product = $this->product();

        $this->actingAs($this->userWith(['products-access']))
            ->getJson(route('products.units.index', $product))
            ->assertForbidden();
    }

    private function openShift(User $user, Outlet $outlet): CashierShift
    {
        return CashierShift::create([
            'user_id' => $user->id,
            'outlet_id' => $outlet->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'Retail'], ['description' => 'Kategori retail', 'image' => 'category.png']);
    }

    private function product(int $stock = 0): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PARENT-'.Str::upper(Str::random(10)),
            'sku' => 'PARENT-'.Str::upper(Str::random(10)),
            'title' => 'Minyak Goreng',
            'description' => 'Produk dengan satuan jual lain.',
            'buy_price' => 5000,
            'sell_price' => 9000,
            'stock' => $stock,
        ]);
    }

    private function unit(Product $product, string $name, int $conversionFactor, int $sellPrice): ProductUnit
    {
        return app(ProductUnitService::class)->create($product, [
            'name' => $name,
            'conversion_factor' => $conversionFactor,
            'sell_price' => $sellPrice,
            'barcode' => 'UNITBC-'.Str::upper(Str::random(10)),
        ]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }
}
