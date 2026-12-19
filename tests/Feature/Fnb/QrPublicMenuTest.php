<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\TenantProfile;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-01 (#34): the public QR menu — products available at the table's outlet, with that
 * outlet's price and stock, grouped by category — and the session lifetime it depends on.
 */
class QrPublicMenuTest extends TestCase
{
    public function test_menu_lists_products_grouped_by_category_with_outlet_price_and_stock(): void
    {
        $category = Category::create(['name' => 'Minuman', 'description' => '-', 'image' => 'c.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'p.png',
            'barcode' => 'BC-'.Str::upper(Str::random(10)), 'sku' => 'SKU-'.Str::upper(Str::random(10)),
            'title' => 'Kopi Susu', 'description' => 'Dingin', 'buy_price' => 8000, 'sell_price' => 15000, 'stock' => 20,
        ]);

        $menu = $this->getJson(route('api.qr.menu', ['session' => $this->openSession()]))->assertOk();

        $menu->assertJsonPath('success', true);
        $categories = $menu->json('data.categories');
        $this->assertCount(1, $categories);
        $this->assertSame('Minuman', $categories[0]['name']);
        $this->assertSame($product->id, $categories[0]['products'][0]['id']);
        $this->assertSame(15000, $categories[0]['products'][0]['price']);
        $this->assertSame(20, $categories[0]['products'][0]['stock']);
        $this->assertFalse($categories[0]['products'][0]['out_of_stock']);
    }

    public function test_a_product_out_of_stock_at_the_outlet_shows_but_marked_habis(): void
    {
        $product = $this->product('Air Mineral', 5000, stock: 0);

        $categories = $this->getJson(route('api.qr.menu', ['session' => $this->openSession()]))
            ->assertOk()
            ->json('data.categories');

        $product = $categories[0]['products'][0];
        $this->assertSame(0, $product['stock']);
        $this->assertTrue($product['out_of_stock']);
    }

    public function test_a_product_explicitly_disabled_at_the_outlet_is_not_on_the_menu(): void
    {
        $product = $this->product('Nasi Goreng', 20000, stock: 5);
        $outletId = Outlet::default()->id;
        ProductOutletSetting::where('product_id', $product->id)->where('outlet_id', $outletId)
            ->update(['available' => false]);

        $categories = $this->getJson(route('api.qr.menu', ['session' => $this->openSession()]))
            ->assertOk()
            ->json('data.categories');

        $this->assertSame([], $categories);
    }

    public function test_menu_uses_the_branch_outlets_own_price_and_stock(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $product = $this->product('Teh Manis', 10000, stock: 5);
        ProductOutletSetting::create(['product_id' => $product->id, 'outlet_id' => $branch->id, 'stock' => 3, 'sell_price' => 9000, 'available' => true]);

        $table = Table::create([
            'outlet_id' => $branch->id, 'name' => 'Meja Cabang', 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 2, 'location' => 'Cabang', 'status' => 'available',
        ]);
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');

        $menuProduct = $this->getJson(route('api.qr.menu', ['session' => $sessionUuid]))->assertOk()->json('data.categories.0.products.0');

        $this->assertSame(9000, $menuProduct['price']);
        $this->assertSame(3, $menuProduct['stock']);
    }

    public function test_menu_is_unavailable_for_an_unknown_session(): void
    {
        $this->getJson(route('api.qr.menu', ['session' => (string) Str::uuid()]))->assertNotFound();
    }

    public function test_menu_answers_410_for_an_expired_or_closed_session(): void
    {
        $expired = $this->openSession();
        TableSession::where('session_uuid', $expired)->update(['expires_at' => now()->subMinute()]);
        $this->getJson(route('api.qr.menu', ['session' => $expired]))->assertStatus(410);

        $closed = $this->openSession();
        TableSession::where('session_uuid', $closed)->update(['status' => 'closed']);
        $this->getJson(route('api.qr.menu', ['session' => $closed]))->assertStatus(410);
    }

    public function test_session_opened_after_expiry_gets_a_fresh_one_instead_of_reusing_the_old(): void
    {
        $table = Table::create([
            'name' => 'Meja 9', 'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        $first = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');
        TableSession::where('session_uuid', $first)->update(['expires_at' => now()->subMinute()]);

        $second = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');

        $this->assertNotSame($first, $second);
    }

    public function test_default_session_lifetime_is_3600_seconds_and_can_be_overridden_per_tenant(): void
    {
        $table = Table::create([
            'name' => 'Meja 10', 'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        $opened = now();
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk()->json('data.session.session_uuid');
        $expiresAt = TableSession::where('session_uuid', $sessionUuid)->value('expires_at');

        $this->assertEqualsWithDelta($opened->addSeconds(3600)->timestamp, Carbon::parse($expiresAt)->timestamp, 5);

        $profile = TenantProfile::current();
        $profile->update(['config' => ['fnb' => ['qr_session_ttl_seconds' => 120]]]);

        $table2 = Table::create([
            'name' => 'Meja 11', 'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $opened2 = now();
        $sessionUuid2 = $this->getJson(route('api.qr.open', ['qr_uuid' => $table2->qr_uuid]))->assertOk()->json('data.session.session_uuid');
        $expiresAt2 = TableSession::where('session_uuid', $sessionUuid2)->value('expires_at');

        $this->assertEqualsWithDelta($opened2->addSeconds(120)->timestamp, Carbon::parse($expiresAt2)->timestamp, 5);
    }

    public function test_a_table_at_a_retail_outlet_has_no_public_menu(): void
    {
        $branch = Outlet::create(['code' => 'RETAIL', 'name' => 'Retail Outlet']);
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb', ['fnb', 'retail_store']);
        $branch->update(['business_profile' => 'retail_store']);

        $table = Table::create([
            'outlet_id' => $branch->id, 'name' => 'Meja Retail', 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 2, 'location' => 'Retail', 'status' => 'available',
        ]);

        $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertNotFound();
    }

    public function test_public_menu_page_renders_for_any_qr_uuid(): void
    {
        $this->get('/order/'.(string) Str::uuid())->assertOk();
    }

    private function openSession(): string
    {
        $table = Table::create([
            'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        return $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()
            ->json('data.session.session_uuid');
    }

    private function product(string $title, int $sellPrice, int $stock): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => $title, 'description' => $title, 'buy_price' => (int) ($sellPrice * 0.6), 'sell_price' => $sellPrice, 'stock' => $stock,
        ]);
    }
}
