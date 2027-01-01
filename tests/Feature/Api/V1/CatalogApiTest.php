<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\ProductService;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.4 (#147): categories, products, variants, units, price lists and pricing rules over /api/v1. */
class CatalogApiTest extends TestCase
{
    private const PERMISSIONS = [
        'dashboard-access',
        'categories-access', 'categories-create', 'categories-edit', 'categories-delete',
        'products-access', 'products-create', 'products-edit', 'products-delete',
        'pricing-rules-access', 'pricing-rules-create', 'pricing-rules-update', 'pricing-rules-delete',
        'price-lists-access', 'price-lists-edit',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    public function test_a_category_is_created_changed_listed_and_deleted(): void
    {
        $this->signIn();

        $id = $this->post('/api/v1/categories', ['name' => 'Minuman dingin', 'description' => 'Es', 'image' => UploadedFile::fake()->image('a.png')])
            ->assertCreated()->assertJsonPath('data.name', 'Minuman dingin')->json('data.id');
        $old = Category::findOrFail($id)->getRawOriginal('image');
        Storage::disk('public')->assertExists("category/{$old}");

        // A multipart change is a POST with _method=PUT; the replaced file is removed.
        $this->post("/api/v1/categories/{$id}", ['_method' => 'PUT', 'name' => 'Minuman', 'description' => 'Es', 'image' => UploadedFile::fake()->image('b.png')])
            ->assertOk()->assertJsonPath('data.name', 'Minuman');
        Storage::disk('public')->assertMissing("category/{$old}");

        $this->put("/api/v1/categories/{$id}", ['name' => 'Minuman segar', 'description' => 'Es'])->assertOk();
        $new = Category::findOrFail($id)->getRawOriginal('image');
        Storage::disk('public')->assertExists("category/{$new}");

        $this->get('/api/v1/categories?search=segar')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->delete("/api/v1/categories/{$id}")->assertNoContent();
        Storage::disk('public')->assertMissing("category/{$new}");
        $this->get("/api/v1/categories/{$id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_a_category_in_use_cannot_be_deleted_and_keeps_its_image(): void
    {
        $this->signIn();
        $product = $this->product();
        Storage::disk('public')->put('category/c.png', 'x');

        $this->delete("/api/v1/categories/{$product->category_id}")->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['category']]);
        $this->assertTrue(Category::whereKey($product->category_id)->exists());
        Storage::disk('public')->assertExists('category/c.png');

        // The dashboard used to answer 500 here.
        $this->from('/dashboard/categories')->delete("/dashboard/categories/{$product->category_id}")
            ->assertRedirect('/dashboard/categories')->assertSessionHas('error');
    }

    public function test_a_product_is_managed_with_stock_ledger_and_audit_trail(): void
    {
        $user = $this->signIn();
        $category = $this->category();

        $id = $this->post('/api/v1/products', [...$this->productData($category), 'stock' => 7, 'image' => UploadedFile::fake()->image('p.png')])
            ->assertCreated()->assertJsonPath('data.stock', 7)->assertJsonPath('data.total_stock', 7)->assertJsonPath('data.category.id', $category->id)->json('data.id');
        $image = Product::findOrFail($id)->getRawOriginal('image');
        Storage::disk('public')->assertExists("products/{$image}");
        $this->assertEquals(['qty' => 7, 'created_by' => $user->id], StockMutation::where('product_id', $id)->sole()->only(['qty', 'created_by']));

        // Stock is not changed here, and a missing image keeps the old one.
        $this->put("/api/v1/products/{$id}", [...$this->productData($category, 'Teh manis'), 'sell_price' => 6000, 'stock' => 999])
            ->assertOk()->assertJsonPath('data.title', 'Teh manis')->assertJsonPath('data.sell_price', 6000)->assertJsonPath('data.stock', 7);
        Storage::disk('public')->assertExists("products/{$image}");

        $this->delete("/api/v1/products/{$id}")->assertNoContent();
        Storage::disk('public')->assertMissing("products/{$image}");
        $this->assertSame(
            ['product.created', 'product.updated', 'product.price_updated', 'product.deleted'],
            AuditLog::where('module', 'products')->orderBy('id')->pluck('event')->all()
        );
    }

    public function test_image_and_description_are_optional_here_and_on_the_dashboard(): void
    {
        $this->signIn();
        $category = $this->category();

        $this->post('/api/v1/products', [...$this->productData($category), 'stock' => 0])->assertCreated()
            ->assertJsonPath('data.image', null)->assertJsonPath('data.description', null);

        $data = [...$this->productData($category, 'Dari form lama'), 'stock' => 0, 'image' => '', 'description' => ''];
        $this->post('/dashboard/products', $data)->assertRedirect('/dashboard/products')->assertSessionHasNoErrors();
        $product = Product::where('title', 'Dari form lama')->firstOrFail();
        $this->assertNull($product->image);

        $this->put("/dashboard/products/{$product->id}", $data)->assertRedirect('/dashboard/products')->assertSessionHasNoErrors();
        $this->delete("/dashboard/products/{$product->id}")->assertSessionMissing('error');
        $this->assertNull($product->fresh());
    }

    public function test_invalid_products_are_refused(): void
    {
        $this->signIn();
        $existing = $this->product();
        $valid = [...$this->productData($this->category()), 'stock' => 1];

        foreach ([
            ['barcode', $existing->barcode],
            ['sku', $existing->sku],
            ['category_id', 999999],
            ['sell_price', 'gratis'],
            ['buy_price', -1],
            ['stock', -1],
            ['image', UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')],
            ['image', UploadedFile::fake()->image('besar.png')->size(2049)],
        ] as [$field, $value]) {
            $this->post('/api/v1/products', [...$valid, $field => $value])->assertStatus(422)
                ->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => [$field]]);
        }

        $this->assertSame(1, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        // Its own codes are not a duplicate.
        $this->put("/api/v1/products/{$existing->id}", [...$this->productData($this->category()), 'barcode' => $existing->barcode, 'sku' => $existing->sku])->assertOk();
    }

    public function test_a_failed_save_leaves_no_image_behind(): void
    {
        $this->signIn();
        $existing = $this->product();

        try {
            // Past validation, as in a race on the same barcode.
            app(ProductService::class)->create([...$this->productData($this->category()), 'barcode' => $existing->barcode, 'stock' => 1], UploadedFile::fake()->image('p.png'), null);
            $this->fail('A duplicate barcode must not be saved.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        }
    }

    public function test_a_product_in_use_cannot_be_deleted(): void
    {
        $user = $this->signIn();
        $product = $this->product();
        Cart::create(['cashier_id' => $user->id, 'product_id' => $product->id, 'qty' => 1, 'price' => 5000]);

        $this->delete("/api/v1/products/{$product->id}")->assertStatus(422)->assertJsonStructure(['errors' => ['product']]);
        $this->assertNotNull($product->fresh());
        $this->assertSame(0, AuditLog::where('event', 'product.deleted')->count());
    }

    public function test_products_are_searched_filtered_and_paginated(): void
    {
        $this->signIn();
        $drinks = $this->category('Minuman');
        $tea = $this->product('Teh tarik', $drinks);
        $this->product('Kopi', $drinks);
        $this->product('Roti');

        foreach (['tarik', $tea->sku, $tea->barcode] as $search) {
            $this->get('/api/v1/products?search='.$search)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $tea->id);
        }
        $this->get("/api/v1/products?category_id={$drinks->id}&per_page=1")->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.per_page', 1)->assertJsonCount(1, 'data');
        $this->get('/api/v1/products?per_page=101')->assertStatus(422)->assertJsonStructure(['errors' => ['per_page']]);
    }

    public function test_stock_and_prices_are_those_of_the_users_outlets(): void
    {
        $other = Outlet::create(['code' => 'OUT-2', 'name' => 'Cabang', 'active' => true]);
        $product = $this->product(stock: 5);
        $product->outletSettings()->create(['outlet_id' => $other->id, 'stock' => 20, 'sell_price' => 9999]);
        $product->forceFill(['stock' => 25])->save();

        // Without an assignment: the default outlet only.
        $this->signIn();
        $default = Outlet::default()->id;
        $this->get("/api/v1/products/{$product->id}")->assertOk()
            ->assertJsonPath('data.stock', 5)->assertJsonPath('data.total_stock', 25)->assertJsonPath('data.outlet_sell_price', 5000);

        $this->assertSame([['outlet_id' => $default, 'sell_price' => 5000]], $this->get('/api/v1/price-lists')->assertOk()->json('data.0.prices'));
        $this->get("/api/v1/price-lists?outlet_id={$other->id}")->assertStatus(422)->assertJsonStructure(['errors' => ['outlet_id']]);
        $this->put('/api/v1/price-lists', ['kind' => 'product', 'id' => $product->id, 'outlet_id' => $other->id, 'sell_price' => 1])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['outlet_id']]);
        $this->assertSame(9999, $product->priceAt($other->id));

        $this->put('/api/v1/price-lists', ['kind' => 'product', 'id' => $product->id, 'outlet_id' => $default, 'sell_price' => 7000])
            ->assertOk()->assertJsonPath('data.sell_price', 7000);
        $this->assertSame([['outlet_id' => $default, 'sell_price' => 7000]], $this->get('/api/v1/price-lists')->json('data.0.prices'));

        // Assigned to both outlets, both prices show.
        $both = $this->signIn();
        DB::table('outlet_user')->insert([['user_id' => $both->id, 'outlet_id' => $default], ['user_id' => $both->id, 'outlet_id' => $other->id]]);
        $this->assertEqualsCanonicalizing([7000, 9999], array_column($this->get('/api/v1/price-lists')->assertOk()->json('data.0.prices'), 'sell_price'));
    }

    public function test_a_pricing_rule_is_managed_previewed_and_audited(): void
    {
        $this->signIn();
        $product = $this->product();
        $data = $this->ruleData(['target_type' => 'product', 'product_id' => $product->id]);

        $this->post('/api/v1/pricing-rules/preview', $data)->assertOk()->assertJsonStructure(['data']);
        $this->assertSame(0, PricingRule::count());
        $this->post('/api/v1/pricing-rules/preview', [...$data, 'preview_customer_id' => 999999])->assertStatus(422);

        $id = $this->post('/api/v1/pricing-rules', [...$data, 'kind' => 'qty_break', 'qty_breaks' => [['min_qty' => 3, 'discount_type' => 'percentage', 'discount_value' => 5]]])
            ->assertCreated()->assertJsonPath('data.qty_breaks.0.min_qty', 3)->assertJsonPath('data.product.id', $product->id)->json('data.id');

        $this->get('/api/v1/pricing-rules?status=active&kind=qty_break')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'active');
        $this->get('/api/v1/pricing-rules?status=expired')->assertOk()->assertJsonPath('meta.total', 0);

        $this->put("/api/v1/pricing-rules/{$id}", [...$data, 'name' => 'Diskon baru', 'is_active' => false])->assertOk()
            ->assertJsonPath('data.name', 'Diskon baru')->assertJsonPath('data.status', 'inactive')->assertJsonPath('data.qty_breaks', []);
        $this->post('/api/v1/pricing-rules', [...$data, 'discount_value' => 150])->assertStatus(422)->assertJsonStructure(['errors' => ['discount_value']]);

        $this->delete("/api/v1/pricing-rules/{$id}")->assertNoContent();
        $this->assertSame(['pricing_rule.created', 'pricing_rule.updated', 'pricing_rule.deleted'], AuditLog::where('module', 'pricing_rules')->orderBy('id')->pluck('event')->all());

        $this->get('/api/v1/pricing-rules/options')->assertOk()->assertJsonPath('data.kinds.0.value', 'standard_discount')->assertJsonStructure(['data' => ['loyalty_tiers', 'categories']]);
        $this->get('/api/v1/pricing-rules/products?search='.$product->sku)->assertOk()
            ->assertJsonPath('data.0.id', $product->id)->assertJsonMissingPath('data.0.buy_price');
    }

    public function test_pricing_rules_of_another_outlet_are_hidden_and_refused(): void
    {
        $other = Outlet::create(['code' => 'OUT-2', 'name' => 'Cabang', 'active' => true]);
        $foreign = PricingRule::create($this->ruleData(['outlet_id' => $other->id]));
        $shared = PricingRule::create($this->ruleData(['name' => 'Semua outlet']));
        $this->signIn();

        $this->assertSame([$shared->id], array_column($this->get('/api/v1/pricing-rules')->assertOk()->json('data'), 'id'));
        $this->get("/api/v1/pricing-rules/{$foreign->id}")->assertNotFound();
        $this->put("/api/v1/pricing-rules/{$foreign->id}", $this->ruleData())->assertNotFound();
        $this->delete("/api/v1/pricing-rules/{$foreign->id}")->assertNotFound();
        $this->post('/api/v1/pricing-rules', $this->ruleData(['outlet_id' => $other->id]))->assertStatus(422)->assertJsonStructure(['errors' => ['outlet_id']]);
        $this->put("/api/v1/pricing-rules/{$shared->id}", $this->ruleData(['outlet_id' => $other->id]))->assertStatus(422);
        $this->assertNotNull($foreign->fresh());
        $this->assertNull($shared->fresh()->outlet_id);
    }

    public function test_variants_and_attributes_are_managed_in_a_retail_store(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');
        $this->signIn();
        $product = $this->product(stock: 0);

        $size = $this->post('/api/v1/product-attributes', ['name' => 'Ukuran'])->assertCreated()->json('data.id');
        $this->post('/api/v1/product-attributes', ['name' => 'Ukuran'])->assertStatus(422);
        $data = fn (string $value, int $stock) => [
            'sku' => "V-{$value}", 'barcode' => "VB-{$value}", 'buy_price' => 1000, 'sell_price' => 2000, 'stock' => $stock,
            'attributes' => [['product_attribute_id' => $size, 'value' => $value]],
        ];

        $variant = $this->post("/api/v1/products/{$product->id}/variants", $data('L', 5))->assertCreated()
            ->assertJsonPath('data.label', 'L')->assertJsonPath('data.stock', 5)->assertJsonPath('data.attributes.0.name', 'Ukuran')->json('data.id');
        $this->post("/api/v1/products/{$product->id}/variants", [...$data('M', 0), 'sku' => $product->sku])->assertStatus(422)->assertJsonStructure(['errors' => ['sku']]);

        $this->put("/api/v1/products/{$product->id}/variants/{$variant}", $data('L', 8))->assertOk()->assertJsonPath('data.stock', 8);
        $this->put("/api/v1/products/{$this->product()->id}/variants/{$variant}", $data('L', 1))->assertNotFound();
        $this->get("/api/v1/products/{$product->id}/variants")->assertOk()->assertJsonPath('meta.total', 1);

        $outlet = Outlet::default()->id;
        $this->put('/api/v1/price-lists', ['kind' => 'variant', 'id' => $variant, 'outlet_id' => $outlet, 'sell_price' => 2500])->assertOk();
        $row = collect($this->get('/api/v1/price-lists')->json('data'))->firstWhere('product_id', $product->id);
        $this->assertSame([], $row['prices']);
        $this->assertSame([['outlet_id' => $outlet, 'sell_price' => 2500]], $row['variants'][0]['prices']);

        $this->delete("/api/v1/products/{$product->id}/variants/{$variant}")->assertStatus(422);
        $this->delete("/api/v1/product-attributes/{$size}")->assertStatus(422)->assertJsonStructure(['errors' => ['attribute']]);
        $this->delete("/api/v1/products/{$product->id}")->assertStatus(422);

        $unused = $this->post("/api/v1/products/{$product->id}/variants", $data('S', 0))->assertCreated()->json('data.id');
        $this->delete("/api/v1/products/{$product->id}/variants/{$unused}")->assertNoContent();
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_units_are_managed_in_a_retail_store(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');
        $this->signIn();
        $product = $this->product();
        $path = "/api/v1/products/{$product->id}/units";

        $unit = $this->post($path, ['name' => 'Dus', 'conversion_factor' => 12, 'sell_price' => 50000])->assertCreated()->json('data.id');
        $this->post($path, ['name' => 'Dus', 'conversion_factor' => 6, 'sell_price' => 1])->assertStatus(422)->assertJsonStructure(['errors' => ['name']]);
        $this->post($path, ['name' => 'Pak', 'conversion_factor' => 6, 'sell_price' => 1, 'barcode' => $product->barcode])->assertStatus(422)->assertJsonStructure(['errors' => ['barcode']]);
        $this->put("{$path}/{$unit}", ['name' => 'Dus', 'conversion_factor' => 24, 'sell_price' => 90000])->assertOk()->assertJsonPath('data.conversion_factor', 24);
        $this->get($path)->assertOk()->assertJsonPath('meta.total', 1);
        $this->delete("/api/v1/products/{$this->product()->id}/units/{$unit}")->assertNotFound();
        $this->delete("{$path}/{$unit}")->assertNoContent();
    }

    public function test_retail_endpoints_need_the_retail_capability(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb');
        $this->signIn();
        $product = $this->product();

        foreach ([
            ['get', 'product-attributes'], ['post', 'product-attributes'],
            ['get', "products/{$product->id}/variants"], ['post', "products/{$product->id}/variants"],
            ['get', "products/{$product->id}/units"], ['post', "products/{$product->id}/units"],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'capability_unavailable');
        }
        $this->put('/api/v1/price-lists', ['kind' => 'variant', 'id' => 1, 'outlet_id' => Outlet::default()->id, 'sell_price' => 1])
            ->assertForbidden()->assertJsonPath('code', 'capability_unavailable');
        $this->get('/api/v1/products')->assertOk();
    }

    public function test_every_action_needs_its_permission(): void
    {
        $product = $this->product();
        $rule = PricingRule::create($this->ruleData());
        $this->signIn(['dashboard-access']);

        foreach ([
            ['get', 'categories'], ['post', 'categories'], ['put', "categories/{$product->category_id}"], ['delete', "categories/{$product->category_id}"],
            ['get', 'products'], ['get', "products/{$product->id}"], ['post', 'products'], ['put', "products/{$product->id}"], ['delete', "products/{$product->id}"],
            ['get', 'pricing-rules'], ['get', 'pricing-rules/options'], ['get', 'pricing-rules/products'], ['post', 'pricing-rules'], ['post', 'pricing-rules/preview'],
            ['put', "pricing-rules/{$rule->id}"], ['delete', "pricing-rules/{$rule->id}"], ['get', 'price-lists'], ['put', 'price-lists'],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
    }

    private function signIn(array $permissions = self::PERMISSIONS): User
    {
        $user = User::factory()->create()->givePermissionTo($permissions);
        $this->actingAs($user);

        return $user;
    }

    private function category(string $name = 'Umum'): Category
    {
        return Category::firstOrCreate(['name' => $name], ['description' => 'Uji', 'image' => 'c.png']);
    }

    private function product(string $title = 'Teh', ?Category $category = null, int $stock = 3): Product
    {
        return Product::create([...$this->productData($category ?? $this->category(), $title), 'stock' => $stock]);
    }

    private function productData(Category $category, string $title = 'Teh'): array
    {
        return [
            'barcode' => 'B-'.Str::random(10), 'sku' => 'S-'.Str::random(10), 'title' => $title,
            'category_id' => $category->id, 'buy_price' => 2000, 'sell_price' => 5000,
        ];
    }

    private function ruleData(array $override = []): array
    {
        return [
            'name' => 'Diskon', 'kind' => 'standard_discount', 'is_active' => true, 'priority' => 1, 'target_type' => 'all',
            'customer_scope' => 'all', 'discount_type' => 'percentage', 'discount_value' => 10, ...$override,
        ];
    }
}
