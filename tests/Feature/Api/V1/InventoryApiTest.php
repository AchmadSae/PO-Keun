<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.5 (#148): stock counts, stock history and transfers over /api/v1. */
class InventoryApiTest extends TestCase
{
    private const PERMISSIONS = [
        'stock-opnames-access', 'stock-opnames-create', 'stock-opnames-finalize', 'stock-mutations-access', 'product-batches-access',
        'stock-transfers-access', 'stock-transfers-create', 'stock-transfers-send', 'stock-transfers-receive', 'stock-transfers-cancel',
        'goods-receivings-access', 'goods-receivings-create',
    ];

    private Outlet $main;

    private Outlet $branch;

    private Outlet $other;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->main = Outlet::default();
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $this->other = Outlet::create(['code' => 'LAIN', 'name' => 'Lain']);
        $user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        foreach ([$this->main, $this->branch, $this->other] as $outlet) {
            $outlet->users()->attach($user->id);
        }
        $this->actingAs($user);
    }

    public function test_a_stock_count_corrects_the_stock_once(): void
    {
        $product = $this->product(stock: 10);

        $id = $this->postJson('/api/v1/stock-opnames', ['notes' => 'Akhir bulan'])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $url = "/api/v1/stock-opnames/{$id}";
        $item = $this->postJson("{$url}/items", ['product_id' => $product->id])
            ->assertCreated()->assertJsonPath('data.items.0.system_stock', 10)->json('data.items.0.id');
        $this->postJson("{$url}/items", ['product_id' => $product->id])->assertStatus(422)->assertJsonStructure(['errors' => ['product_id']]);

        $this->patchJson("{$url}/items/{$item}", ['physical_stock' => 8])->assertStatus(422)->assertJsonStructure(['errors' => ['adjustment_reason']]);
        $this->patchJson("{$url}/items/{$item}", ['physical_stock' => 8, 'adjustment_reason' => 'Rusak'])->assertOk()->assertJsonPath('data.items.0.difference', -2);
        $this->patchJson($url, ['notes' => 'Diubah'])->assertOk()->assertJsonPath('data.notes', 'Diubah');

        $this->postJson("{$url}/finalize")->assertOk()->assertJsonPath('data.status', 'finalized');
        $this->postJson("{$url}/finalize")->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['stock_opname']]);
        $this->patchJson("{$url}/items/{$item}", ['physical_stock' => 1, 'adjustment_reason' => 'x'])->assertStatus(422);

        $this->assertSame(8, $product->refresh()->stockAt($this->main->id));
        $this->assertSame(1, StockMutation::where('reference_type', 'stock_opname')->count());
        $this->getJson("/api/v1/stock-mutations?product_id={$product->id}&mutation_type=adjustment")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.stock_after', 8);
        $this->getJson('/api/v1/stock-opnames?status=finalized&search=Diubah')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.items_count', 1);
    }

    public function test_a_transfer_moves_the_same_quantity_from_one_outlet_to_the_other(): void
    {
        $product = $this->product(stock: 50);

        $this->getJson('/api/v1/stock-transfers/outlets')->assertOk()->assertJsonMissing(['id' => $this->main->id])->assertJsonFragment(['id' => $this->branch->id]);
        $id = $this->postJson('/api/v1/stock-transfers', $this->transfer($product, 10))->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->postJson("/api/v1/stock-transfers/{$id}/receive")->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->postJson("/api/v1/stock-transfers/{$id}/send")->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->postJson("/api/v1/stock-transfers/{$id}/send")->assertStatus(422);
        $this->postJson("/api/v1/stock-transfers/{$id}/cancel")->assertStatus(422);

        $this->at($this->branch);
        $this->postJson("/api/v1/stock-transfers/{$id}/receive")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/v1/stock-transfers/{$id}/receive")->assertStatus(422);
        $this->getJson("/api/v1/inventory/products?search={$product->sku}")->assertOk()->assertJsonPath('data.0.stock', 10);

        $product->refresh();
        $this->assertSame([40, 10, 50], [$product->stockAt($this->main->id), $product->stockAt($this->branch->id), (int) $product->stock]);
    }

    public function test_a_transfer_cannot_send_more_than_the_stock_also_when_split_over_lines(): void
    {
        $product = $this->product(stock: 10);

        foreach ([[11], [6, 6]] as $quantities) {
            $id = $this->postJson('/api/v1/stock-transfers', $this->transfer($product, ...$quantities))->assertCreated()->json('data.id');
            $this->postJson("/api/v1/stock-transfers/{$id}/send")->assertStatus(422)->assertJsonStructure(['errors' => ['items']]);
            $this->assertSame('draft', StockTransfer::findOrFail($id)->status);
        }
        $this->assertSame(10, $product->refresh()->stockAt($this->main->id));

        $this->postJson("/api/v1/stock-transfers/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/stock-transfers/{$id}/send")->assertStatus(422);
        $this->other->update(['active' => false]);
        foreach ([$this->main->id, $this->other->id] as $destination) {
            $this->postJson('/api/v1/stock-transfers', [...$this->transfer($product, 1), 'to_outlet_id' => $destination])
                ->assertStatus(422)->assertJsonStructure(['errors' => ['to_outlet_id']]);
        }
    }

    public function test_records_of_another_outlet_are_not_found(): void
    {
        $product = $this->product(stock: 5);
        $opname = $this->postJson('/api/v1/stock-opnames')->json('data.id');
        $item = $this->postJson("/api/v1/stock-opnames/{$opname}/items", ['product_id' => $product->id])->json('data.items.0.id');
        $transfer = $this->postJson('/api/v1/stock-transfers', $this->transfer($product, 1))->json('data.id');

        $this->at($this->other);
        foreach ([
            ['GET', "stock-opnames/{$opname}"], ['PATCH', "stock-opnames/{$opname}"], ['POST', "stock-opnames/{$opname}/finalize"],
            ['POST', "stock-opnames/{$opname}/items", ['product_id' => $product->id]], ['PATCH', "stock-opnames/{$opname}/items/{$item}", ['physical_stock' => 5]],
            ['GET', "stock-transfers/{$transfer}"], ['POST', "stock-transfers/{$transfer}/send"], ['POST', "stock-transfers/{$transfer}/receive"], ['POST', "stock-transfers/{$transfer}/cancel"],
        ] as $call) {
            $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [])->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        foreach (['stock-opnames', 'stock-mutations', 'stock-transfers'] as $list) {
            $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->assertSame('draft', StockOpname::withoutOutletScope()->findOrFail($opname)->status);
    }

    public function test_an_item_of_another_count_is_not_found(): void
    {
        $first = $this->postJson('/api/v1/stock-opnames')->json('data.id');
        $item = $this->postJson("/api/v1/stock-opnames/{$first}/items", ['product_id' => $this->product(stock: 1)->id])->json('data.items.0.id');
        $second = $this->postJson('/api/v1/stock-opnames')->json('data.id');

        $this->patchJson("/api/v1/stock-opnames/{$second}/items/{$item}", ['physical_stock' => 1])->assertNotFound();
    }

    public function test_every_action_needs_its_permission(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([
            ['GET', 'inventory/products'], ['GET', 'stock-mutations'], ['GET', 'product-batches'], ['GET', 'stock-opnames'], ['POST', 'stock-opnames'],
            ['GET', 'stock-transfers'], ['GET', 'stock-transfers/outlets'], ['POST', 'stock-transfers'], ['GET', 'goods-receivings'], ['POST', 'goods-receivings'],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
    }

    private function at(Outlet $outlet): void
    {
        $this->withSession([ResolveCurrentOutlet::SESSION_KEY => $outlet->id]);
    }

    private function transfer(Product $product, int ...$quantities): array
    {
        return [
            'to_outlet_id' => $this->branch->id,
            'items' => array_map(fn (int $qty) => ['product_id' => $product->id, 'qty' => $qty], $quantities),
        ];
    }

    private function product(int $stock): Product
    {
        $category = Category::firstOrCreate(['name' => 'Umum'], ['description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'barcode' => 'B-'.Str::random(10), 'sku' => 'S-'.Str::random(10), 'title' => 'Teh',
            'category_id' => $category->id, 'buy_price' => 2000, 'sell_price' => 5000, 'stock' => $stock,
        ]);
    }
}
