<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\QueueNumberFormatter;
use App\Domain\Platform\Models\TenantProfile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-04 (#37): the outlet's public queue-display screen shows only orders the customer
 * already paid for, split into "processing" (queued/preparing) and "ready", and never
 * crosses outlets. Cross-tenant isolation is covered separately in
 * QueueDisplayCrossTenantTest (it needs to switch tenants mid-test).
 */
class QueueDisplayTest extends TestCase
{
    public function test_pending_and_failed_orders_never_appear_on_the_screen(): void
    {
        $product = $this->product(10000);
        $paid = $this->orderAt(Outlet::default(), $product);
        $this->orderAt(Outlet::default(), $product); // stays pending
        $failed = $this->orderAt(Outlet::default(), $product);

        $paid->update(['payment_status' => 'paid']);
        $failed->update(['payment_status' => 'failed']);

        $response = $this->getJson('/api/queue-display/'.$this->displayFor(Outlet::default())->token)->assertOk();
        $numbers = array_merge($response->json('data.processing'), $response->json('data.ready'));

        $queueNumber = FnbOrderQueue::where('transaction_id', $paid->id)->value('queue_number');
        $this->assertSame([app(QueueNumberFormatter::class)->format($queueNumber)], $numbers);
    }

    public function test_served_and_cancelled_orders_no_longer_appear(): void
    {
        $product = $this->product(10000);
        $served = $this->orderAt(Outlet::default(), $product);
        $served->update(['payment_status' => 'paid']);
        FnbOrderQueue::where('transaction_id', $served->id)->update(['status' => 'served']);

        $cancelled = $this->orderAt(Outlet::default(), $product);
        $cancelled->update(['payment_status' => 'paid']);
        FnbOrderQueue::where('transaction_id', $cancelled->id)->update(['status' => 'cancelled']);

        $response = $this->getJson('/api/queue-display/'.$this->displayFor(Outlet::default())->token)->assertOk();

        $this->assertSame([], $response->json('data.processing'));
        $this->assertSame([], $response->json('data.ready'));
    }

    public function test_processing_and_ready_orders_are_split_into_their_own_columns(): void
    {
        $product = $this->product(10000);

        $queued = $this->orderAt(Outlet::default(), $product);
        $queued->update(['payment_status' => 'paid']); // left at the default 'queued' status

        $preparing = $this->orderAt(Outlet::default(), $product);
        $preparing->update(['payment_status' => 'paid']);
        FnbOrderQueue::where('transaction_id', $preparing->id)->update(['status' => 'preparing']);

        $ready = $this->orderAt(Outlet::default(), $product);
        $ready->update(['payment_status' => 'paid']);
        FnbOrderQueue::where('transaction_id', $ready->id)->update(['status' => 'ready']);

        $response = $this->getJson('/api/queue-display/'.$this->displayFor(Outlet::default())->token)->assertOk();

        $this->assertCount(2, $response->json('data.processing'), 'queued and preparing both count as "processing".');
        $this->assertCount(1, $response->json('data.ready'));
    }

    public function test_one_outlets_screen_never_shows_another_outlets_orders(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $product = $this->product(10000);

        $atDefault = $this->orderAt(Outlet::default(), $product);
        $atDefault->update(['payment_status' => 'paid']);
        $atBranch = $this->orderAt($branch, $product);
        $atBranch->update(['payment_status' => 'paid']);

        $response = $this->getJson('/api/queue-display/'.$this->displayFor(Outlet::default())->token)->assertOk();
        $numbers = array_merge($response->json('data.processing'), $response->json('data.ready'));

        $queueNumber = FnbOrderQueue::where('transaction_id', $atDefault->id)->value('queue_number');
        $this->assertSame([app(QueueNumberFormatter::class)->format($queueNumber)], $numbers, 'Only the default outlet\'s own order shows, not the branch\'s.');
    }

    public function test_an_unknown_display_token_is_not_found(): void
    {
        $this->getJson('/api/queue-display/'.Str::random(40))->assertNotFound();
    }

    public function test_the_number_format_is_configurable_per_tenant(): void
    {
        $this->assertSame('INV-001', app(QueueNumberFormatter::class)->format(1), 'INV-001 and so on is the default until the tenant configures otherwise.');

        TenantProfile::current()->update(['config' => ['fnb' => ['queue_number_prefix' => 'A-', 'queue_number_pad' => 2]]]);
        $this->assertSame('A-01', app(QueueNumberFormatter::class)->format(1));
    }

    public function test_the_provisioning_command_creates_the_token_once_and_reuses_it(): void
    {
        $outlet = Outlet::default();

        Artisan::call('fnb:queue-display', ['outlet' => $outlet->id]);
        $first = FnbQueueDisplay::where('outlet_id', $outlet->id)->sole();

        Artisan::call('fnb:queue-display', ['outlet' => $outlet->id]);
        $this->assertSame(1, FnbQueueDisplay::where('outlet_id', $outlet->id)->count(), 'Running it again must not mint a second token.');
        $this->assertSame($first->token, FnbQueueDisplay::where('outlet_id', $outlet->id)->sole()->token);
    }

    private function orderAt(Outlet $outlet, Product $product): Transaction
    {
        $table = Table::create([
            'outlet_id' => $outlet->id,
            'name' => 'Meja '.Str::random(6), 'slug' => 'meja-'.Str::lower(Str::random(8)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()->json('data.session.session_uuid');

        $response = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertOk();

        return Transaction::where('invoice', $response->json('data.invoice'))->sole();
    }

    private function displayFor(Outlet $outlet): FnbQueueDisplay
    {
        return FnbQueueDisplay::create(['outlet_id' => $outlet->id, 'token' => Str::random(40)]);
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
