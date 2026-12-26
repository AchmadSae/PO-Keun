<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Core\Outlet\Services\OutletContext;
use App\Domain\Platform\Audit\OperatorContext;
use App\Domain\Platform\Backup\DatabaseDumper;
use App\Domain\Platform\Backup\PgDumper;
use App\Domain\Platform\Capabilities\CapabilityResolver;
use App\Domain\Platform\Capabilities\PlanLimitResolver;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Capabilities\PlanLimits;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Middleware\EnsureTenantIsActive;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\DatabaseConfig;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

class TenancyServiceProvider extends ServiceProvider
{
    // By default, no namespace is used to support the callable array syntax.
    public static string $controllerNamespace = '';

    public function events()
    {
        return [
            // Tenant events
            Events\CreatingTenant::class => [],
            // Database creation, migration and seeding are NOT wired to model events.
            // They are explicit, recorded, resumable steps of TenantProvisioner (TEN-002).
            Events\TenantCreated::class => [],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            // Never drop a tenant database as a side effect of deleting a row (PRD §13.4).
            Events\TenantDeleted::class => [],

            // Domain events
            Events\CreatingDomain::class => [],
            Events\DomainCreated::class => [],
            Events\SavingDomain::class => [],
            Events\DomainSaved::class => [],
            Events\UpdatingDomain::class => [],
            Events\DomainUpdated::class => [],
            Events\DeletingDomain::class => [],
            Events\DomainDeleted::class => [],

            // Database events
            Events\DatabaseCreated::class => [],
            Events\DatabaseMigrated::class => [],
            Events\DatabaseSeeded::class => [],
            Events\DatabaseRolledBack::class => [],
            Events\DatabaseDeleted::class => [],

            // Tenancy events
            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],

            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],

            Events\BootstrappingTenancy::class => [],
            Events\TenancyBootstrapped::class => [
                fn (Events\TenancyBootstrapped $event) => self::scopeToTenant($event),
            ],
            Events\RevertingToCentralContext::class => [],
            Events\RevertedToCentralContext::class => [
                fn (Events\RevertedToCentralContext $event) => self::scopeToCentral($event),
            ],

            // Resource syncing
            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],

            // Fired only when a synced resource is changed in a different DB than the origin DB (to avoid infinite loops)
            Events\SyncedResourceChangedInForeignDatabase::class => [],
        ];
    }

    public function register()
    {
        // ADR-0003: business modules ask the Shared contract; Platform resolves it.
        $this->app->singleton(CapabilityChecker::class, CapabilityResolver::class);

        // P6-05: who an operator command acts as, for the audit log. One per application.
        $this->app->singleton(OperatorContext::class);

        // P6-03: numeric plan limits (outlets, users), same subscription as the capabilities.
        $this->app->singleton(PlanLimits::class, PlanLimitResolver::class);

        // P6-04: PostgreSQL client tools behind backups; tests bind a fake.
        $this->app->bind(DatabaseDumper::class, PgDumper::class);

        // ADR-0004: the outlet of the current request, set by ResolveCurrentOutlet.
        $this->app->singleton(CurrentOutlet::class, OutletContext::class);
    }

    /**
     * Tenant-aware cross-cutting state that stancl's bootstrappers do not cover
     * (ADR-0002 rule 7: cache keys and log context must be tenant-aware).
     */
    public static function scopeToTenant(Events\TenancyBootstrapped $event): void
    {
        $tenantKey = $event->tenancy->tenant->getTenantKey();

        // Spatie resolves its cache store once; give every tenant its own key and
        // drop the in-memory permission collection loaded for a previous tenant.
        $registrar = app(PermissionRegistrar::class);
        $registrar->cacheKey = config('permission.cache.key').'.tenant.'.$tenantKey;
        $registrar->clearPermissionsCollection();

        Log::shareContext(['tenant' => $tenantKey]);

        app(CurrentOutlet::class)->forget();
        app(CapabilityChecker::class)->forget();
    }

    public static function scopeToCentral(Events\RevertedToCentralContext $event): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->cacheKey = config('permission.cache.key');
        $registrar->clearPermissionsCollection();

        Log::shareContext(['tenant' => null]);

        app(CurrentOutlet::class)->forget();
        app(CapabilityChecker::class)->forget();
    }

    public function boot()
    {
        // pos_t_<slug>, hyphens mapped to underscores (ADR-0002 approved decision 5).
        DatabaseConfig::generateDatabaseNamesUsing(
            fn (\Stancl\Tenancy\Contracts\Tenant $tenant) => Tenant::databaseNameFor($tenant->getTenantKey())
        );

        // Unknown host: plain 404, never reveal whether a tenant exists (PRD §17.2).
        Middleware\InitializeTenancyByDomain::$onFail = fn () => abort(404);

        $this->bootEvents();
        $this->mapRoutes();

        $this->makeTenancyMiddlewareHighestPriority();
    }

    protected function bootEvents()
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRoutes()
    {
        $this->app->booted(function () {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)
                    ->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority()
    {
        $tenancyMiddleware = [
            // Even higher priority than the initialization middleware
            Middleware\PreventAccessFromCentralDomains::class,

            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,

            // Must run before StartSession: an inactive tenant (possibly without a database yet)
            // is rejected before anything touches its database.
            EnsureTenantIsActive::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }
}
