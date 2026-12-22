<?php

namespace Tests\Feature\Core\Inventory;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-03 (ADR-0004): stock transfers between outlets. Draft -> in_transit (out mutation at the
 * source) -> completed (in mutation at the destination), or cancelled while still draft.
 */
class StockTransferTest extends TestCase
{
    private Outlet $source;

    private Outlet $destination;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'stock-transfers-access',
            'stock-transfers-create',
            'stock-transfers-send',
            'stock-transfers-receive',
            'stock-transfers-cancel',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->source = Outlet::default();
        $this->destination = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
    }

    public function test_a_transfer_moves_stock_out_at_the_source_and_in_at_the_destination_when_sent_and_received(): void
    {
        $product = $this->product(stock: 50);
        $sourceUser = $this->userAt($this->source, ['stock-transfers-access', 'stock-transfers-create', 'stock-transfers-send']);
        $destUser = $this->userAt($this->destination, ['stock-transfers-access', 'stock-transfers-receive']);

        $sourceSession = [ResolveCurrentOutlet::SESSION_KEY => $this->source->id];
        $destSession = [ResolveCurrentOutlet::SESSION_KEY => $this->destination->id];

        $response = $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.store'), [
            'to_outlet_id' => $this->destination->id,
            'notes' => 'Pemerataan stok',
            'items' => [['product_id' => $product->id, 'qty' => 10]],
        ]);

        $transfer = StockTransfer::sole();
        $response->assertRedirect(route('stock-transfers.show', $transfer));
        $this->assertSame('draft', $transfer->status);
        $this->assertSame($this->source->id, $transfer->from_outlet_id);
        $this->assertSame($this->destination->id, $transfer->to_outlet_id);
        $this->assertStringStartsWith('TRF-', $transfer->code);

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.send', $transfer))
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $product->refresh();
        $this->assertSame('in_transit', $transfer->status);
        $this->assertSame($sourceUser->id, $transfer->sent_by);
        $this->assertSame(40, $product->stockAt($this->source->id));
        $this->assertSame(0, $product->stockAt($this->destination->id));
        // products.stock is the sum over outlets (ADR-0004): while in transit the 10 units are
        // in neither outlet's ledger, so the tenant-wide total is correctly down by 10 too.
        $this->assertSame(40, (int) $product->stock);

        $out = StockMutation::where('reference_type', 'stock_transfer')->where('mutation_type', 'out')->sole();
        $this->assertSame($this->source->id, $out->outlet_id);
        $this->assertSame([50, 40], [(int) $out->stock_before, (int) $out->stock_after]);

        $this->actingAs($destUser)->withSession($destSession)
            ->post(route('stock-transfers.receive', $transfer))
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $product->refresh();
        $this->assertSame('completed', $transfer->status);
        $this->assertSame($destUser->id, $transfer->received_by);
        $this->assertSame(40, $product->stockAt($this->source->id));
        $this->assertSame(10, $product->stockAt($this->destination->id));
        $this->assertSame(50, (int) $product->stock);

        $in = StockMutation::where('reference_type', 'stock_transfer')->where('mutation_type', 'in')->sole();
        $this->assertSame($this->destination->id, $in->outlet_id);
        $this->assertSame([0, 10], [(int) $in->stock_before, (int) $in->stock_after]);
    }

    public function test_sending_fails_when_the_source_outlet_does_not_have_enough_stock(): void
    {
        $product = $this->product(stock: 5);
        $sourceUser = $this->userAt($this->source, ['stock-transfers-access', 'stock-transfers-create', 'stock-transfers-send']);
        $sourceSession = [ResolveCurrentOutlet::SESSION_KEY => $this->source->id];

        $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.store'), [
            'to_outlet_id' => $this->destination->id,
            'items' => [['product_id' => $product->id, 'qty' => 10]],
        ]);
        $transfer = StockTransfer::sole();

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.send', $transfer))
            ->assertSessionHasErrors('items');

        $transfer->refresh();
        $this->assertSame('draft', $transfer->status);
        $this->assertSame(0, StockMutation::where('reference_type', 'stock_transfer')->count());
    }

    public function test_only_the_source_outlet_can_send_and_only_the_destination_can_receive(): void
    {
        $product = $this->product(stock: 50);
        $sourceUser = $this->userAt($this->source, ['stock-transfers-access', 'stock-transfers-create', 'stock-transfers-send', 'stock-transfers-receive']);
        $destUser = $this->userAt($this->destination, ['stock-transfers-access', 'stock-transfers-send', 'stock-transfers-receive']);
        $sourceSession = [ResolveCurrentOutlet::SESSION_KEY => $this->source->id];
        $destSession = [ResolveCurrentOutlet::SESSION_KEY => $this->destination->id];

        $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.store'), [
            'to_outlet_id' => $this->destination->id,
            'items' => [['product_id' => $product->id, 'qty' => 10]],
        ]);
        $transfer = StockTransfer::sole();

        $this->actingAs($destUser)->withSession($destSession)
            ->post(route('stock-transfers.send', $transfer))
            ->assertForbidden();

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.send', $transfer))
            ->assertSessionHasNoErrors();

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.receive', $transfer))
            ->assertForbidden();
    }

    public function test_a_draft_transfer_can_be_cancelled_without_touching_stock(): void
    {
        $product = $this->product(stock: 50);
        $sourceUser = $this->userAt($this->source, ['stock-transfers-access', 'stock-transfers-create', 'stock-transfers-cancel']);
        $sourceSession = [ResolveCurrentOutlet::SESSION_KEY => $this->source->id];

        $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.store'), [
            'to_outlet_id' => $this->destination->id,
            'items' => [['product_id' => $product->id, 'qty' => 10]],
        ]);
        $transfer = StockTransfer::sole();

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.cancel', $transfer))
            ->assertSessionHasNoErrors();

        $transfer->refresh();
        $product->refresh();
        $this->assertSame('cancelled', $transfer->status);
        $this->assertSame($sourceUser->id, $transfer->cancelled_by);
        $this->assertSame(50, $product->stockAt($this->source->id));
        $this->assertSame(0, StockMutation::where('reference_type', 'stock_transfer')->count());
    }

    public function test_a_transfer_already_sent_cannot_be_cancelled(): void
    {
        $product = $this->product(stock: 50);
        $sourceUser = $this->userAt($this->source, ['stock-transfers-access', 'stock-transfers-create', 'stock-transfers-send', 'stock-transfers-cancel']);
        $sourceSession = [ResolveCurrentOutlet::SESSION_KEY => $this->source->id];

        $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.store'), [
            'to_outlet_id' => $this->destination->id,
            'items' => [['product_id' => $product->id, 'qty' => 10]],
        ]);
        $transfer = StockTransfer::sole();

        $this->actingAs($sourceUser)->withSession($sourceSession)->post(route('stock-transfers.send', $transfer));

        $this->actingAs($sourceUser)->withSession($sourceSession)
            ->post(route('stock-transfers.cancel', $transfer))
            ->assertSessionHasErrors('stock_transfer');

        $transfer->refresh();
        $this->assertSame('in_transit', $transfer->status);
    }

    public function test_stock_transfer_routes_need_the_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('stock-transfers.index'))->assertForbidden();
    }

    private function userAt(Outlet $outlet, array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $outlet->users()->attach($user->id);

        return $user;
    }

    private function product(int $stock): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => 60000,
            'stock' => $stock,
        ]);
    }
}
