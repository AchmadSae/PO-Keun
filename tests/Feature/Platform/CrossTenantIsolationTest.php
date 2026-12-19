<?php

namespace Tests\Feature\Platform;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Jobs\CommitTransactionStockJob;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\Table;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ADR-0002 quality gates / PRD §16.2: Tenant A can never read or change Tenant B.
 *
 * Uses dedicated tenants iso-a / iso-b and no wrapping transaction, because these tests
 * deliberately switch tenants mid-test. Data is unique per test; databases are rebuilt
 * at the start of every test process.
 */
class CrossTenantIsolationTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->createBareTenant('iso-a');
        $this->b = $this->createBareTenant('iso-b');
    }

    public function test_tenants_use_separate_databases(): void
    {
        $this->assertSame('pos_test_t_iso_a', $this->a->database()->getName());
        $this->assertSame('pos_test_t_iso_b', $this->b->database()->getName());

        $marker = 'only-in-a-'.Str::random(8);
        $this->a->run(fn () => $this->makeProduct($marker));

        $this->assertTrue($this->a->run(fn () => Product::where('title', $marker)->exists()));
        $this->assertFalse($this->b->run(fn () => Product::where('title', $marker)->exists()));

        // Central database has no operational tables at all.
        $this->assertFalse(DB::connection('central')->getSchemaBuilder()->hasTable('products'));
        $this->assertFalse(DB::connection('central')->getSchemaBuilder()->hasTable('transactions'));
    }

    public function test_same_primary_key_resolves_only_inside_its_own_tenant(): void
    {
        $titleA = 'a-'.Str::random(8);
        $id = $this->a->run(fn () => $this->makeProduct($titleA)->id);

        $foundInB = $this->b->run(fn () => Product::find($id));

        $this->assertTrue($foundInB === null || $foundInB->title !== $titleA);
    }

    public function test_session_from_tenant_a_is_rejected_on_tenant_b(): void
    {
        // Same numeric id in both tenants: the classic cross-tenant session takeover.
        [$userA, $password] = $this->a->run(fn () => [$this->makeUser('a'), 'password']);
        $this->b->run(fn () => $this->makeUser('b'));

        $login = $this->post('http://'.static::domainFor('iso-a').'/login', [
            'email' => $userA['email'],
            'password' => $password,
        ] + $this->botGuardPayload());
        $login->assertRedirect();

        $sessionCookie = $login->getCookie(config('session.cookie'));
        $this->assertNotNull($sessionCookie);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $response = $this->withCookie(config('session.cookie'), $sessionCookie->getValue())
            ->get('http://'.static::domainFor('iso-b').'/dashboard');

        $response->assertRedirect('http://'.static::domainFor('iso-b').'/login');
    }

    public function test_qr_token_of_tenant_a_is_unknown_on_tenant_b(): void
    {
        $uuid = (string) Str::uuid();
        $this->a->run(fn () => Table::create(['name' => 'Meja 1', 'qr_uuid' => $uuid]));

        $this->getJson('http://'.static::domainFor('iso-b').'/api/qr/'.$uuid)->assertNotFound();
        $this->getJson('http://'.static::domainFor('iso-a').'/api/qr/'.$uuid)->assertOk();
    }

    /** P4-01 (#34): a table session (and its public menu) is unknown on another tenant, even with the same UUID. */
    public function test_qr_session_of_tenant_a_is_unknown_on_tenant_b(): void
    {
        $qrUuid = (string) Str::uuid();
        $this->a->run(fn () => Table::create(['name' => 'Meja 1', 'qr_uuid' => $qrUuid]));

        $sessionUuid = $this->getJson('http://'.static::domainFor('iso-a').'/api/qr/'.$qrUuid)
            ->assertOk()
            ->json('data.session.session_uuid');

        $this->getJson('http://'.static::domainFor('iso-b').'/api/qr/'.$sessionUuid.'/menu')->assertNotFound();
        $this->getJson('http://'.static::domainFor('iso-a').'/api/qr/'.$sessionUuid.'/menu')->assertOk();
    }

    public function test_webhook_on_tenant_b_cannot_touch_tenant_a_transaction(): void
    {
        $invoice = 'INV-'.Str::upper(Str::random(10));
        $this->a->run(fn () => $this->makePendingTransaction($invoice));
        $this->b->run(fn () => PaymentSetting::create([
            'midtrans_enabled' => true,
            'midtrans_server_key' => 'b-server-key',
        ]));

        $payload = [
            'order_id' => $invoice,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'transaction_status' => 'settlement',
        ];
        $payload['signature_key'] = hash('sha512', $invoice.'200'.'10000.00'.'b-server-key');

        $this->postJson('http://'.static::domainFor('iso-b').'/api/webhooks/midtrans', $payload)->assertNotFound();

        $this->assertSame('pending', $this->a->run(fn () => Transaction::where('invoice', $invoice)->value('payment_status')));
    }

    public function test_queued_job_restores_its_own_tenant_context(): void
    {
        config(['queue.default' => 'database']);
        DB::connection('central')->table('jobs')->delete();

        $invoice = 'INV-'.Str::upper(Str::random(10));
        [$transactionId, $productId] = $this->a->run(function () use ($invoice) {
            $transaction = $this->makePendingTransaction($invoice, stock: 10, qty: 3);

            return [$transaction->id, $transaction->details()->value('product_id')];
        });

        // Same product id exists in B with its own stock.
        $this->b->run(function () use ($productId) {
            while (! Product::find($productId)) {
                $this->makeProduct('b-'.Str::random(6), stock: 10);
            }
        });
        $stockBBefore = $this->b->run(fn () => Product::find($productId)->stock);

        // Dispatch as a statement: a returned PendingDispatch would only be pushed after run() ends tenancy.
        $this->a->run(function () use ($transactionId) {
            CommitTransactionStockJob::dispatch(Transaction::find($transactionId));
        });

        $payload = json_decode(DB::connection('central')->table('jobs')->value('payload'), true);
        $this->assertSame('iso-a', $payload['tenant_id'] ?? null);

        // Worker starts in the wrong tenant on purpose; the job payload must win.
        tenancy()->initialize($this->b);
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);
        tenancy()->end();
        $this->assertSame(0, DB::connection('central')->table('failed_jobs')->count());

        $this->assertSame(7, $this->a->run(fn () => Product::find($productId)->stock));
        $this->assertSame($stockBBefore, $this->b->run(fn () => Product::find($productId)->stock));
        $this->assertTrue($this->a->run(fn () => (bool) Transaction::find($transactionId)->stock_committed));
    }

    public function test_permission_cache_key_and_file_storage_are_tenant_scoped(): void
    {
        [$keyA, $pathA, $urlA] = $this->a->run(fn () => [
            app(PermissionRegistrar::class)->cacheKey,
            Storage::disk('public')->path('products/x.png'),
            tenant_asset('products/x.png'),
        ]);
        [$keyB, $pathB] = $this->b->run(fn () => [
            app(PermissionRegistrar::class)->cacheKey,
            Storage::disk('public')->path('products/x.png'),
        ]);

        $this->assertNotSame($keyA, $keyB);
        $this->assertStringContainsString('iso-a', $keyA);
        $this->assertNotSame($pathA, $pathB);
        $this->assertStringContainsString('tenantiso-a', $pathA);
        $this->assertStringContainsString('/tenancy/assets/products/x.png', $urlA);
    }

    public function test_tenant_file_is_not_served_from_another_tenant_host(): void
    {
        $name = 'logo-'.Str::random(6).'.txt';
        $this->a->run(fn () => Storage::disk('public')->put('store/'.$name, 'tenant-a-file'));

        $this->get('http://'.static::domainFor('iso-a').'/tenancy/assets/store/'.$name)->assertOk();

        // TenantAssetsController throws instead of 404 while running unit tests.
        $this->withoutExceptionHandling();
        $this->expectExceptionMessage('Accessing a nonexistent file');
        $this->get('http://'.static::domainFor('iso-b').'/tenancy/assets/store/'.$name);
    }

    private function makeUser(string $suffix): array
    {
        $email = "user-{$suffix}-".Str::lower(Str::random(6)).'@example.test';

        // Force the same id in both tenants (first free id from 1).
        $id = (int) (User::max('id') ?? 0) + 1;
        DB::table('users')->insert([
            'id' => $id,
            'name' => 'User '.$suffix,
            'email' => $email,
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::statement("select setval(pg_get_serial_sequence('users', 'id'), (select max(id) from users))");

        return ['id' => $id, 'email' => $email];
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

    private function makePendingTransaction(string $invoice, int $stock = 5, int $qty = 1): Transaction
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

        // QR orders start with stock uncommitted (POS sales default to committed).
        $transaction->forceFill(['origin' => 'qr', 'stock_committed' => false])->save();

        $transaction->details()->create([
            'product_id' => $product->id,
            'qty' => $qty,
            'price' => 10000,
        ]);

        return $transaction;
    }
}
