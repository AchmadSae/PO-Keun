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
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Models\ProductVariantOutletSetting;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-01 (#40): barcode/SKU search at the POS and product variants/attributes.
 *
 * - SKU and variant lookup is the retail.barcode.scan capability; without it the POS search
 *   behaves exactly as before (plain barcode-only match).
 * - Once a product has at least one variant, the product itself is no longer directly
 *   sellable (excluded from the POS grid); the variant carries its own sku/barcode/price/stock.
 * - A sale deducts the variant's own ledger (retail_product_variant_stock_mutations), never
 *   the parent product's.
 */
class ProductVariantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'transactions-access', 'cashier-shifts-access', 'products-access', 'products-create', 'products-edit', 'products-delete'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_a_variant_is_found_by_its_own_barcode_and_sold_through_checkout(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $product = $this->product();
        $variant = $this->variant($product, 'Merah', 'L', sellPrice: 25000, stock: 10);

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        $response = $this->actingAs($cashier)->postJson(route('transactions.searchProduct'), [
            'barcode' => $variant->barcode,
        ])->assertOk();

        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.product_variant_id', $variant->id);
        $response->assertJsonPath('data.product_id', $product->id);
        $response->assertJsonPath('data.variant_label', 'Merah / L');

        $this->actingAs($cashier)->post(route('transactions.addToCart'), [
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'qty' => 2,
        ])->assertRedirect();

        $cart = Cart::where('cashier_id', $cashier->id)->sole();
        $this->assertSame($variant->id, $cart->product_variant_id);
        $this->assertSame(50000, $cart->price);

        $checkout = $this->actingAs($cashier)->post(route('transactions.store'), [
            'customer_id' => null,
            'discount' => 0,
            'grand_total' => 50000,
            'cash' => 50000,
            'change' => 0,
        ]);

        $transaction = Transaction::latest('id')->first();
        $checkout->assertRedirect(route('transactions.print', $transaction->invoice));

        $detail = $transaction->details()->sole();
        $this->assertSame($variant->id, $detail->product_variant_id);
        $this->assertSame('Merah / L', $detail->variant_label);
        $this->assertSame($variant->sku, $detail->product_sku);
        $this->assertSame($variant->barcode, $detail->product_barcode);
        $this->assertSame(50000, (int) $detail->price);

        // The variant's own ledger moved; the parent product's did not (it is a container now).
        $this->assertSame(8, $variant->fresh()->stock);
        $setting = ProductVariantOutletSetting::where('product_variant_id', $variant->id)->sole();
        $this->assertSame(8, $setting->stock);
        $this->assertDatabaseHas('retail_product_variant_stock_mutations', [
            'product_variant_id' => $variant->id,
            'mutation_type' => 'out',
            'qty' => 2,
            'reference_type' => 'sale',
        ]);
        $this->assertSame(0, $product->fresh()->stock, "The parent product's own stock is not touched by a variant sale.");
    }

    public function test_sku_and_variant_lookup_are_denied_without_the_capability(): void
    {
        // Default test tenant profile is fnb; retail.barcode.scan is not enabled.
        $product = Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'BRCD-'.Str::upper(Str::random(8)),
            'sku' => 'SKU-'.Str::upper(Str::random(8)),
            'title' => 'Produk Biasa',
            'description' => 'Produk tanpa varian.',
            'buy_price' => 5000,
            'sell_price' => 8000,
            'stock' => 3,
        ]);

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        // Plain barcode match still works exactly as before.
        $this->actingAs($cashier)->postJson(route('transactions.searchProduct'), [
            'barcode' => $product->barcode,
        ])->assertJsonPath('success', true)->assertJsonPath('data.id', $product->id);

        // SKU match does not, without the capability (backward compatible with pre-P5-01 behaviour).
        $this->actingAs($cashier)->postJson(route('transactions.searchProduct'), [
            'barcode' => $product->sku,
        ])->assertJsonPath('success', false);
    }

    public function test_a_product_with_variants_is_excluded_from_the_pos_grid(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $plain = Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PLAIN-'.Str::upper(Str::random(8)),
            'sku' => 'PLAIN-'.Str::upper(Str::random(8)),
            'title' => 'Produk Polos',
            'description' => 'Tanpa varian.',
            'buy_price' => 5000,
            'sell_price' => 8000,
            'stock' => 3,
        ]);

        $withVariants = $this->product();
        $this->variant($withVariants, 'Hitam', 'M');

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        $response = $this->actingAs($cashier)->get(route('transactions.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Transactions/Index')
            ->where('products', function ($products) use ($plain, $withVariants) {
                $ids = collect($products)->pluck('id')->all();

                return in_array($plain->id, $ids, true) && ! in_array($withVariants->id, $ids, true);
            }));
    }

    public function test_two_variants_cannot_share_the_same_attribute_combination(): void
    {
        $product = $this->product();
        $this->variant($product, 'Merah', 'L');

        $this->expectException(ValidationException::class);
        $this->variant($product, 'Merah', 'L');
    }

    public function test_sku_must_be_unique_across_products_and_variants(): void
    {
        $taken = Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'TAKEN-'.Str::upper(Str::random(8)),
            'sku' => 'SHARED-SKU',
            'title' => 'Produk Lain',
            'description' => 'Sudah pakai SKU ini.',
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => 1,
        ]);

        $product = $this->product();
        $attribute = ProductAttribute::create(['name' => 'Warna']);

        $this->expectException(ValidationException::class);
        app(ProductVariantService::class)->create($product, [
            'sku' => $taken->sku,
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => 1,
            'attributes' => [['product_attribute_id' => $attribute->id, 'value' => 'Hijau']],
        ]);
    }

    public function test_variant_management_routes_need_the_capability(): void
    {
        // Default test tenant profile is fnb; retail.variant.manage is not enabled.
        $product = $this->product();

        $this->actingAs($this->userWith(['products-access']))
            ->getJson(route('products.variants.index', $product))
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

    private function product(): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PARENT-'.Str::upper(Str::random(10)),
            'sku' => 'PARENT-'.Str::upper(Str::random(10)),
            'title' => 'Kaos Polos',
            'description' => 'Kaos dengan beberapa varian.',
            'buy_price' => 30000,
            'sell_price' => 50000,
            'stock' => 0,
        ]);
    }

    private function variant(Product $product, string $color, string $size, int $sellPrice = 50000, int $stock = 10): ProductVariant
    {
        $colorAttribute = ProductAttribute::firstOrCreate(['name' => 'Warna']);
        $sizeAttribute = ProductAttribute::firstOrCreate(['name' => 'Ukuran']);

        $variant = app(ProductVariantService::class)->create($product, [
            'sku' => 'VAR-'.Str::upper(Str::random(10)),
            'barcode' => 'VARBC-'.Str::upper(Str::random(10)),
            'buy_price' => 30000,
            'sell_price' => $sellPrice,
            'stock' => $stock,
            'attributes' => [
                ['product_attribute_id' => $colorAttribute->id, 'value' => $color],
                ['product_attribute_id' => $sizeAttribute->id, 'value' => $size],
            ],
        ]);

        return $variant->fresh(['values.attribute']);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }
}
