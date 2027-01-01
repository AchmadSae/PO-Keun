<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.5 (#148): suppliers, purchase orders, receiving, supplier returns and payables over /api/v1. */
class PurchasingApiTest extends TestCase
{
    private const PERMISSIONS = [
        'dashboard-access', 'suppliers-access', 'purchase-orders-access', 'purchase-orders-create', 'purchase-orders-update',
        'goods-receivings-access', 'goods-receivings-create', 'product-batches-access',
        'supplier-returns-access', 'supplier-returns-create', 'supplier-returns-update', 'payables-access', 'payables-pay',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->actingAs(User::factory()->create()->givePermissionTo(self::PERMISSIONS));
    }

    public function test_an_order_is_received_in_parts_into_stock_and_one_debt(): void
    {
        $product = $this->product(stock: 1);
        [$order, $item] = $this->order($product, 10, 1000);

        // First delivery: 4 pieces, and half of that is paid.
        $this->receive($order, $item, 4)->assertCreated()->assertJsonPath('data.items.0.qty_received', 4)->assertJsonPath('data.purchase_order.status', 'partial_received');
        $payable = $this->getJson("/api/v1/purchase-orders/{$order}")->assertOk()
            ->assertJsonPath('data.items.0.qty_outstanding', 6)->assertJsonPath('data.payable.total', 4000)->json('data.payable.id');
        $this->pay($payable, 2000)->assertCreated()->assertJsonPath('data.status', 'partial')->assertJsonPath('data.remaining', 2000);

        // The rest adds to the same debt, and the payment stays.
        $this->receive($order, $item, 6)->assertCreated();
        $this->getJson("/api/v1/payables/{$payable}")->assertOk()
            ->assertJsonPath('data.total', 10000)->assertJsonPath('data.paid', 2000)->assertJsonPath('data.status', 'partial')->assertJsonCount(1, 'data.payments');

        $this->assertSame('completed', PurchaseOrder::findOrFail($order)->status);
        $this->assertSame(11, $product->refresh()->stockAt(Outlet::default()->id));
        $this->assertSame(1, Payable::where('purchase_order_id', $order)->count());

        $this->pay($payable, 8001)->assertStatus(422)->assertJsonStructure(['errors' => ['amount']]);
        $this->pay($payable, 8000)->assertCreated()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.remaining', 0);
    }

    /** The bug of #148: the second receiving replaced the debt with its own value and set `paid` to 0. */
    public function test_receiving_in_parts_on_the_dashboard_keeps_the_debt_and_its_payments(): void
    {
        [$order, $item] = $this->order($this->product(), 10, 1000);
        $body = fn (int $qty) => ['purchase_order_id' => $order, 'items' => [['purchase_order_item_id' => $item, 'qty_received' => $qty]]];

        $this->post('/dashboard/goods-receivings', $body(4))->assertSessionHasNoErrors();
        $payable = Payable::where('purchase_order_id', $order)->sole();
        $this->post("/dashboard/payables/{$payable->id}/pay", ['amount' => 2000, 'paid_at' => now()->toDateString(), 'method' => 'cash']);
        $this->post('/dashboard/goods-receivings', $body(6))->assertSessionHasNoErrors();

        $this->assertEquals(['total' => 10000, 'paid' => 2000, 'status' => 'partial'], $payable->refresh()->only(['total', 'paid', 'status']));
        $this->from('/dashboard')->post('/dashboard/goods-receivings', $body(1))->assertRedirect('/dashboard')->assertSessionHas('error');
    }

    public function test_receiving_is_refused_beyond_the_order_and_before_it_is_placed(): void
    {
        $product = $this->product();
        [$order, $item] = $this->order($product, 5, 1000);

        $this->receive($order, $item, 6)->assertStatus(422)->assertJsonStructure(['errors' => ['items.0.qty_received']]);
        $this->receive($order, $item, 3, 3)->assertStatus(422)->assertJsonStructure(['errors' => ['items.1.qty_received']]);

        [$draft, $draftItem] = $this->order($product, 5, 1000, place: false);
        $this->receive($draft, $draftItem, 1)->assertStatus(422)->assertJsonStructure(['errors' => ['purchase_order_id']]);
        $this->receive($order, $draftItem, 1)->assertStatus(422)->assertJsonStructure(['errors' => ['items.0.purchase_order_item_id']]);

        $this->assertSame(0, GoodsReceiving::count());
        $this->assertSame(0, Payable::count());
        $this->assertSame(0, (int) $product->refresh()->stock);
    }

    public function test_a_batch_tracked_product_needs_its_batch_and_is_listed_by_expiry(): void
    {
        [$order, $item] = $this->order($this->product(tracked: true), 5, 1000);
        $this->receive($order, $item, 2)->assertStatus(422)->assertJsonStructure(['errors' => ['items.0.batch_number']]);

        $this->postJson('/api/v1/goods-receivings', ['purchase_order_id' => $order, 'items' => [
            ['purchase_order_item_id' => $item, 'qty_received' => 2, 'batch_number' => 'A', 'expiry_date' => now()->addDays(5)->toDateString()],
            ['purchase_order_item_id' => $item, 'qty_received' => 3, 'batch_number' => 'B', 'expiry_date' => now()->subDay()->toDateString()],
        ]])->assertCreated();

        $this->getJson('/api/v1/product-batches')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.batch_number', 'B');
        $this->getJson('/api/v1/product-batches?status=expiring_soon')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.batch_number', 'A');
    }

    public function test_an_order_is_placed_and_cancelled_only_in_the_right_state(): void
    {
        $product = $this->product();
        [$order] = $this->order($product, 1, 500, place: false);

        $this->postJson("/api/v1/purchase-orders/{$order}/place")->assertOk()->assertJsonPath('data.status', 'ordered');
        $this->postJson("/api/v1/purchase-orders/{$order}/place")->assertStatus(422)->assertJsonStructure(['errors' => ['purchase_order']]);
        $this->getJson('/api/v1/purchase-orders?receivable=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson("/api/v1/purchase-orders/{$order}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/purchase-orders/{$order}/cancel")->assertStatus(422);
        $this->getJson('/api/v1/purchase-orders?receivable=1')->assertOk()->assertJsonPath('meta.total', 0);

        $body = ['document_number' => 'PO-SAMA', 'items' => [['product_id' => $product->id, 'qty_ordered' => 1, 'unit_price' => 1]]];
        $this->postJson('/api/v1/purchase-orders', $body)->assertCreated();
        $this->postJson('/api/v1/purchase-orders', $body)->assertStatus(422)->assertJsonStructure(['errors' => ['document_number']]);
    }

    public function test_a_supplier_return_takes_stock_out_and_lowers_the_debt_once(): void
    {
        $product = $this->product();
        [$order, $item] = $this->order($product, 5, 1000);
        $receiving = $this->receive($order, $item, 5)->json('data.id');
        $payable = Payable::where('purchase_order_id', $order)->sole();

        $body = ['goods_receiving_id' => $receiving, 'payable_id' => $payable->id, 'items' => [['product_id' => $product->id, 'qty_returned' => 2, 'unit_price' => 1000, 'reason' => 'Rusak']]];
        $id = $this->postJson('/api/v1/supplier-returns', $body)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/supplier-returns/{$id}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/v1/supplier-returns/{$id}/complete")->assertStatus(422)->assertJsonStructure(['errors' => ['supplier_return']]);
        $this->postJson("/api/v1/supplier-returns/{$id}/cancel")->assertStatus(422);
        $this->assertSame(3, (int) $product->refresh()->stock);
        $this->assertEquals(3000, $payable->refresh()->total);

        $id = $this->postJson('/api/v1/supplier-returns', $body)->json('data.id');
        $this->postJson("/api/v1/supplier-returns/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson('/api/v1/supplier-returns?status=completed')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_receivings_and_returns_of_another_outlet_are_not_found_but_orders_and_debts_are_shared(): void
    {
        $product = $this->product();
        [$order, $item] = $this->order($product, 5, 1000);
        $receiving = $this->receive($order, $item, 5)->json('data.id');
        $line = ['items' => [['product_id' => $product->id, 'qty_returned' => 1, 'unit_price' => 1000]]];
        $return = $this->postJson('/api/v1/supplier-returns', $line)->json('data.id');
        $payable = Payable::where('purchase_order_id', $order)->sole()->id;

        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        Outlet::default()->users()->attach(auth()->id());
        $branch->users()->attach(auth()->id());
        $this->withSession([ResolveCurrentOutlet::SESSION_KEY => $branch->id]);

        $this->getJson("/api/v1/goods-receivings/{$receiving}")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson("/api/v1/supplier-returns/{$return}")->assertNotFound();
        $this->postJson("/api/v1/supplier-returns/{$return}/complete")->assertNotFound();
        $this->postJson("/api/v1/supplier-returns/{$return}/cancel")->assertNotFound();
        $this->postJson('/api/v1/supplier-returns', [...$line, 'goods_receiving_id' => $receiving])->assertStatus(422)->assertJsonStructure(['errors' => ['goods_receiving_id']]);
        foreach (['goods-receivings', 'supplier-returns', 'product-batches'] as $list) {
            $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->getJson("/api/v1/purchase-orders/{$order}")->assertOk();
        $this->getJson("/api/v1/payables/{$payable}")->assertOk();

        // The document number counts over every outlet, so the branch can receive on the same day.
        [$order, $item] = $this->order($product, 1, 1000);
        $this->receive($order, $item, 1)->assertCreated();
        $this->assertSame(1, $product->refresh()->stockAt($branch->id));
    }

    public function test_debts_are_filtered_by_the_status_shown_and_aged(): void
    {
        $supplier = Supplier::create(['name' => 'PT Uji']);
        foreach ([['LAMA', -45], ['BARU', 10]] as [$number, $days]) {
            $this->postJson('/api/v1/payables', ['supplier_id' => $supplier->id, 'document_number' => $number, 'total' => 5000, 'due_date' => now()->addDays($days)->toDateString()])->assertCreated();
        }
        $this->postJson('/api/v1/payables', ['supplier_id' => $supplier->id, 'total' => 100])->assertCreated()->assertJsonPath('data.aging_bucket', 'no_due_date');

        $this->getJson('/api/v1/payables?status=overdue')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.document_number', 'LAMA')->assertJsonPath('data.0.status', 'overdue')->assertJsonPath('data.0.aging_bucket', '31-60');
        $this->getJson('/api/v1/payables?status=unpaid')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/payables/supplier-statement?supplier_id={$supplier->id}")->assertOk()
            ->assertJsonPath('data.total_outstanding', 10100)->assertJsonCount(3, 'data.payables')->assertJsonFragment(['bucket' => '31-60']);
        $this->getJson('/api/v1/payables/bank-accounts')->assertOk();
        $this->get('/api/v1/documents/payables/'.Payable::firstOrFail()->id)->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_supplier_is_managed_and_kept_while_it_has_debts(): void
    {
        $id = $this->postJson('/api/v1/suppliers', ['name' => 'PT Satu', 'email' => 'satu@uji.test'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/suppliers/{$id}", ['name' => 'PT Dua'])->assertOk()->assertJsonPath('data.name', 'PT Dua');
        $this->getJson('/api/v1/suppliers?search=dua')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/purchasing/suppliers?search=dua')->assertOk()->assertJsonPath('data.0', ['id' => $id, 'name' => 'PT Dua']);

        $payable = Payable::create(['supplier_id' => $id, 'document_number' => 'X', 'total' => 1, 'paid' => 0, 'status' => 'unpaid']);
        $this->deleteJson("/api/v1/suppliers/{$id}")->assertStatus(422)->assertJsonStructure(['errors' => ['supplier']]);
        $this->from('/dashboard/suppliers')->delete("/dashboard/suppliers/{$id}")->assertRedirect('/dashboard/suppliers')->assertSessionHas('error');
        $payable->delete();
        $this->deleteJson("/api/v1/suppliers/{$id}")->assertNoContent();
        $this->getJson("/api/v1/suppliers/{$id}")->assertNotFound();
    }

    public function test_every_action_needs_its_permission(): void
    {
        [$order] = $this->order($this->product(), 1, 1);
        $payable = Payable::create(['document_number' => 'X', 'total' => 1, 'paid' => 0, 'status' => 'unpaid']);
        $this->actingAs(User::factory()->create());

        foreach ([
            ['GET', 'suppliers'], ['POST', 'suppliers'], ['GET', 'purchasing/suppliers'], ['GET', 'purchasing/products'],
            ['GET', 'purchase-orders'], ['POST', 'purchase-orders'], ['POST', "purchase-orders/{$order}/place"], ['POST', "purchase-orders/{$order}/cancel"],
            ['GET', 'supplier-returns'], ['POST', 'supplier-returns'], ['GET', 'payables'], ['POST', 'payables'], ['POST', "payables/{$payable->id}/pay"],
            ['GET', 'payables/bank-accounts'], ['GET', "documents/payables/{$payable->id}"],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
    }

    /** @return array{0: int, 1: int} id of the order and of its item */
    private function order(Product $product, int $qty, int $price, bool $place = true): array
    {
        $supplier = Supplier::firstOrCreate(['name' => 'PT Pemasok']);
        $data = $this->postJson('/api/v1/purchase-orders', [
            'supplier_id' => $supplier->id, 'items' => [['product_id' => $product->id, 'qty_ordered' => $qty, 'unit_price' => $price]],
        ])->assertCreated()->json('data');
        if ($place) {
            $this->postJson("/api/v1/purchase-orders/{$data['id']}/place")->assertOk();
        }

        return [$data['id'], $data['items'][0]['id']];
    }

    private function receive(int $order, int $item, int ...$quantities)
    {
        return $this->postJson('/api/v1/goods-receivings', [
            'purchase_order_id' => $order,
            'items' => array_map(fn (int $qty) => ['purchase_order_item_id' => $item, 'qty_received' => $qty], $quantities),
        ]);
    }

    private function pay(int $payable, int $amount)
    {
        return $this->postJson("/api/v1/payables/{$payable}/pay", ['amount' => $amount, 'paid_at' => now()->toDateString(), 'method' => 'cash']);
    }

    private function product(int $stock = 0, bool $tracked = false): Product
    {
        $category = Category::firstOrCreate(['name' => 'Umum'], ['description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'barcode' => 'B-'.Str::random(10), 'sku' => 'S-'.Str::random(10), 'title' => 'Gula', 'category_id' => $category->id,
            'buy_price' => 1000, 'sell_price' => 2000, 'stock' => $stock, 'requires_batch_tracking' => $tracked,
        ]);
    }
}
