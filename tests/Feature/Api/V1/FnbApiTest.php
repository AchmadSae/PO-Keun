<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-06.8 (#151): tables, reservations, modifiers, kitchen, queue display and public QR ordering over /api/v1. */
class FnbApiTest extends TestCase
{
    private const PERMISSIONS = [
        'tables-access', 'tables-create', 'tables-update', 'reservations-access', 'reservations-create', 'reservations-update',
        'modifiers-access', 'modifiers-create', 'modifiers-update', 'modifiers-delete', 'kitchen-access',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    public function test_tables_and_their_qr_codes_are_managed(): void
    {
        $this->signIn();
        $table = $this->postJson('/api/v1/tables', ['name' => 'Meja 1', 'capacity' => 4, 'location' => 'Teras'])
            ->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.has_open_session', false)->json('data');
        $this->assertStringEndsWith('/order/'.$table['qr_uuid'], $table['order_url']);
        $this->postJson('/api/v1/tables', ['name' => 'Meja 1'])->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['name']]);

        $url = "/api/v1/tables/{$table['id']}";
        $this->putJson($url, ['name' => 'Meja VIP', 'capacity' => 8])->assertOk()->assertJsonPath('data.capacity', 8)->assertJsonPath('data.qr_uuid', $table['qr_uuid']);
        $this->getJson('/api/v1/tables?search=vip&active=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get("{$url}/qr?format=png")->assertOk()->assertHeader('Content-Type', 'image/png');

        $session = $this->getJson("/api/v1/public/qr/{$table['qr_uuid']}")->assertOk()->json('data.session.session_uuid');
        $this->postJson("{$url}/deactivate")->assertStatus(422)->assertJsonStructure(['errors' => ['table']]);
        TableSession::query()->where('session_uuid', $session)->update(['status' => 'closed']);

        $this->postJson("{$url}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson('/api/v1/tables?active=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/public/qr/{$table['qr_uuid']}")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson("{$url}/activate")->assertOk()->assertJsonPath('data.is_active', true);

        $new = $this->postJson("{$url}/regenerate-qr")->assertOk()->json('data.qr_uuid');
        $this->getJson("/api/v1/public/qr/{$table['qr_uuid']}")->assertNotFound();
        $this->getJson("/api/v1/public/qr/{$new}")->assertOk();

        // Each change is logged once, also now that two clients share the service.
        foreach (['created', 'updated', 'deactivated', 'activated', 'qr_regenerated'] as $event) {
            $this->assertSame(1, AuditLog::query()->where('event', "table.{$event}")->count(), $event);
        }
    }

    public function test_reservations_are_made_listed_and_moved_through_their_status(): void
    {
        $this->signIn();
        $table = $this->table();
        $this->travelTo(Carbon::parse('2027-01-10 17:00', 'Asia/Jakarta'));
        $data = ['table_id' => $table->id, 'customer_name' => 'Budi', 'phone' => '0812', 'party_size' => 2];

        $id = $this->postJson('/api/v1/reservations', [...$data, 'reserved_at' => '2027-01-11T01:00:00+07:00'])
            ->assertCreated()->assertJsonPath('data.status', 'booked')->assertJsonPath('data.table.name', $table->name)->json('data.id');
        $this->assertSame('2027-01-10 18:00', FnbReservation::findOrFail($id)->reserved_at->format('Y-m-d H:i'));
        $this->postJson('/api/v1/reservations', [...$data, 'reserved_at' => '2027-01-11 01:30'])->assertStatus(422)->assertJsonStructure(['errors' => ['reserved_at']]);

        // Filter days are the tenant's: 01:00 in Jakarta is still the 10th in UTC.
        $this->getJson('/api/v1/reservations?from=2027-01-11&to=2027-01-11')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/reservations?to=2027-01-10')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/reservations/tables')->assertOk()->assertJsonPath('data.0.id', $table->id);

        $this->patchJson("/api/v1/reservations/{$id}/status", ['status' => 'seated'])->assertOk()->assertJsonPath('data.status', 'seated');
        $this->patchJson("/api/v1/reservations/{$id}/status", ['status' => 'cancelled'])->assertStatus(422)->assertJsonStructure(['errors' => ['status']]);
        $this->getJson('/api/v1/reservations?status=booked')->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertSame(1, AuditLog::query()->where('event', 'fnb_reservation.created')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'fnb_reservation.status_changed')->count());
    }

    public function test_a_time_that_has_passed_in_the_tenants_timezone_is_refused(): void
    {
        $this->signIn();
        $table = $this->table();
        $this->travelTo(Carbon::parse('2027-01-10 17:00', 'Asia/Jakarta'));
        // Five hours ago in Jakarta, yet later than 10:00 UTC: both clients accepted it.
        $data = ['table_id' => $table->id, 'customer_name' => 'Budi', 'phone' => '0812', 'party_size' => 2, 'reserved_at' => '2027-01-10 12:00'];

        $this->postJson('/dashboard/reservations', $data)->assertStatus(422)->assertJsonValidationErrors('reserved_at');
        $this->postJson('/api/v1/reservations', $data)->assertStatus(422)->assertJsonValidationErrors('reserved_at');
        $this->assertSame(0, FnbReservation::query()->count());

        $order = ['items' => [['product_id' => $this->product()->id, 'qty' => 1]], 'payment_method' => 'cash', 'pickup_at' => '2027-01-10 12:00'];
        $session = $this->sessionAt($table);
        $this->postJson("/api/qr/{$session}/checkout", $order)->assertStatus(422)->assertJsonValidationErrors('pickup_at');
        $this->postJson("/api/v1/public/table-sessions/{$session}/checkout", $order)->assertStatus(422)->assertJsonValidationErrors('pickup_at');
        $this->postJson("/api/v1/public/table-sessions/{$session}/checkout", [...$order, 'pickup_at' => '2027-01-10 18:00'])->assertCreated();
        $this->assertSame('2027-01-10 11:00', FnbOrderQueue::query()->sole()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_modifier_groups_are_managed_and_shown_on_the_menu(): void
    {
        $this->signIn();
        $product = $this->product();
        $data = ['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => true, 'modifiers' => [['name' => 'Keju', 'price_delta' => 2000]], 'product_ids' => [$product->id]];

        $this->getJson('/api/v1/modifier-groups/products?search=KOPI')->assertOk()->assertJsonPath('data.0.id', $product->id);
        $id = $this->postJson('/api/v1/modifier-groups', $data)->assertCreated()
            ->assertJsonPath('data.min_select', 1)->assertJsonPath('data.modifiers.0.price_delta', 2000)->assertJsonPath('data.products.0.id', $product->id)->json('data.id');
        $this->getJson('/api/v1/modifier-groups?search=top')->assertOk()->assertJsonPath('data.0.modifiers_count', 1)->assertJsonPath('data.0.products_count', 1)->assertJsonMissingPath('data.0.modifiers');
        $this->postJson('/api/v1/modifier-groups', [...$data, 'min_select' => 2])->assertStatus(422)->assertJsonStructure(['errors' => ['max_select']]);

        $this->putJson("/api/v1/modifier-groups/{$id}", [...$data, 'modifiers' => [['name' => 'Keju', 'price_delta' => 3000], ['name' => 'Telur', 'price_delta' => 4000, 'is_active' => false]]])
            ->assertOk()->assertJsonCount(2, 'data.modifiers')->assertJsonPath('data.modifiers.0.price_delta', 3000);
        $this->getJson("/api/v1/modifier-groups/{$id}")->assertOk()->assertJsonCount(2, 'data.modifiers');

        $session = $this->sessionAt($this->table());
        $menu = "/api/v1/public/table-sessions/{$session}/menu";
        $this->getJson($menu)->assertOk()->assertJsonCount(1, 'data.categories.0.products.0.modifier_groups.0.modifiers');
        $this->postJson("/api/v1/public/table-sessions/{$session}/checkout", ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'])
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed');

        $this->deleteJson("/api/v1/modifier-groups/{$id}")->assertNoContent();
        $this->getJson("/api/v1/modifier-groups/{$id}")->assertNotFound();
        $this->getJson($menu)->assertOk()->assertJsonCount(0, 'data.categories.0.products.0.modifier_groups');
        $this->assertSame(3, AuditLog::query()->where('event', 'like', 'modifier_group.%')->count());
    }

    public function test_a_printed_qr_code_leads_to_an_order_the_kitchen_and_the_screen_show(): void
    {
        $product = $this->product();
        $table = $this->table();

        $open = $this->getJson("/api/v1/public/qr/{$table->qr_uuid}")->assertOk()
            ->assertJsonPath('data.table', ['id' => $table->id, 'name' => $table->name, 'location' => null])->assertJsonPath('data.payment_gateways', [])->assertJsonMissingPath('data.table.qr_uuid');
        $session = $open->json('data.session.session_uuid');
        // The old path and the new one open the same session.
        $this->getJson("/api/qr/{$table->qr_uuid}")->assertOk()->assertJsonPath('data.session.session_uuid', $session);
        $this->getJson("/api/v1/public/table-sessions/{$session}/menu")->assertOk()->assertJsonPath('data.categories.0.products.0.price', 15000);

        $checkout = "/api/v1/public/table-sessions/{$session}/checkout";
        $items = [['product_id' => $product->id, 'qty' => 2, 'price' => 1]];
        foreach (['midtrans', 'salah'] as $method) {
            $this->postJson($checkout, ['items' => $items, 'payment_method' => $method])->assertStatus(422)->assertJsonStructure(['errors' => ['payment_method']]);
        }
        // Nobody vouches for an anonymous customer, so a customer_id is ignored.
        $order = $this->postJson($checkout, ['items' => $items, 'grand_total' => 1, 'payment_method' => 'cash', 'customer_id' => 1])
            ->assertCreated()->assertJsonPath('data.grand_total', 30000)->assertJsonPath('data.payment_url', null)->json('data');
        $transaction = Transaction::query()->where('invoice', $order['invoice'])->sole();
        $this->assertNull($transaction->customer_id);
        $this->getJson("/api/v1/public/orders/{$order['order_token']}")->assertOk()->assertJsonPath('data.payment_status', 'pending')->assertJsonPath('data.items.0.qty', 2);

        $this->signIn();
        $this->getJson('/api/v1/kitchen/orders')->assertOk()->assertJsonPath('data', []);
        $transaction->update(['payment_status' => 'paid']);
        $queue = $this->getJson('/api/v1/kitchen/orders')->assertOk()->assertJsonPath('data.0.invoice', $order['invoice'])->json('data.0');

        $status = "/api/v1/kitchen/orders/{$queue['id']}/status";
        $this->patchJson($status, ['status' => 'ready'])->assertStatus(422)->assertJsonStructure(['errors' => ['status']]);
        $this->patchJson($status, ['status' => 'preparing'])->assertOk()->assertJsonPath('data', ['id' => $queue['id'], 'status' => 'preparing']);

        $this->getJson('/api/v1/queue-display')->assertOk()->assertJsonPath('data.token', null);
        $old = $this->postJson('/api/v1/queue-display/token')->assertCreated()->json('data.token');
        $this->getJson("/api/v1/public/queue-display/{$old}")->assertOk()->assertJsonPath('data.processing', [$queue['queue_number']]);
        $this->patchJson($status, ['status' => 'ready'])->assertOk();

        $new = $this->postJson('/api/v1/queue-display/token')->assertCreated()->json('data');
        $this->assertStringEndsWith('/queue-display/'.$new['token'], $new['url']);
        $this->getJson('/api/v1/queue-display')->assertOk()->assertJsonPath('data', $new);
        $this->getJson("/api/v1/public/queue-display/{$old}")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson("/api/v1/public/queue-display/{$new['token']}")->assertOk()->assertJsonPath('data.ready', [$queue['queue_number']]);
        $this->assertStringNotContainsString($new['token'], AuditLog::query()->where('event', 'fnb_queue_display.token_issued')->get()->toJson());
    }

    public function test_an_unknown_expired_or_closed_session_has_its_own_answer(): void
    {
        $product = $this->product();
        $session = $this->sessionAt($this->table());
        $order = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'];
        $url = "/api/v1/public/table-sessions/{$session}";

        $this->getJson('/api/v1/public/table-sessions/'.Str::uuid().'/menu')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/public/orders/salah')->assertNotFound()->assertJsonPath('code', 'not_found');

        TableSession::query()->update(['status' => 'paid']);
        $this->postJson("{$url}/checkout", $order)->assertStatus(422)->assertJsonPath('code', 'table_session_closed');
        TableSession::query()->update(['status' => 'ordering', 'expires_at' => now()->subMinute()]);
        $this->getJson("{$url}/menu")->assertStatus(410)->assertJsonPath('code', 'table_session_expired');
        $this->postJson("{$url}/checkout", $order)->assertStatus(410);
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_records_of_another_outlet_cannot_be_read_or_changed(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $table = $this->table($branch);
        $product = $this->product();
        ProductOutletSetting::updateOrCreate(['product_id' => $product->id, 'outlet_id' => $branch->id], ['stock' => 5, 'sell_price' => 9000, 'available' => true]);
        $order = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash'];

        // The QR code belongs to the branch, and so do its price and order.
        $session = $this->sessionAt($table);
        $invoice = $this->postJson("/api/v1/public/table-sessions/{$session}/checkout", $order)->assertCreated()->assertJsonPath('data.grand_total', 9000)->json('data.invoice');
        $sale = Transaction::withoutOutletScope()->where('invoice', $invoice)->sole();
        $sale->update(['payment_status' => 'paid']);
        $this->assertSame($branch->id, $sale->outlet_id);
        $queue = FnbOrderQueue::withoutOutletScope()->where('transaction_id', $sale->id)->sole();
        $display = FnbQueueDisplay::create(['outlet_id' => $branch->id, 'token' => Str::random(40)]);
        $reservation = FnbReservation::create(['outlet_id' => $branch->id, 'table_id' => $table->id, 'customer_name' => 'Ani', 'phone' => '08', 'party_size' => 2, 'reserved_at' => now()->addDay(), 'duration_minutes' => 90, 'status' => 'booked']);

        $this->signIn();
        foreach (['tables', 'reservations', 'reservations/tables', 'kitchen/orders'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertOk()->assertJsonCount(0, 'data');
        }
        $this->getJson('/api/v1/queue-display')->assertOk()->assertJsonPath('data.token', null);
        $this->putJson("/api/v1/tables/{$table->id}", ['name' => 'Diambil'])->assertNotFound();
        foreach (['deactivate', 'activate', 'regenerate-qr'] as $action) {
            $this->postJson("/api/v1/tables/{$table->id}/{$action}")->assertNotFound();
        }
        $this->getJson("/api/v1/tables/{$table->id}/qr")->assertNotFound();
        $this->patchJson("/api/v1/reservations/{$reservation->id}/status", ['status' => 'cancelled'])->assertNotFound();
        $this->patchJson("/api/v1/kitchen/orders/{$queue->id}/status", ['status' => 'preparing'])->assertNotFound();
        $this->postJson('/api/v1/reservations', ['table_id' => $table->id, 'customer_name' => 'Budi', 'phone' => '08', 'party_size' => 2, 'reserved_at' => now()->addDays(3)->toIso8601String()])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['table_id']]);
        $this->postJson('/api/v1/queue-display/token')->assertCreated();
        $this->assertSame($display->token, $display->fresh()->token);
    }

    public function test_every_endpoint_needs_its_permission_and_a_login(): void
    {
        $table = $this->table();
        $calls = [
            ['GET', 'tables'], ['POST', 'tables'], ['PUT', "tables/{$table->id}"], ['POST', "tables/{$table->id}/deactivate"], ['POST', "tables/{$table->id}/activate"],
            ['POST', "tables/{$table->id}/regenerate-qr"], ['GET', "tables/{$table->id}/qr"], ['GET', 'reservations'], ['POST', 'reservations'], ['GET', 'reservations/tables'],
            ['GET', 'modifier-groups'], ['POST', 'modifier-groups'], ['GET', 'modifier-groups/products'], ['GET', 'kitchen/orders'], ['GET', 'queue-display'], ['POST', 'queue-display/token'],
        ];
        foreach ($calls as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }

        $this->actingAs(User::factory()->create());
        foreach ($calls as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
        // The kitchen reads the screen's link but does not replace it.
        $this->actingAs(User::factory()->create()->givePermissionTo('kitchen-access'));
        $this->getJson('/api/v1/queue-display')->assertOk();
        $this->postJson('/api/v1/queue-display/token')->assertForbidden();
    }

    public function test_a_shop_without_fnb_gets_404_in_public_and_403_when_signed_in(): void
    {
        $table = $this->table();
        $session = $this->sessionAt($table);
        $display = FnbQueueDisplay::create(['outlet_id' => Outlet::default()->id, 'token' => Str::random(40)]);
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $public = ["qr/{$table->qr_uuid}", "table-sessions/{$session}/menu", 'orders/apa-saja', "queue-display/{$display->token}"];
        $this->signIn();
        foreach ($public as $path) {
            $this->getJson("/api/v1/public/{$path}")->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        $this->postJson("/api/v1/public/table-sessions/{$session}/checkout", [])->assertNotFound();
        foreach (['tables', 'reservations', 'modifier-groups', 'kitchen/orders', 'queue-display'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'capability_unavailable');
        }
    }

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create()->givePermissionTo(self::PERMISSIONS));
    }

    private function table(?Outlet $outlet = null): Table
    {
        return Table::create(['outlet_id' => ($outlet ?? Outlet::default())->id, 'name' => 'Meja '.Str::random(5), 'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'status' => 'available']);
    }

    private function sessionAt(Table $table): string
    {
        return $this->getJson("/api/v1/public/qr/{$table->qr_uuid}")->assertOk()->json('data.session.session_uuid');
    }

    private function product(): Product
    {
        $category = Category::create(['name' => 'Minuman', 'description' => '-', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'BC-'.Str::random(10), 'sku' => 'SKU-'.Str::random(10),
            'title' => 'Kopi Susu', 'description' => '-', 'buy_price' => 8000, 'sell_price' => 15000, 'stock' => 20,
        ]);
    }
}
