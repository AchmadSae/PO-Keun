<?php

namespace Tests\Feature\Core;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Models\ProductVariantStockMutation;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P6-16 (#123): requests that answered 500 now answer with a result or a clear refusal. */
class ServerErrorCasesTest extends TestCase
{
    /** Route parameters that are not database ids; every other one must be numeric. */
    private const TEXT_PARAMETERS = ['invoice', 'size', 'qr_uuid', 'token', 'display_token', 'session', 'holdId', 'path', 'id', 'hash'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $this->user = User::factory()->create();
        foreach (['dashboard-access', 'transactions-access', 'categories-access', 'categories-delete', 'products-access', 'products-delete', 'users-delete', 'receivables-access'] as $permission) {
            $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
    }

    public function test_shipping_label_prints_for_a_transaction_without_a_customer(): void
    {
        $transaction = Transaction::create([
            'cashier_id' => $this->user->id,
            'customer_id' => null,
            'invoice' => 'TRX-'.Str::upper(Str::random(10)),
            'cash' => 1000,
            'change' => 0,
            'discount' => 0,
            'grand_total' => 1000,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($this->user)
            ->get(route('pdf.transactions.shipping', $transaction->invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_variant_with_stock_history_is_refused_and_keeps_its_history(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, ProductAttribute::create(['name' => 'Warna '.Str::random(6)]), stock: 5);
        $mutations = ProductVariantStockMutation::where('product_variant_id', $variant->id)->count();
        $this->assertGreaterThan(0, $mutations);

        $this->actingAs($this->user)
            ->deleteJson(route('products.variants.destroy', [$product, $variant]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('variant');

        $this->assertNotNull(ProductVariant::find($variant->id));
        $this->assertSame($mutations, ProductVariantStockMutation::where('product_variant_id', $variant->id)->count());
    }

    public function test_attribute_in_use_is_refused_and_an_unused_one_is_deleted(): void
    {
        $used = ProductAttribute::create(['name' => 'Dipakai '.Str::random(6)]);
        $unused = ProductAttribute::create(['name' => 'Bebas '.Str::random(6)]);
        $this->variant($this->product(), $used, stock: 0);

        $this->actingAs($this->user)
            ->deleteJson(route('product-attributes.destroy', $used))
            ->assertStatus(422)
            ->assertJsonValidationErrors('attribute');
        $this->assertNotNull($used->fresh());

        $this->actingAs($this->user)->deleteJson(route('product-attributes.destroy', $unused))->assertOk();
        $this->assertNull($unused->fresh());
    }

    public function test_unused_show_routes_are_gone(): void
    {
        $this->assertFalse(Route::has('categories.show'));
        $this->assertFalse(Route::has('products.show'));

        $this->actingAs($this->user)->getJson('/dashboard/categories/'.$this->product()->category_id)->assertStatus(405);
        $this->actingAs($this->user)->getJson('/dashboard/products/'.$this->product()->id)->assertStatus(405);
    }

    public function test_an_id_that_is_not_a_number_answers_404_on_every_route(): void
    {
        $checked = 0;
        $wrong = [];

        foreach (Route::getRoutes() as $route) {
            $names = array_diff($route->parameterNames(), self::TEXT_PARAMETERS);
            if ($names === []) {
                continue;
            }

            // One bad id at a time: the other parameters stay valid numbers.
            foreach ($names as $bad) {
                foreach (['abc', '99999999999999999999'] as $value) {
                    $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $m[1] === $bad ? $value : '1', $route->uri());
                    $method = $route->methods()[0];
                    $status = $this->actingAs($this->user)->json($method, '/'.$uri)->status();
                    $checked++;
                    if ($status !== 404) {
                        $wrong[] = "$method /$uri => $status";
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $wrong);
    }

    public function test_bulk_delete_of_users_still_accepts_a_list_of_ids(): void
    {
        $others = User::factory()->count(2)->create();

        $this->actingAs($this->user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('users.destroy', $others->pluck('id')->implode(',')))
            ->assertRedirect();

        $this->assertSame(0, User::whereKey($others->pluck('id'))->count());
    }

    private function product(): Product
    {
        $category = Category::create(['name' => 'Kategori '.Str::random(8), 'description' => 'Uji', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'product.png',
            'barcode' => 'P-'.Str::upper(Str::random(10)),
            'sku' => 'P-'.Str::upper(Str::random(10)),
            'title' => 'Kaos',
            'description' => 'Uji',
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => 0,
        ]);
    }

    private function variant(Product $product, ProductAttribute $attribute, int $stock): ProductVariant
    {
        return app(ProductVariantService::class)->create($product, [
            'sku' => 'V-'.Str::upper(Str::random(10)),
            'barcode' => 'VB-'.Str::upper(Str::random(10)),
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => $stock,
            'attributes' => [['product_attribute_id' => $attribute->id, 'value' => 'M']],
        ]);
    }
}
