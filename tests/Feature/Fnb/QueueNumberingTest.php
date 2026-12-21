<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-04 (#37): the queue number resets by the tenant's own calendar day, not the server's.
 * Concurrency safety is covered separately in QueueNumberConcurrencyTest (needs real
 * parallel processes, so it does not fit this request-by-request style).
 */
class QueueNumberingTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_day_rollover_resets_the_queue_number_to_one_per_outlet(): void
    {
        Carbon::setTestNow('2026-01-01 10:00:00');
        $product = $this->product(10000);

        $first = $this->checkout($product);
        $this->assertSame(1, FnbOrderQueue::where('transaction_id', $first)->value('queue_number'));

        $second = $this->checkout($product);
        $this->assertSame(2, FnbOrderQueue::where('transaction_id', $second)->value('queue_number'));

        Carbon::setTestNow('2026-01-02 10:00:00');
        $third = $this->checkout($product);
        $this->assertSame(1, FnbOrderQueue::where('transaction_id', $third)->value('queue_number'), 'A new calendar day starts back at 1.');
    }

    public function test_queue_day_follows_the_tenant_timezone_not_the_server_timezone(): void
    {
        // Server timezone (config app.timezone) is UTC; the test tenant's is Asia/Jakarta (UTC+7).
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', tenant('timezone'));

        Carbon::setTestNow('2026-01-01 10:00:00'); // 2026-01-01 17:00 in Jakarta: the 1st in both zones.
        $product = $this->product(10000);
        $first = $this->queue($this->checkout($product));
        $this->assertSame(1, $first->queue_number);
        $this->assertSame('2026-01-01', $first->queue_date->toDateString());

        Carbon::setTestNow('2026-01-01 20:00:00'); // 2026-01-02 03:00 in Jakarta, but still the 1st in UTC.
        $second = $this->queue($this->checkout($product));
        // If the day boundary used the server's UTC clock, this would still read "2026-01-01"
        // (the server's day has not turned over yet) and get number 2 instead of a fresh 1.
        $this->assertSame(1, $second->queue_number);
        $this->assertSame('2026-01-02', $second->queue_date->toDateString());
    }

    private function checkout(Product $product): int
    {
        $table = Table::create([
            'name' => 'Meja '.Str::random(6), 'slug' => 'meja-'.Str::lower(Str::random(8)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $sessionUuid = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()->json('data.session.session_uuid');

        $response = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertOk();

        return Transaction::where('invoice', $response->json('data.invoice'))->value('id');
    }

    private function queue(int $transactionId): FnbOrderQueue
    {
        return FnbOrderQueue::where('transaction_id', $transactionId)->sole();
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
