<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\PublicOrderService;
use App\Domain\Fnb\Services\QueueDisplayService;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P4-05 (#38): the kitchen screen in the dashboard shows paid F&B orders for the active
 * outlet, oldest first, and lets a kitchen user move an order through
 * queued -> preparing -> ready -> served (or cancelled), with invalid transitions rejected,
 * every change audited, and the outlet/capability boundaries enforced.
 */
class KitchenDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'kitchen-access'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_only_paid_orders_for_the_active_outlet_show_up_oldest_first(): void
    {
        $product = $this->product(10000);
        $older = $this->orderAt(Outlet::default(), $product);
        $older->update(['payment_status' => 'paid']);
        usleep(1000);
        $newer = $this->orderAt(Outlet::default(), $product);
        $newer->update(['payment_status' => 'paid']);
        $this->orderAt(Outlet::default(), $product); // stays pending, must not show

        $served = $this->orderAt(Outlet::default(), $product);
        $served->update(['payment_status' => 'paid']);
        FnbOrderQueue::where('transaction_id', $served->id)->update(['status' => 'served']);

        $response = $this->actingAs($this->userWith(['kitchen-access']))
            ->getJson(route('kitchen.data'))->assertOk();

        $invoices = collect($response->json('data'))->pluck('invoice')->all();
        $this->assertSame([$older->invoice, $newer->invoice], $invoices, 'Oldest paid order first; pending and served orders are off-screen.');
    }

    public function test_items_and_modifiers_are_shown(): void
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => 'Kopi Susu', 'description' => 'Kopi Susu', 'buy_price' => 6000, 'sell_price' => 18000, 'stock' => 50,
        ]);
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => 0, 'max_select' => 2, 'is_required' => false]);
        $boba = Modifier::create(['modifier_group_id' => $group->id, 'name' => 'Boba', 'price_delta' => 5000, 'is_active' => true]);
        $group->products()->attach($product->id);

        $table = $this->tableAt(Outlet::default());
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->json('data.session.session_uuid');
        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$boba->id]]],
            'payment_method' => 'cash',
        ])->assertOk();
        Transaction::where('invoice', $checkout->json('data.invoice'))->update(['payment_status' => 'paid']);

        $response = $this->actingAs($this->userWith(['kitchen-access']))
            ->getJson(route('kitchen.data'))->assertOk();

        $response->assertJsonPath('data.0.items.0.product_title', 'Kopi Susu');
        $response->assertJsonPath('data.0.items.0.qty', 2);
        $response->assertJsonPath('data.0.items.0.modifiers.0.modifier_name', 'Boba');
    }

    public function test_only_the_valid_next_statuses_are_accepted(): void
    {
        $queue = $this->paidQueue(Outlet::default());
        $user = $this->userWith(['kitchen-access']);

        // queued cannot jump straight to ready.
        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'ready'])
            ->assertStatus(422);
        $this->assertSame('queued', $queue->fresh()->status);

        // queued -> preparing -> ready -> served is the valid path.
        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'preparing'])->assertOk();
        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'ready'])->assertOk();
        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'served'])->assertOk();
        $this->assertSame('served', $queue->fresh()->status);

        // served is terminal: it cannot go back to queued.
        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'queued'])
            ->assertStatus(422);
        $this->assertSame('served', $queue->fresh()->status);
    }

    public function test_a_status_change_is_audited(): void
    {
        $queue = $this->paidQueue(Outlet::default());
        $user = $this->userWith(['kitchen-access']);

        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'preparing'])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'fnb_order_queue.status_changed',
            'module' => 'kitchen',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_kitchen_change_is_immediately_visible_on_the_queue_display_and_public_order_status(): void
    {
        $queue = $this->paidQueue(Outlet::default());
        $transaction = $queue->transaction;

        $this->actingAs($this->userWith(['kitchen-access']))
            ->patchJson(route('kitchen.status.update', $queue), ['status' => 'preparing'])->assertOk();
        $this->actingAs($this->userWith(['kitchen-access']))
            ->patchJson(route('kitchen.status.update', $queue), ['status' => 'ready'])->assertOk();

        $queueDisplay = app(QueueDisplayService::class)->present(Outlet::default()->id);
        $this->assertCount(1, $queueDisplay['ready'], 'The kitchen change moved the order into "ready" on the public queue display.');
        $this->assertSame([], $queueDisplay['processing']);

        $publicStatus = app(PublicOrderService::class)->present($transaction->fresh());
        $this->assertSame('ready', $publicStatus['queue_status'], 'The customer status page reads the same fnb_order_queues.status.');

        unset($display);
    }

    public function test_a_user_of_another_outlet_cannot_change_an_order_of_a_different_outlet(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $queue = $this->paidQueue($branch);

        $user = $this->userAt(Outlet::default());

        $this->actingAs($user)->patchJson(route('kitchen.status.update', $queue), ['status' => 'preparing'])
            ->assertNotFound();
        $this->assertSame('queued', $queue->fresh()->status);
    }

    public function test_the_kitchen_screen_requires_the_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('dashboard-access');

        $this->actingAs($user)->get(route('kitchen.index'))->assertForbidden();
    }

    public function test_the_kitchen_screen_requires_the_capability_a_retail_profile_does_not_have(): void
    {
        $user = $this->userWith(['kitchen-access']);

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store', ['fnb', 'retail_store']);

        $this->actingAs($user)->get(route('kitchen.index'))->assertForbidden();
    }

    private function paidQueue(Outlet $outlet): FnbOrderQueue
    {
        $product = $this->product(10000);
        $transaction = $this->orderAt($outlet, $product);
        $transaction->update(['payment_status' => 'paid']);

        return FnbOrderQueue::withoutOutletScope()->where('transaction_id', $transaction->id)->sole();
    }

    private function orderAt(Outlet $outlet, Product $product): Transaction
    {
        $table = $this->tableAt($outlet);
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()->json('data.session.session_uuid');

        $response = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertOk();

        return Transaction::where('invoice', $response->json('data.invoice'))->sole();
    }

    private function tableAt(Outlet $outlet): Table
    {
        return Table::create([
            'outlet_id' => $outlet->id,
            'name' => 'Meja '.Str::random(6), 'slug' => 'meja-'.Str::lower(Str::random(8)), 'qr_uuid' => (string) Str::uuid(),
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

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }

    private function userAt(Outlet $outlet): User
    {
        $user = $this->userWith(['kitchen-access']);
        $outlet->users()->attach($user->id);

        return $user;
    }
}
