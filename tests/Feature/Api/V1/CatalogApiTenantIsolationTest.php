<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.4 (#147): catalog endpoints never reach another tenant's records. Switches tenants, so
 * dedicated tenants without a wrapping transaction (same reasoning as CheckoutValidationTest).
 */
class CatalogApiTenantIsolationTest extends TestCase
{
    private const ID = 900001;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('catalog-api-b');
        $this->createBareTenant('catalog-api-a');

        // Every record of tenant B has an id that does not exist in tenant A.
        app(TenantProfileAssigner::class)->assign($this->actingInTenant('catalog-api-b'), 'retail_store');
        $id = self::ID;
        (new Category(['name' => 'Asing', 'description' => 'x', 'image' => 'c.png']))->forceFill(['id' => $id])->save();
        foreach ([$id, $id + 1] as $productId) {
            (new Product(['category_id' => $id, 'barcode' => "ASING-{$productId}", 'sku' => "ASING-{$productId}", 'title' => 'Asing', 'buy_price' => 1, 'sell_price' => 2, 'stock' => 3]))
                ->forceFill(['id' => $productId])->save();
        }
        (new ProductAttribute(['name' => 'Asing']))->forceFill(['id' => $id])->save();
        (new ProductVariant(['product_id' => $id, 'sku' => 'ASING-V', 'buy_price' => 1, 'sell_price' => 2, 'stock' => 0]))->forceFill(['id' => $id])->save();
        (new ProductUnit(['product_id' => $id + 1, 'name' => 'Dus', 'conversion_factor' => 2, 'sell_price' => 3]))->forceFill(['id' => $id])->save();
        (new PricingRule($this->rule()))->forceFill(['id' => $id])->save();

        app(TenantProfileAssigner::class)->assign($this->actingInTenant('catalog-api-a'), 'retail_store');
        $permissions = [
            'categories-access', 'categories-edit', 'categories-delete', 'products-access', 'products-create', 'products-edit', 'products-delete',
            'pricing-rules-access', 'pricing-rules-update', 'pricing-rules-delete', 'price-lists-access', 'price-lists-edit',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));

        $own = Category::create(['name' => 'Sendiri', 'description' => 'x', 'image' => 'c.png']);
        $product = ['barcode' => 'X1', 'sku' => 'X1', 'title' => 'X', 'category_id' => $own->id, 'buy_price' => 1, 'sell_price' => 1, 'stock' => 1];

        foreach ([
            ['get', "categories/{$id}"], ['put', "categories/{$id}", ['name' => 'x', 'description' => 'x']], ['delete', "categories/{$id}"],
            ['get', "products/{$id}"], ['put', "products/{$id}", $product], ['delete', "products/{$id}"],
            ['get', "products/{$id}/variants"], ['delete', "products/{$id}/variants/{$id}"], ['delete', 'products/'.($id + 1)."/units/{$id}"],
            ['delete', "product-attributes/{$id}"],
            ['get', "pricing-rules/{$id}"], ['put', "pricing-rules/{$id}", $this->rule()], ['delete', "pricing-rules/{$id}"],
            ['put', 'price-lists', ['kind' => 'product', 'id' => $id, 'outlet_id' => Outlet::default()->id, 'sell_price' => 1]],
            ['put', 'price-lists', ['kind' => 'variant', 'id' => $id, 'outlet_id' => Outlet::default()->id, 'sell_price' => 1]],
        ] as $call) {
            $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [])->assertStatus(404)->assertJsonPath('code', 'not_found');
        }

        // The codes are free here, the category is not known here, and the lists are empty.
        $this->post('/api/v1/products', [...$product, 'category_id' => $id])->assertStatus(422)->assertJsonStructure(['errors' => ['category_id']]);
        foreach (['products', 'price-lists', 'pricing-rules', 'product-attributes'] as $list) {
            $this->get("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
        }

        $this->actingInTenant('catalog-api-b');
        $this->assertSame([1, 2, 1, 1, 1, 1], [Category::count(), Product::where('sell_price', 2)->count(), ProductVariant::count(), ProductUnit::count(), ProductAttribute::count(), PricingRule::count()]);
    }

    private function rule(): array
    {
        return [
            'name' => 'Asing', 'kind' => 'standard_discount', 'is_active' => true, 'priority' => 1, 'target_type' => 'all',
            'customer_scope' => 'all', 'discount_type' => 'percentage', 'discount_value' => 10,
        ];
    }
}
