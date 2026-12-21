<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\Table;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P4-06 (#39): a QR pre-order (checkout with a future pickup_at) queues immediately like any
 * other order, but stays off the kitchen screen (P4-05) and the public queue display (P4-04)
 * until its pickup time arrives.
 */
class PreOrderQueueTest extends TestCase
{
    public function test_a_pre_order_is_hidden_from_the_kitchen_and_queue_display_until_its_pickup_time(): void
    {
        Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'kitchen-access', 'guard_name' => 'web']);

        // Built in the tenant's own timezone: the service reads a timezone-naive pickup_at
        // as the tenant's wall-clock time (same as a customer typing a time on the QR menu).
        $transaction = $this->checkoutWithPickupAt(now(tenant('timezone'))->addHours(3)->format('Y-m-d H:i'));
        $transaction->update(['payment_status' => 'paid']);
        $display = FnbQueueDisplay::create(['outlet_id' => Outlet::default()->id, 'token' => Str::random(40)]);

        $kitchenUser = User::factory()->create();
        $kitchenUser->givePermissionTo(['dashboard-access', 'kitchen-access']);

        $this->actingAs($kitchenUser)->getJson(route('kitchen.data'))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/queue-display/'.$display->token)
            ->assertOk()->assertJsonPath('data.processing', []);

        // Its pickup time has now arrived.
        FnbOrderQueue::where('transaction_id', $transaction->id)->update(['pickup_at' => now()->subMinute()]);

        $this->actingAs($kitchenUser)->getJson(route('kitchen.data'))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/queue-display/'.$display->token)
            ->assertOk()->assertJsonCount(1, 'data.processing');
    }

    public function test_an_order_placed_without_a_pickup_time_appears_immediately(): void
    {
        Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'kitchen-access', 'guard_name' => 'web']);

        $transaction = $this->checkoutWithPickupAt(null);
        $transaction->update(['payment_status' => 'paid']);

        $kitchenUser = User::factory()->create();
        $kitchenUser->givePermissionTo(['dashboard-access', 'kitchen-access']);

        $this->actingAs($kitchenUser)->getJson(route('kitchen.data'))
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_timezone_naive_pickup_time_is_read_as_the_tenants_own_time(): void
    {
        // Far enough ahead of the real clock to always satisfy the checkout's after:now rule.
        $future = now()->addYears(2)->format('Y-m-d').' 20:00:00';

        $transaction = $this->checkoutWithPickupAt($future);

        $pickupAt = FnbOrderQueue::where('transaction_id', $transaction->id)->value('pickup_at');
        $expected = Carbon::parse($future, 'Asia/Jakarta');

        $this->assertTrue(Carbon::parse($pickupAt)->equalTo($expected), 'Asia/Jakarta is the tenant default timezone; 20:00 there is 13:00 UTC, not 20:00 UTC.');
    }

    private function checkoutWithPickupAt(?string $pickupAt): Transaction
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => 'Menu Pre-order', 'description' => 'Menu QR', 'buy_price' => 6000, 'sell_price' => 15000, 'stock' => 50,
        ]);
        $table = Table::create([
            'outlet_id' => Outlet::default()->id,
            'name' => 'Meja '.Str::random(6), 'slug' => 'meja-'.Str::lower(Str::random(8)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()->json('data.session.session_uuid');

        $payload = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'];
        if ($pickupAt !== null) {
            $payload['pickup_at'] = $pickupAt;
        }

        $response = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), $payload)->assertOk();

        return Transaction::where('invoice', $response->json('data.invoice'))->sole();
    }
}
