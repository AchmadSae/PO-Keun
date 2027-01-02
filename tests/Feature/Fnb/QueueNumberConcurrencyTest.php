<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-04 (#37): a real concurrency test for the atomic per-outlet-per-day queue number
 * (`OrderQueueService::enqueue`, row-locked on the outlet). A single PHPUnit process cannot
 * race against itself, so this forks real OS processes (pcntl), each with its own fresh
 * database connection, all checking out at once.
 *
 * Uses a dedicated tenant and no wrapping transaction (same reasoning as
 * CrossTenantIsolationTest): a forked child needs the fixtures already committed, and
 * each child commits for real too.
 */
class QueueNumberConcurrencyTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is not available in this PHP build.');
        }

        $this->createBareTenant('test-queue-concurrency');
        $this->actingInTenant('test-queue-concurrency');
    }

    public function test_twenty_parallel_orders_get_unique_sequential_queue_numbers(): void
    {
        $category = Category::create(['name' => 'Menu QR', 'description' => 'Menu QR', 'image' => 'category.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => 'Menu Paralel', 'description' => 'Menu QR', 'buy_price' => 6000, 'sell_price' => 10000, 'stock' => 1000,
        ]);
        $table = Table::create([
            'name' => 'Meja Paralel', 'slug' => 'meja-paralel-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $session = TableSession::create([
            'table_id' => $table->id, 'session_uuid' => (string) Str::uuid(), 'status' => 'ordering', 'expires_at' => now()->addHours(2),
        ]);
        $outletId = $table->outlet_id;
        $checkoutUrl = route('api.qr.checkout', ['session' => $session->session_uuid]);

        $concurrency = 20;
        DB::purge('tenant');
        DB::purge('central');

        $pids = [];
        for ($i = 0; $i < $concurrency; $i++) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                $this->fail('pcntl_fork failed.');
            }

            if ($pid === 0) {
                // Child process: the forked PDO sockets must never be touched from two
                // processes at once, so reconnect before running a single query.
                DB::purge('tenant');
                DB::purge('central');

                try {
                    $response = $this->postJson($checkoutUrl, [
                        'items' => [['product_id' => $product->id, 'qty' => 1]],
                        'payment_method' => 'cash',
                    ]);
                    exit($response->getStatusCode() === 200 ? 0 : 1);
                } catch (\Throwable $e) {
                    exit(1);
                }
            }

            $pids[] = $pid;
        }

        $failures = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            if (pcntl_wexitstatus($status) !== 0) {
                $failures++;
            }
        }

        DB::purge('tenant');
        DB::purge('central');

        $this->assertSame(0, $failures, 'Every one of the 20 parallel checkouts must succeed.');

        $numbers = FnbOrderQueue::withoutOutletScope()
            ->where('outlet_id', $outletId)
            ->orderBy('queue_number')
            ->pluck('queue_number')
            ->map(fn ($number) => (int) $number)
            ->all();

        $this->assertSame(range(1, $concurrency), $numbers, 'All 20 parallel orders must get unique, sequential queue numbers.');
    }
}
