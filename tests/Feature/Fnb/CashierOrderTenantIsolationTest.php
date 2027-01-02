<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbCartLine;
use App\Domain\Fnb\Models\FnbCartOrder;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-07.2 (#153): modifiers, tables and cart orders of another tenant cannot be used, read or
 * changed. Switches tenants, so dedicated tenants without a wrapping transaction.
 */
class CashierOrderTenantIsolationTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_another_tenants_modifiers_tables_and_orders_are_out_of_reach(): void
    {
        $this->createBareTenant('cashier-order-b');
        $this->createBareTenant('cashier-order-a');

        // Ids that exist only in tenant B.
        $this->actingInTenant('cashier-order-b');
        [$productB, $modifierB, $tableB] = $this->catalog(random_int(500000, 900000));
        $this->signIn();
        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $tableB])->assertOk();
        $this->post('/api/v1/cart/items', ['product_id' => $productB, 'qty' => 1, 'modifier_ids' => [$modifierB], 'note' => 'Milik B'])->assertCreated();
        $hold = $this->post('/api/v1/held-carts')->assertCreated()->json('data.hold_id');

        $this->actingInTenant('cashier-order-a');
        [$productA] = $this->catalog(random_int(1000000, 1400000));
        $this->signIn();
        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $tableB])->assertStatus(422)->assertJsonStructure(['errors' => ['table_id']]);
        $this->post('/api/v1/cart/items', ['product_id' => $productA, 'qty' => 1, 'modifier_ids' => [$modifierB]])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['modifier_ids']]);
        $this->assertNotContains($tableB, array_column($this->get('/api/v1/pos/context')->assertOk()->json('data.tables'), 'id'));
        $this->get('/api/v1/cart')->assertOk()->assertJsonPath('data.order', null)->assertJsonCount(0, 'data.items');
        $this->get('/api/v1/held-carts')->assertOk()->assertJsonCount(0, 'data');
        $this->post("/api/v1/held-carts/{$hold}/resume")->assertNotFound();
        $this->delete("/api/v1/held-carts/{$hold}")->assertNotFound();

        $this->actingInTenant('cashier-order-b');
        $this->assertSame($tableB, FnbCartOrder::withoutOutletScope()->where('hold_id', $hold)->sole()->table_id);
        $this->assertTrue(FnbCartLine::where('note', 'Milik B')->exists());
    }

    /** @return array{0: int, 1: int, 2: int} product, modifier and table id, from $id up */
    private function catalog(int $id): array
    {
        $category = Category::create(['name' => 'Kat '.Str::random(6), 'description' => 'Uji', 'image' => 'c.png']);
        $product = new Product([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::random(10), 'sku' => 'S-'.Str::random(10),
            'title' => 'Produk uji', 'description' => 'Uji', 'buy_price' => 1, 'sell_price' => 10000, 'stock' => 20,
        ]);
        $product->forceFill(['id' => $id])->save();
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => false]);
        $group->products()->attach($product);
        $group->modifiers()->make(['name' => 'Keju', 'price_delta' => 1000, 'is_active' => true])->forceFill(['id' => $id])->save();
        (new Table([
            'outlet_id' => Outlet::default()->id, 'name' => 'Meja uji', 'slug' => 'meja-'.Str::lower(Str::random(8)),
            'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'status' => Table::STATUS_AVAILABLE,
        ]))->forceFill(['id' => $id])->save();

        return [$id, $id, $id];
    }

    private function signIn(): void
    {
        Permission::findOrCreate('transactions-access', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $cashier = User::factory()->create()->givePermissionTo('transactions-access');
        CashierShift::create([
            'outlet_id' => Outlet::default()->id, 'user_id' => $cashier->id, 'opened_by' => $cashier->id, 'opened_at' => now(),
            'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
        ]);
        auth()->forgetGuards();
        $this->actingAs($cashier);
    }
}
