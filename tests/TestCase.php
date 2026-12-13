<?php

namespace Tests;

use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\Domain;
use App\Domain\Platform\Models\Tenant;
use App\Support\BotGuard;
use Database\Seeders\PlatformRegistrySeeder;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Tenant-aware base test case (ADR-0002, ADR-0006: tests run on PostgreSQL).
 *
 * Once per PHPUnit process the central test database is migrated fresh and the
 * test tenants are created with a migrated, empty database (same starting state
 * the old RefreshDatabase gave). Each test then:
 *   - runs inside tenant `$tenant` (default test-a) with requests sent to its domain;
 *   - is wrapped in transactions on the `central` and `tenant` connections, rolled back afterwards.
 *
 * Set `protected ?string $tenant = null;` for central-context tests (no tenant, central transaction only).
 * Set `protected bool $transactional = false;` for tests that switch tenants mid-test
 * (switching purges the tenant connection, which would silently drop the transaction).
 */
abstract class TestCase extends BaseTestCase
{
    /** Tenants created for every test process. */
    public const TEST_TENANTS = ['test-a', 'test-b'];

    protected ?string $tenant = 'test-a';

    protected bool $transactional = true;

    private static bool $tenantsBootstrapped = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootstrapTestTenants();

        if ($this->tenant !== null) {
            $this->actingInTenant($this->tenant);
        }

        if ($this->transactional) {
            $this->beginTestTransactions($this->tenant !== null ? ['central', 'tenant'] : ['central']);
        }

        $this->beforeApplicationDestroyed(function () {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        });
    }

    /** Initialize tenancy for $slug and send subsequent test requests to its domain. */
    protected function actingInTenant(string $slug): Tenant
    {
        $tenant = Tenant::findOrFail($slug);
        tenancy()->initialize($tenant);

        URL::forceRootUrl('http://'.static::domainFor($slug));

        return $tenant;
    }

    /** Send subsequent test requests to the central (platform) domain, without tenancy. */
    protected function actingOnCentral(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        URL::forceRootUrl('http://'.config('tenancy.central_domains')[0]);
    }

    public static function domainFor(string $slug): string
    {
        return $slug.'.'.config('tenancy.tenant_base_domain');
    }

    /**
     * Create (once per process) a tenant with a migrated, empty database — no baseline seed,
     * so tests start from the same state as a fresh migration. It gets business profile
     * $profile and a starter subscription, so capability-gated routes are open (ADR-0003).
     */
    protected function createBareTenant(string $slug, string $profile = 'fnb'): Tenant
    {
        $tenant = Tenant::find($slug) ?? Tenant::create([
            'id' => $slug,
            'name' => 'Tenant '.strtoupper($slug),
            'status' => Tenant::STATUS_ACTIVE,
        ]);

        Domain::firstOrCreate(['domain' => static::domainFor($slug)], ['tenant_id' => $slug, 'is_primary' => true]);

        $database = $tenant->database();
        $database->makeCredentials();

        if (! $database->manager()->databaseExists($database->getName())) {
            $database->manager()->createDatabase($tenant);
        }

        Artisan::call('tenants:migrate', ['--tenants' => [$slug], '--force' => true]);

        $assigner = app(TenantProfileAssigner::class);
        $assigner->assign($tenant, $profile);
        $assigner->ensureSubscription($tenant);

        return $tenant->fresh();
    }

    private function bootstrapTestTenants(): void
    {
        if (self::$tenantsBootstrapped) {
            return;
        }

        $prefix = config('tenancy.database.prefix');
        if (! str_contains($prefix, 'test')) {
            $this->fail("Refusing to run: TENANT_DB_PREFIX '{$prefix}' is not a test prefix (see phpunit.xml).");
        }

        // Drop tenant databases left by earlier runs, then rebuild central from scratch.
        $central = DB::connection('central');
        foreach ($central->select('select datname from pg_database where datname like ?', [$prefix.'%']) as $row) {
            $central->statement('DROP DATABASE IF EXISTS "'.$row->datname.'" WITH (FORCE)');
        }

        Artisan::call('migrate:fresh', ['--database' => 'central', '--force' => true]);
        // Capability registry: profiles, capabilities and plans (ADR-0003).
        (new PlatformRegistrySeeder)->run();

        foreach (static::TEST_TENANTS as $slug) {
            $this->createBareTenant($slug);
        }

        self::$tenantsBootstrapped = true;
    }

    /** Same mechanics as Laravel's DatabaseTransactions trait, for explicit connections. */
    private function beginTestTransactions(array $connections): void
    {
        $database = $this->app->make('db');

        $this->app->instance('db.transactions', $transactionsManager = new DatabaseTransactionsManager($connections));

        foreach ($connections as $name) {
            $connection = $database->connection($name);
            $connection->setTransactionManager($transactionsManager);
            $dispatcher = $connection->getEventDispatcher();

            $connection->unsetEventDispatcher();
            $connection->beginTransaction();
            $connection->setEventDispatcher($dispatcher);
        }

        $this->beforeApplicationDestroyed(function () use ($database, $connections) {
            foreach ($connections as $name) {
                $connection = $database->connection($name);
                $dispatcher = $connection->getEventDispatcher();

                $connection->unsetEventDispatcher();
                $connection->rollBack();
                $connection->setEventDispatcher($dispatcher);
                $connection->disconnect();
            }
        });
    }

    protected function botGuardPayload(): array
    {
        $payload = BotGuard::payload();

        return [
            $payload['honeypot_field'] => '',
            $payload['token_field'] => Crypt::encryptString(json_encode([
                'iat' => now()->subSeconds(max(3, config('security.bot_guard.min_submit_seconds', 2) + 1))->timestamp,
                'nonce' => 'test-nonce',
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    protected function recentlyConfirmedSession(): array
    {
        return [
            'auth.password_confirmed_at' => time(),
        ];
    }
}
