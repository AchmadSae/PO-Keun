<?php

namespace Tests\Feature\Core\Catalog;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductVariantOutletSetting;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-02 (#41): a per-outlet price list across every product and variant. The underlying
 * override (ProductOutletSetting.sell_price / its variant equivalent, both pre-existing since
 * P3-02/P5-01) is unchanged; this is the first UI to see and edit it across outlets at once.
 */
class PriceListTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'price-lists-access', 'price-lists-edit'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_a_product_with_variants_shows_a_row_per_variant_instead_of_the_product(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $plain = $this->product('Produk Polos');
        $withVariant = $this->product('Kaos');
        $attribute = ProductAttribute::create(['name' => 'Warna']);
        $variant = app(ProductVariantService::class)->create($withVariant, [
            'sku' => 'VAR-'.Str::upper(Str::random(8)),
            'buy_price' => 1000,
            'sell_price' => 15000,
            'stock' => 5,
            'attributes' => [['product_attribute_id' => $attribute->id, 'value' => 'Merah']],
        ]);

        $user = $this->userWith(['price-lists-access']);

        $this->actingAs($user)->get(route('price-lists.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/PriceLists/Index')
                ->where('rows', function ($rows) use ($plain, $withVariant, $variant) {
                    // Product ids and variant ids come from different tables; match on (kind, id)
                    // together, since a plain product's id can collide with an unrelated variant's.
                    $rows = collect($rows);
                    $plainRow = $rows->first(fn ($r) => $r['kind'] === 'product' && $r['id'] === $plain->id);
                    $variantRow = $rows->first(fn ($r) => $r['kind'] === 'variant' && $r['id'] === $variant->id);
                    $noParentRow = $rows->filter(fn ($r) => $r['kind'] === 'product' && $r['id'] === $withVariant->id)->isEmpty();

                    return $plainRow !== null && $variantRow !== null && $noParentRow;
                }));
    }

    public function test_updating_a_products_price_creates_an_outlet_override(): void
    {
        $product = $this->product('Produk Polos');
        $outlet = Outlet::default();

        $this->actingAs($this->userWith(['price-lists-access', 'price-lists-edit']))
            ->put(route('price-lists.update'), [
                'kind' => 'product',
                'id' => $product->id,
                'outlet_id' => $outlet->id,
                'sell_price' => 12345,
            ])->assertRedirect();

        $setting = ProductOutletSetting::where('product_id', $product->id)->where('outlet_id', $outlet->id)->sole();
        $this->assertSame(12345, $setting->sell_price);
        $this->assertSame(12345, $product->fresh()->priceAt($outlet->id));
    }

    public function test_updating_a_variants_price_uses_its_own_outlet_setting(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $product = $this->product('Kaos');
        $attribute = ProductAttribute::create(['name' => 'Warna']);
        $variant = app(ProductVariantService::class)->create($product, [
            'sku' => 'VAR-'.Str::upper(Str::random(8)),
            'buy_price' => 1000,
            'sell_price' => 15000,
            'stock' => 5,
            'attributes' => [['product_attribute_id' => $attribute->id, 'value' => 'Merah']],
        ]);
        $outlet = Outlet::default();

        $this->actingAs($this->userWith(['price-lists-access', 'price-lists-edit']))
            ->put(route('price-lists.update'), [
                'kind' => 'variant',
                'id' => $variant->id,
                'outlet_id' => $outlet->id,
                'sell_price' => 54321,
            ])->assertRedirect();

        $setting = ProductVariantOutletSetting::where('product_variant_id', $variant->id)->where('outlet_id', $outlet->id)->sole();
        $this->assertSame(54321, $setting->sell_price);
    }

    public function test_price_list_routes_need_the_permission(): void
    {
        $this->actingAs($this->userWith([]))
            ->get(route('price-lists.index'))
            ->assertForbidden();
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'Retail'], ['description' => 'Kategori retail', 'image' => 'category.png']);
    }

    private function product(string $title): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PRC-'.Str::upper(Str::random(10)),
            'sku' => 'PRC-'.Str::upper(Str::random(10)),
            'title' => $title,
            'description' => 'Produk untuk tes daftar harga.',
            'buy_price' => 5000,
            'sell_price' => 9000,
            'stock' => 0,
        ]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }
}
