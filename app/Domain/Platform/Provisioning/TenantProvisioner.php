<?php

namespace App\Domain\Platform\Provisioning;

use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Domain;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\ProvisioningRun;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Closure;
use Database\Seeders\Tenant\TenantBaselineSeeder;
use Database\Seeders\Tenant\TenantDemoSeeder;
use Database\Seeders\Tenant\TenantRetailDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Creates a tenant end-to-end as explicit, recorded, idempotent steps (PRD §12.2, TEN-001/002/003).
 *
 * Every step can run again safely, so `resume()` simply continues after the last step
 * recorded in provisioning_runs. Validation happens before any side effect.
 */
class TenantProvisioner
{
    public const SLUG_PATTERN = '/^[a-z][a-z0-9-]{2,29}$/';

    /** Infrastructure/reserved names that can never be tenant slugs (ADR-0002). */
    public const RESERVED_SLUGS = [
        'www', 'api', 'admin', 'app', 'apps', 'mail', 'smtp', 'imap', 'pop', 'ftp', 'status', 'demo',
        'platform', 'central', 'dashboard', 'billing', 'support', 'help', 'docs', 'blog', 'static',
        'assets', 'cdn', 'media', 'files', 'auth', 'login', 'register', 'account', 'accounts',
        'root', 'system', 'internal', 'test', 'staging', 'dev', 'localhost', 'webhook', 'webhooks',
        'tenant', 'tenants', 'pos', 'pokeun', 'po-keun',
    ];

    /** Ordered steps. Each name is recorded in provisioning_runs.last_step when it completes. */
    public const STEPS = [
        'tenant_record',
        'domain',
        'database',
        'migrate',
        'profile',
        'seed_baseline',
        'admin',
        'sample_data',
        'subscription',
        'activate',
    ];

    /** Test hook: called with the step name before each step runs (used to simulate failures). */
    public ?Closure $beforeStep = null;

    /** Optional progress callback: fn (string $step, string $state) */
    public ?Closure $reporter = null;

    /** Step that failed during the last execute(), for operator-facing messages. */
    public ?string $failedStep = null;

    private ?string $createdAdminPassword = null;

    public function provision(ProvisioningRequest $request): ProvisioningResult
    {
        $this->validate($request);

        $run = ProvisioningRun::create([
            'tenant_id' => $request->slug,
            'run_key' => $request->slug.':'.Str::uuid(),
            'status' => ProvisioningRun::STATUS_RUNNING,
            'options' => $request->toOptions(),
            'started_at' => now(),
        ]);

        return $this->execute($run, $request);
    }

    public function resume(string $slug): ProvisioningResult
    {
        $run = ProvisioningRun::where('tenant_id', $slug)
            ->where('status', '!=', ProvisioningRun::STATUS_COMPLETED)
            ->latest('id')
            ->first();

        if (! $run) {
            throw new ProvisioningException("Tidak ada provisioning yang dapat dilanjutkan untuk '{$slug}'.", 'nothing_to_resume');
        }

        $run->update([
            'status' => ProvisioningRun::STATUS_RUNNING,
            'attempts' => $run->attempts + 1,
            'error_code' => null,
            'error_summary' => null,
        ]);

        return $this->execute($run, ProvisioningRequest::fromOptions($slug, $run->options ?? []));
    }

    /**
     * Validate input before any side effect (TEN-001).
     *
     * @throws ProvisioningException
     */
    public function validate(ProvisioningRequest $request): void
    {
        $slug = $request->slug;

        if (! preg_match(self::SLUG_PATTERN, $slug)) {
            throw new ProvisioningException('Slug harus cocok dengan ^[a-z][a-z0-9-]{2,29}$.', 'invalid_slug');
        }

        if (str_ends_with($slug, '-') || str_contains($slug, '--')) {
            throw new ProvisioningException('Slug tidak boleh diakhiri atau mengandung tanda hubung ganda.', 'invalid_slug');
        }

        if (in_array($slug, self::RESERVED_SLUGS, true)) {
            throw new ProvisioningException("Slug '{$slug}' dicadangkan.", 'reserved_slug');
        }

        if (Tenant::query()->whereKey($slug)->exists() || ProvisioningRun::where('tenant_id', $slug)->exists()) {
            throw new ProvisioningException("Tenant '{$slug}' sudah ada. Gunakan --resume untuk melanjutkan provisioning yang gagal.", 'duplicate_slug');
        }

        if (trim($request->name) === '') {
            throw new ProvisioningException('Nama bisnis wajib diisi.', 'invalid_name');
        }

        if (! filter_var($request->adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new ProvisioningException('Email admin tidak valid.', 'invalid_admin_email');
        }

        $profiles = BusinessProfile::query()->where('active', true)->orderBy('code')->pluck('code')->all();
        if ($profiles === []) {
            throw new ProvisioningException('Registry profile bisnis kosong. Jalankan: php artisan db:seed --class=PlatformRegistrySeeder', 'registry_missing');
        }
        if (! in_array($request->businessProfile, $profiles, true)) {
            throw new ProvisioningException('Business profile harus salah satu dari: '.implode(', ', $profiles).'.', 'invalid_profile');
        }

        if ($request->plan !== null && ! Plan::where('code', $request->plan)->where('active', true)->exists()) {
            throw new ProvisioningException("Plan '{$request->plan}' tidak ditemukan atau tidak aktif.", 'invalid_plan');
        }

        $domain = $this->domainFor($request);
        if (! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $domain)) {
            throw new ProvisioningException("Domain '{$domain}' tidak valid.", 'invalid_domain');
        }

        if (in_array($domain, config('tenancy.central_domains'), true) || Domain::where('domain', $domain)->exists()) {
            throw new ProvisioningException("Domain '{$domain}' sudah dipakai.", 'duplicate_domain');
        }
    }

    public function domainFor(ProvisioningRequest $request): string
    {
        return strtolower($request->domain ?: $request->slug.'.'.config('tenancy.tenant_base_domain'));
    }

    private function execute(ProvisioningRun $run, ProvisioningRequest $request): ProvisioningResult
    {
        $this->createdAdminPassword = null;
        $this->failedStep = null;
        $lockKey = 'tenant-provisioning:'.$request->slug;

        if (! $this->acquireLock($lockKey)) {
            throw new ProvisioningException("Provisioning '{$request->slug}' sedang berjalan di proses lain.", 'locked');
        }

        $completed = [];
        $lastIndex = $run->last_step ? array_search($run->last_step, self::STEPS, true) : -1;

        try {
            foreach (self::STEPS as $index => $step) {
                if ($index <= $lastIndex) {
                    continue;
                }

                $this->failedStep = $step;
                $this->report($step, 'running');

                if ($this->beforeStep) {
                    ($this->beforeStep)($step);
                }

                $this->{'step'.Str::studly($step)}($request);

                $run->update(['last_step' => $step]);
                $completed[] = $step;
                $this->report($step, 'done');
            }

            $this->failedStep = null;

            $run->update([
                'status' => ProvisioningRun::STATUS_COMPLETED,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update([
                'status' => ProvisioningRun::STATUS_FAILED,
                'error_code' => $e instanceof ProvisioningException ? $e->errorCode : class_basename($e),
                // Error-safe summary only; full details stay in the application log.
                'error_summary' => Str::limit($e->getMessage(), 500),
            ]);

            PlatformAuditEvent::record('tenant.provisioning_failed', $request->slug, [
                'run_key' => $run->run_key,
                'step' => $this->failedStep,
                'error_code' => $run->error_code,
            ], 'cli');

            throw $e;
        } finally {
            $this->releaseLock($lockKey);
        }

        return new ProvisioningResult(
            tenant: Tenant::findOrFail($request->slug),
            run: $run->fresh(),
            domain: $this->domainFor($request),
            adminEmail: $request->adminEmail,
            adminPassword: $this->createdAdminPassword,
            completedSteps: $completed,
        );
    }

    private function stepTenantRecord(ProvisioningRequest $request): void
    {
        if (Tenant::query()->whereKey($request->slug)->exists()) {
            return;
        }

        Tenant::create([
            'id' => $request->slug,
            'name' => $request->name,
            'status' => Tenant::STATUS_PROVISIONING,
            'tier' => $request->plan,
            'business_profile' => $request->businessProfile, // central copy; the tenant DB row is written in stepProfile
        ]);
    }

    private function stepDomain(ProvisioningRequest $request): void
    {
        Domain::firstOrCreate(
            ['domain' => $this->domainFor($request)],
            [
                'tenant_id' => $request->slug,
                'type' => $request->domain ? 'custom' : 'subdomain',
                'is_primary' => true,
            ],
        );
    }

    private function stepDatabase(ProvisioningRequest $request): void
    {
        $tenant = $this->tenant($request);
        $database = $tenant->database();

        $database->makeCredentials();

        if ($database->manager()->databaseExists($database->getName())) {
            return; // created by an earlier, interrupted attempt
        }

        $database->manager()->createDatabase($tenant);
    }

    private function stepMigrate(ProvisioningRequest $request): void
    {
        $exitCode = Artisan::call('tenants:migrate', [
            '--tenants' => [$request->slug],
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new ProvisioningException('Migrasi database tenant gagal.', 'migration_failed');
        }
    }

    /** Business profile assignment in the tenant DB (ADR-0003, ADR-0002 approved decision 2). */
    private function stepProfile(ProvisioningRequest $request): void
    {
        app(TenantProfileAssigner::class)->assign($this->tenant($request), $request->businessProfile);
    }

    private function stepSeedBaseline(ProvisioningRequest $request): void
    {
        $this->seed($request->slug, TenantBaselineSeeder::class);
    }

    private function stepAdmin(ProvisioningRequest $request): void
    {
        $this->tenant($request)->run(function () use ($request) {
            if (User::where('email', $request->adminEmail)->exists()) {
                return; // created by an earlier attempt; the one-time password is not re-issued
            }

            $password = Str::password(16);

            $admin = User::create([
                'name' => $request->adminName,
                'email' => $request->adminEmail,
                'password' => $password,
                'must_change_password' => true,
            ]);
            $admin->forceFill(['email_verified_at' => now()])->save();

            if ($role = Role::where('name', 'super-admin')->first()) {
                $admin->assignRole($role);
            }

            $this->createdAdminPassword = $password;
        });
    }

    private function stepSampleData(ProvisioningRequest $request): void
    {
        if (! $request->withSampleData) {
            return;
        }

        // Sample data follows the tenant's business profile (same core flow, different demo catalog).
        $this->seed($request->slug, $request->businessProfile === 'retail_store'
            ? TenantRetailDemoSeeder::class
            : TenantDemoSeeder::class);
    }

    /** Seeders run through tenants:seed so they get tenant context and a console command. */
    private function seed(string $slug, string $seederClass): void
    {
        $exitCode = Artisan::call('tenants:seed', [
            '--tenants' => [$slug],
            '--class' => $seederClass,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new ProvisioningException('Seeding database tenant gagal.', 'seed_failed');
        }
    }

    /** Capabilities are denied without a subscription (ADR-0003), so every tenant gets one: --plan or starter. */
    private function stepSubscription(ProvisioningRequest $request): void
    {
        app(TenantProfileAssigner::class)->ensureSubscription($this->tenant($request), $request->plan);
    }

    private function stepActivate(ProvisioningRequest $request): void
    {
        $tenant = $this->tenant($request);

        if ($tenant->status !== Tenant::STATUS_ACTIVE) {
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        }

        PlatformAuditEvent::record('tenant.provisioned', $request->slug, [
            'domain' => $this->domainFor($request),
            'plan' => $request->plan ?? TenantProfileAssigner::DEFAULT_PLAN,
            'business_profile' => $request->businessProfile,
        ], 'cli');
    }

    /**
     * One-time admin password issued during the last execute(), even if a later step failed.
     * Show it once to the operator; never log or persist it.
     */
    public function issuedAdminPassword(): ?string
    {
        return $this->createdAdminPassword;
    }

    private function tenant(ProvisioningRequest $request): Tenant
    {
        return Tenant::findOrFail($request->slug);
    }

    private function report(string $step, string $state): void
    {
        if ($this->reporter) {
            ($this->reporter)($step, $state);
        }
    }

    /** Session-level PostgreSQL advisory lock on the central connection (no cache dependency). */
    private function acquireLock(string $key): bool
    {
        $row = DB::connection('central')->selectOne('select pg_try_advisory_lock(hashtext(?)) as locked', [$key]);

        return (bool) $row->locked;
    }

    private function releaseLock(string $key): void
    {
        DB::connection('central')->select('select pg_advisory_unlock(hashtext(?))', [$key]);
    }
}
