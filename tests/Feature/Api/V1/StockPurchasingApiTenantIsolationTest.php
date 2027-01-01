<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.5 (#148): stock and purchasing endpoints never reach another tenant's records. Switches
 * tenants, so dedicated tenants without a wrapping transaction (like CatalogApiTenantIsolationTest).
 */
class StockPurchasingApiTenantIsolationTest extends TestCase
{
    private const ID = 900001;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('stock-api-b');
        $this->createBareTenant('stock-api-a');

        // Every record of tenant B has an id that does not exist in tenant A.
        app(TenantProfileAssigner::class)->assign($this->actingInTenant('stock-api-b'), 'retail_store');
        $id = self::ID;
        $outlet = Outlet::default()->id;
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang'])->id;
        $userId = User::factory()->create()->id;
        $records = [
            new Supplier(['name' => 'Asing']),
            new PurchaseOrder(['supplier_id' => $id, 'document_number' => 'PO-ASING', 'status' => 'ordered', 'created_by' => $userId]),
            new GoodsReceiving(['outlet_id' => $outlet, 'purchase_order_id' => $id, 'supplier_id' => $id, 'document_number' => 'GR-ASING', 'received_by' => $userId, 'received_at' => now()]),
            new Payable(['supplier_id' => $id, 'document_number' => 'H-ASING', 'total' => 1000, 'paid' => 0, 'status' => 'unpaid']),
            new SupplierReturn(['outlet_id' => $outlet, 'supplier_id' => $id, 'document_number' => 'SR-ASING', 'status' => 'draft', 'created_by' => $userId]),
            new StockOpname(['outlet_id' => $outlet, 'code' => 'SO-ASING', 'status' => 'draft', 'created_by' => $userId]),
            new StockTransfer(['code' => 'TRF-ASING', 'from_outlet_id' => $outlet, 'to_outlet_id' => $branch, 'status' => 'draft', 'created_by' => $userId]),
        ];
        foreach ($records as $record) {
            $record->forceFill(['id' => $id])->save();
        }

        app(TenantProfileAssigner::class)->assign($this->actingInTenant('stock-api-a'), 'retail_store');
        $permissions = [
            'suppliers-access', 'purchase-orders-access', 'purchase-orders-create', 'purchase-orders-update', 'goods-receivings-access', 'goods-receivings-create',
            'supplier-returns-access', 'supplier-returns-create', 'supplier-returns-update', 'payables-access', 'payables-pay',
            'stock-opnames-access', 'stock-opnames-create', 'stock-opnames-finalize',
            'stock-transfers-access', 'stock-transfers-send', 'stock-transfers-receive', 'stock-transfers-cancel',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));

        $category = Category::create(['name' => 'Sendiri', 'description' => 'x', 'image' => 'c.png']);
        $product = Product::create(['barcode' => 'X1', 'sku' => 'X1', 'title' => 'X', 'category_id' => $category->id, 'buy_price' => 1, 'sell_price' => 1, 'stock' => 1]);

        foreach ([
            ['GET', "suppliers/{$id}"], ['PUT', "suppliers/{$id}", ['name' => 'x']], ['DELETE', "suppliers/{$id}"],
            ['GET', "purchase-orders/{$id}"], ['POST', "purchase-orders/{$id}/place"], ['POST', "purchase-orders/{$id}/cancel"],
            ['GET', "goods-receivings/{$id}"],
            ['GET', "supplier-returns/{$id}"], ['POST', "supplier-returns/{$id}/complete"], ['POST', "supplier-returns/{$id}/cancel"],
            ['GET', "payables/{$id}"], ['POST', "payables/{$id}/pay", ['amount' => 1, 'paid_at' => '2027-01-01', 'method' => 'cash']], ['GET', "documents/payables/{$id}"],
            ['GET', "stock-opnames/{$id}"], ['PATCH', "stock-opnames/{$id}"], ['POST', "stock-opnames/{$id}/items", ['product_id' => $product->id]], ['POST', "stock-opnames/{$id}/finalize"],
            ['GET', "stock-transfers/{$id}"], ['POST', "stock-transfers/{$id}/send"], ['POST', "stock-transfers/{$id}/receive"], ['POST', "stock-transfers/{$id}/cancel"],
        ] as $call) {
            $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [])->assertStatus(404)->assertJsonPath('code', 'not_found');
        }

        $lines = [['product_id' => $product->id, 'qty_ordered' => 1, 'qty_returned' => 1, 'unit_price' => 1]];
        $this->postJson('/api/v1/purchase-orders', ['supplier_id' => $id, 'items' => $lines])->assertStatus(422)->assertJsonStructure(['errors' => ['supplier_id']]);
        $this->postJson('/api/v1/goods-receivings', ['purchase_order_id' => $id, 'items' => [['purchase_order_item_id' => $id, 'qty_received' => 1]]])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['purchase_order_id']]);
        $this->postJson('/api/v1/supplier-returns', ['payable_id' => $id, 'items' => $lines])->assertStatus(422)->assertJsonStructure(['errors' => ['payable_id']]);
        foreach (['suppliers', 'purchase-orders', 'goods-receivings', 'supplier-returns', 'payables', 'stock-opnames', 'stock-transfers'] as $list) {
            $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
        }

        $this->actingInTenant('stock-api-b');
        $this->assertSame(
            ['Asing', 'ordered', 'draft', 'draft', 'draft', 0.0],
            [Supplier::sole()->name, PurchaseOrder::sole()->status, SupplierReturn::sole()->status, StockOpname::sole()->status, StockTransfer::sole()->status, Payable::sole()->paid]
        );
    }
}
