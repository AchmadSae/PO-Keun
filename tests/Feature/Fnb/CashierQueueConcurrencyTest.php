<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-07.3 (#154): cashiers and QR customers check out the same product at the same moment, each in
 * its own process (see QueueNumberConcurrencyTest). Nobody deadlocks and no number is used twice.
 */
class CashierQueueConcurrencyTest extends TestCase
{
    private const CASHIERS = 8;

    private const QR_ORDERS = 8;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_parallel_cashier_and_qr_checkouts_get_sequential_numbers(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is not available in this PHP build.');
        }

        $this->createBareTenant('test-cashier-queue');
        $this->actingInTenant('test-cashier-queue');
        Permission::findOrCreate('transactions-access', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $category = Category::create(['name' => 'Menu', 'description' => 'Menu', 'image' => 'c.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::random(10), 'sku' => 'S-'.Str::random(10),
            'title' => 'Menu Paralel', 'description' => 'Menu', 'buy_price' => 6000, 'sell_price' => 10000, 'stock' => 1000,
        ]);
        $table = Table::create([
            'name' => 'Meja Paralel', 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $session = TableSession::create([
            'table_id' => $table->id, 'session_uuid' => (string) Str::uuid(), 'status' => 'ordering', 'expires_at' => now()->addHours(2),
        ]);
        $outletId = Outlet::default()->id;

        $requests = array_fill(0, self::QR_ORDERS, fn () => $this->postJson("/api/qr/{$session->session_uuid}/checkout", [
            'items' => [['product_id' => $product->id, 'qty' => 1]], 'payment_method' => 'cash',
        ])->getStatusCode() === 200);
        for ($i = 0; $i < self::CASHIERS; $i++) {
            $cashier = User::factory()->create()->givePermissionTo('transactions-access');
            CashierShift::create([
                'outlet_id' => $outletId, 'user_id' => $cashier->id, 'opened_by' => $cashier->id, 'opened_at' => now(),
                'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
            ]);
            Cart::create(['outlet_id' => $outletId, 'cashier_id' => $cashier->id, 'product_id' => $product->id, 'qty' => 1, 'price' => 10000]);
            $requests[] = fn () => $this->actingAs($cashier)->postJson('/api/v1/transactions', ['cash' => 10000])->getStatusCode() === 201;
        }

        DB::purge('tenant');
        DB::purge('central');
        $pids = [];
        foreach ($requests as $request) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'pcntl_fork failed.');

            if ($pid === 0) {
                // Forked sockets must not be shared between processes.
                DB::purge('tenant');
                DB::purge('central');
                try {
                    exit($request() ? 0 : 1);
                } catch (\Throwable) {
                    exit(1);
                }
            }

            $pids[] = $pid;
        }

        $failures = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $failures += pcntl_wexitstatus($status) === 0 ? 0 : 1;
        }
        DB::purge('tenant');
        DB::purge('central');

        $this->assertSame(0, $failures, 'Every parallel checkout must succeed.');
        $this->assertSame(
            range(1, self::CASHIERS + self::QR_ORDERS),
            FnbOrderQueue::withoutOutletScope()->where('outlet_id', $outletId)->orderBy('queue_number')->pluck('queue_number')->all()
        );
        $this->assertSame(1000 - self::CASHIERS, (int) $product->fresh()->stock);
    }
}
