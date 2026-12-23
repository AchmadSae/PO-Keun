<?php

namespace Tests\Feature\Core\Inventory;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\PurchaseOrderItem;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-05: batch/lot + expiry tracking is opt-in per product (products.requires_batch_tracking)
 * and captured only at goods-receiving time (goods_receiving_items.batch_number/expiry_date).
 * It is pure metadata: stock stays one number per outlet, and checkout is unaffected.
 */
class ProductBatchTrackingTest extends TestCase
{
    private User $user;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'purchase-orders-access',
            'goods-receivings-access',
            'goods-receivings-create',
            'product-batches-access',
            'products-access',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->user = User::factory()->create();
        $this->user->givePermissionTo([
            'purchase-orders-access',
            'goods-receivings-access',
            'goods-receivings-create',
            'product-batches-access',
            'products-access',
        ]);

        $this->supplier = Supplier::create(['name' => 'Pemasok', 'phone' => '0811', 'address' => 'Jl. Uji']);
    }

    public function test_receiving_a_batch_tracked_product_without_batch_or_expiry_is_rejected(): void
    {
        $product = $this->product(requiresBatchTracking: true);
        [$order, $orderItem] = $this->orderFor($product);

        $response = $this->actingAs($this->user)->post(route('goods-receivings.store'), [
            'purchase_order_id' => $order->id,
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'qty_received' => 5,
            ]],
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('goods_receiving_items', ['purchase_order_item_id' => $orderItem->id]);
    }

    public function test_receiving_a_batch_tracked_product_with_batch_and_expiry_persists_them(): void
    {
        $product = $this->product(requiresBatchTracking: true);
        [$order, $orderItem] = $this->orderFor($product);

        $response = $this->actingAs($this->user)->post(route('goods-receivings.store'), [
            'purchase_order_id' => $order->id,
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'qty_received' => 5,
                'batch_number' => 'BATCH-001',
                'expiry_date' => now()->addDays(10)->toDateString(),
            ]],
        ]);

        $response->assertSessionHasNoErrors();
        $item = GoodsReceivingItem::where('purchase_order_item_id', $orderItem->id)->sole();
        $this->assertSame('BATCH-001', $item->batch_number);
        $this->assertSame(now()->addDays(10)->toDateString(), $item->expiry_date->toDateString());

        // Pure metadata: stock still lives as a single number per outlet, no per-batch ledger.
        $this->assertSame(5, (int) $product->fresh()->stock);
    }

    public function test_receiving_a_product_that_does_not_require_batch_tracking_does_not_need_batch_fields(): void
    {
        $product = $this->product(requiresBatchTracking: false);
        [$order, $orderItem] = $this->orderFor($product);

        $response = $this->actingAs($this->user)->post(route('goods-receivings.store'), [
            'purchase_order_id' => $order->id,
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'qty_received' => 5,
            ]],
        ]);

        $response->assertSessionHasNoErrors();
        $item = GoodsReceivingItem::where('purchase_order_item_id', $orderItem->id)->sole();
        $this->assertNull($item->batch_number);
        $this->assertNull($item->expiry_date);
    }

    public function test_the_batch_listing_page_shows_received_batches_filtered_by_status(): void
    {
        $product = $this->product(requiresBatchTracking: true);
        [$order, $orderItem] = $this->orderFor($product, qtyOrdered: 20);

        $this->actingAs($this->user)->post(route('goods-receivings.store'), [
            'purchase_order_id' => $order->id,
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'qty_received' => 5,
                'batch_number' => 'EXPIRED-BATCH',
                'expiry_date' => now()->subDays(2)->toDateString(),
            ]],
        ]);

        $orderItem->refresh();
        $this->actingAs($this->user)->post(route('goods-receivings.store'), [
            'purchase_order_id' => $order->id,
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'qty_received' => 5,
                'batch_number' => 'FRESH-BATCH',
                'expiry_date' => now()->addDays(60)->toDateString(),
            ]],
        ]);

        $response = $this->actingAs($this->user)->get(route('product-batches.index', ['status' => 'expired']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Dashboard/ProductBatches/Index')
            ->where('batches.data.0.batch_number', 'EXPIRED-BATCH')
            ->has('batches.data', 1)
        );
    }

    private function orderFor(Product $product, int $qtyOrdered = 10): array
    {
        $order = PurchaseOrder::create([
            'supplier_id' => $this->supplier->id,
            'document_number' => 'PO-'.Str::random(6),
            'status' => 'ordered',
        ]);

        $orderItem = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id,
            'product_id' => $product->id,
            'qty_ordered' => $qtyOrdered,
            'qty_received' => 0,
            'unit_price' => 10000,
        ]);

        return [$order, $orderItem];
    }

    private function product(bool $requiresBatchTracking): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'title' => 'Produk '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 10000,
            'sell_price' => 15000,
            'stock' => 0,
            'requires_batch_tracking' => $requiresBatchTracking,
        ]);
    }
}
