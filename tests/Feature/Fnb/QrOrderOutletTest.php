<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SaleStockService;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P3-02 part 4 (ADR-0004): a QR order is placed in the outlet of its table. The table's
 * outlet sets the price, what can be ordered, the business profile used by the capability
 * check, and the outlet whose stock is taken when the order is paid.
 */
class QrOrderOutletTest extends TestCase
{
    private Outlet $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
    }

    public function test_the_order_belongs_to_the_outlet_of_the_table_and_uses_its_price(): void
    {
        $product = $this->product(20000);
        ProductOutletSetting::query()->create(['product_id' => $product->id, 'outlet_id' => $this->branch->id, 'stock' => 10, 'sell_price' => 18000, 'available' => true]);
        Product::query()->whereKey($product->id)->increment('stock', 10);

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSessionAt($this->branch)]), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payment_method' => 'cash',
        ])->assertOk()->assertJsonPath('data.grand_total', 36000);

        $transaction = Transaction::where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $this->assertSame($this->branch->id, $transaction->outlet_id);

        // The order is queued at the outlet of the table.
        $this->assertSame(1, FnbOrderQueue::withoutOutletScope()->where('transaction_id', $transaction->id)->value('queue_number'));
        $this->assertSame($this->branch->id, FnbOrderQueue::withoutOutletScope()->where('transaction_id', $transaction->id)->value('outlet_id'));

        // When paid (webhook/job, no outlet context), stock leaves the table's outlet.
        app(SaleStockService::class)->commit($transaction);
        $this->assertSame(8, $product->fresh()->stockAt($this->branch->id));
        $this->assertSame(50, $product->fresh()->stockAt(Outlet::default()->id));
    }

    public function test_a_product_the_outlet_does_not_sell_cannot_be_ordered_there(): void
    {
        $product = $this->product(20000);
        ProductOutletSetting::query()->create(['product_id' => $product->id, 'outlet_id' => $this->branch->id, 'stock' => 0, 'available' => false]);

        $this->postJson(route('api.qr.checkout', ['session' => $this->openSessionAt($this->branch)]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertSame(0, Transaction::count());
    }

    public function test_a_table_at_a_retail_outlet_has_no_qr_ordering(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb', ['fnb', 'retail_store']);
        $this->branch->update(['business_profile' => 'retail_store']);

        $this->getJson(route('api.qr.open', ['qr_uuid' => $this->tableAt($this->branch)->qr_uuid]))->assertNotFound();
        $this->getJson(route('api.qr.open', ['qr_uuid' => $this->tableAt(Outlet::default())->qr_uuid]))->assertOk();
    }

    private function openSessionAt(Outlet $outlet): string
    {
        return $this->getJson(route('api.qr.open', ['qr_uuid' => $this->tableAt($outlet)->qr_uuid]))
            ->assertOk()
            ->json('data.session.session_uuid');
    }

    private function tableAt(Outlet $outlet): Table
    {
        return Table::create([
            'outlet_id' => $outlet->id,
            'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
    }

    private function product(int $sellPrice): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => 'Menu '.$sellPrice, 'description' => 'Menu QR', 'buy_price' => (int) ($sellPrice * 0.6), 'sell_price' => $sellPrice, 'stock' => 50,
        ]);
    }
}
