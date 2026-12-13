<?php

namespace Tests\Feature\Platform;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Sales\Jobs\CommitTransactionStockJob;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;
use Throwable;

/**
 * P3-10: workers, queues, cache and the tenant scheduler are tenant-aware (ADR-0002 rule 7).
 *
 * phpunit.xml forces CACHE_STORE=array and QUEUE_CONNECTION=sync, so the Redis cases switch
 * stores at runtime. Without Redis they are skipped locally; in CI (CI=true) a missing Redis fails.
 */
class TenantWorkerCacheTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    /** Tenant ids the probe command ran in, with the database it saw. */
    public static array $probeRuns = [];

    /** Tenant ids in which the probe command throws. */
    public static array $probeFailsIn = [];

    /** Tenant ids in which the probe command returns a failure exit code without throwing. */
    public static array $probeExitCodeFailsIn = [];

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->createBareTenant('wk-a');
        $this->b = $this->createBareTenant('wk-b');

        self::$probeRuns = [];
        self::$probeFailsIn = [];
        self::$probeExitCodeFailsIn = [];

        $probe = new ClosureCommand('test:tenant-probe', function () {
            $id = tenant('id');
            TenantWorkerCacheTest::$probeRuns[$id] = DB::connection()->getDatabaseName();

            if (in_array($id, TenantWorkerCacheTest::$probeFailsIn, true)) {
                throw new RuntimeException("probe failed in {$id}");
            }

            return in_array($id, TenantWorkerCacheTest::$probeExitCodeFailsIn, true) ? 1 : 0;
        });
        $probe->setLaravel($this->app);
        $this->app->make(ConsoleKernel::class)->registerCommand($probe);
    }

    public function test_redis_queue_job_carries_tenant_id_and_runs_in_its_own_database(): void
    {
        $this->requireRedis();

        // Own queue name: the dev `queue` container listens on the default Redis queue.
        $queue = 'test-p310-'.Str::lower(Str::random(8));
        config(['queue.default' => 'redis']);

        $invoice = 'INV-'.Str::upper(Str::random(10));
        [$transactionId, $productId] = $this->a->run(function () use ($invoice) {
            $transaction = $this->makePendingTransaction($invoice, stock: 10, qty: 4);

            return [$transaction->id, $transaction->details()->value('product_id')];
        });

        $this->b->run(function () use ($productId) {
            while (! Product::find($productId)) {
                $this->makeProduct('b-'.Str::random(6), stock: 10);
            }
        });
        $stockBBefore = $this->b->run(fn () => Product::find($productId)->stock);

        // Dispatch as a statement inside run() (AGENTS.md gotcha 8).
        $this->a->run(function () use ($transactionId, $queue) {
            CommitTransactionStockJob::dispatch(Transaction::find($transactionId))->onQueue($queue);
        });

        $raw = Redis::connection(config('queue.connections.redis.connection'))->lindex('queues:'.$queue, 0);
        $this->assertNotNull($raw, 'job was not pushed to Redis');
        $this->assertSame('wk-a', json_decode($raw, true)['tenant_id'] ?? null);

        // The worker starts inside the wrong tenant on purpose; the payload must win.
        tenancy()->initialize($this->b);
        Artisan::call('queue:work', ['connection' => 'redis', '--queue' => $queue, '--once' => true, '--stop-when-empty' => true]);
        tenancy()->end();

        $this->assertSame(0, Queue::connection('redis')->size($queue));
        $this->assertSame(6, $this->a->run(fn () => Product::find($productId)->stock));
        $this->assertSame($stockBBefore, $this->b->run(fn () => Product::find($productId)->stock));
        $this->assertTrue($this->a->run(fn () => (bool) Transaction::find($transactionId)->stock_committed));
        $this->assertFalse(tenancy()->initialized, 'worker left tenancy initialized');
    }

    public function test_redis_cache_values_do_not_cross_tenants(): void
    {
        $this->requireRedis();
        config(['cache.default' => 'redis']);

        $key = 'p310-'.Str::random(8);

        $this->a->run(fn () => Cache::put($key, 'value-of-a', 300));

        $this->assertSame('value-of-a', $this->a->run(fn () => Cache::get($key)));
        $this->assertNull($this->b->run(fn () => Cache::get($key)));

        // Flushing B only flushes B's tag.
        $this->b->run(function () use ($key) {
            Cache::put($key, 'value-of-b', 300);
            Cache::flush();
        });

        $this->assertNull($this->b->run(fn () => Cache::get($key)));
        $this->assertSame('value-of-a', $this->a->run(fn () => Cache::get($key)));

        $this->a->run(fn () => Cache::forget($key));
    }

    public function test_tenants_each_runs_the_command_once_per_active_tenant_in_its_own_database(): void
    {
        $suspended = $this->createBareTenant('wk-c');
        $suspended->update(['status' => Tenant::STATUS_SUSPENDED]);

        try {
            $exitCode = Artisan::call('tenants:each', ['commandName' => 'test:tenant-probe']);

            $this->assertSame(0, $exitCode);
            $this->assertSame('pos_test_t_wk_a', self::$probeRuns['wk-a'] ?? null);
            $this->assertSame('pos_test_t_wk_b', self::$probeRuns['wk-b'] ?? null);
            $this->assertArrayNotHasKey('wk-c', self::$probeRuns);
            $this->assertFalse(tenancy()->initialized);
        } finally {
            $suspended->update(['status' => Tenant::STATUS_ACTIVE]);
        }
    }

    public function test_tenants_each_continues_after_a_failing_tenant_and_reports_failure(): void
    {
        self::$probeFailsIn = ['wk-a'];

        $exitCode = Artisan::call('tenants:each', ['commandName' => 'test:tenant-probe'], $output = new BufferedOutput);

        $text = $output->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertArrayHasKey('wk-a', self::$probeRuns);
        $this->assertArrayHasKey('wk-b', self::$probeRuns, 'a failure in wk-a stopped the other tenants');
        $this->assertStringContainsString('[wk-a] failed', $text);
        $this->assertStringContainsString('[wk-b] ok', $text);
    }

    public function test_tenants_each_treats_a_failure_exit_code_as_a_failure(): void
    {
        self::$probeExitCodeFailsIn = ['wk-b'];

        $exitCode = Artisan::call('tenants:each', ['commandName' => 'test:tenant-probe'], $output = new BufferedOutput);

        $text = $output->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('[wk-b] failed', $text);
        $this->assertStringContainsString('[wk-a] ok', $text);
    }

    public function test_scheduled_crm_command_writes_into_each_tenant_database(): void
    {
        $this->a->run(fn () => CustomerSegment::query()->delete());
        $this->b->run(fn () => CustomerSegment::query()->delete());

        $this->assertSame(0, Artisan::call('tenants:each', ['commandName' => 'crm:sync-segments']));

        $this->assertGreaterThan(0, $this->a->run(fn () => CustomerSegment::query()->count()));
        $this->assertGreaterThan(0, $this->b->run(fn () => CustomerSegment::query()->count()));
        $this->assertFalse(DB::connection('central')->getSchemaBuilder()->hasTable('customer_segments'));
    }

    public function test_crm_schedule_runs_through_tenants_each_without_overlapping(): void
    {
        Artisan::call('schedule:list');

        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'tenants:each'));

        foreach (['crm:sync-segments' => '0 1 * * *', 'crm:generate-reminders' => '15 1 * * *'] as $command => $cron) {
            $event = $events->first(fn ($e) => str_contains((string) $e->command, 'tenants:each '.$command));

            $this->assertNotNull($event, "{$command} is not scheduled through tenants:each");
            $this->assertSame($cron, $event->expression);
            $this->assertTrue($event->withoutOverlapping, "{$command} may overlap");
        }
    }

    public function test_configured_cache_store_supports_tags_for_tenant_isolation(): void
    {
        $env = file_get_contents(base_path('.env.example'));
        preg_match('/^CACHE_STORE=(\S+)/m', $env, $cacheMatch);
        preg_match('/^QUEUE_CONNECTION=(\S+)/m', $env, $queueMatch);

        $store = $cacheMatch[1] ?? null;
        $this->assertNotNull($store, '.env.example has no CACHE_STORE');

        // stancl's CacheTenancyBootstrapper tags every call; database/file stores cannot do that.
        $this->assertContains(config("cache.stores.{$store}.driver"), ['redis', 'memcached', 'array']);
        $this->assertNotSame('sync', $queueMatch[1] ?? 'sync', 'queued jobs must run on a real worker');
    }

    private function requireRedis(): void
    {
        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            if (env('CI')) {
                $this->fail('Redis is required in CI: '.$e->getMessage());
            }

            $this->markTestSkipped('Redis not reachable: '.$e->getMessage());
        }
    }

    private function makeProduct(string $title, int $stock = 5): Product
    {
        $categoryId = DB::table('categories')->insertGetId([
            'image' => 'c.png', 'name' => 'Cat', 'description' => '-', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Product::create([
            'category_id' => $categoryId,
            'image' => 'p.png',
            'barcode' => 'BC-'.Str::random(12),
            'title' => $title,
            'description' => '-',
            'buy_price' => 1000,
            'sell_price' => 2000,
            'stock' => $stock,
        ]);
    }

    private function makePendingTransaction(string $invoice, int $stock, int $qty): Transaction
    {
        $user = User::first() ?? User::create(['name' => 'Kasir', 'email' => 'kasir-'.Str::random(6).'@example.test', 'password' => 'password']);
        $product = $this->makeProduct('p-'.Str::random(6), $stock);

        $transaction = Transaction::create([
            'cashier_id' => $user->id,
            'invoice' => $invoice,
            'cash' => 0,
            'change' => 0,
            'discount' => 0,
            'grand_total' => 10000,
            'payment_method' => 'midtrans',
            'payment_status' => 'pending',
        ]);
        $transaction->forceFill(['origin' => 'qr', 'stock_committed' => false])->save();
        $transaction->details()->create(['product_id' => $product->id, 'qty' => $qty, 'price' => 10000]);

        return $transaction;
    }
}
