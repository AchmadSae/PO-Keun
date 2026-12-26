<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Backup\BackupException;
use App\Domain\Platform\Backup\BackupService;
use App\Domain\Platform\Backup\DatabaseDumper;
use App\Domain\Platform\Backup\PgDumper;
use App\Domain\Platform\Models\BackupRun;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Ops\OpsHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * P6-04: per-tenant backups, retention, restore drill and ops monitoring.
 * The pipeline runs with a fake PostgreSQL client (the real pg_dump must match the server's major
 * version); one test at the end runs the real tools and skips when they do not match.
 */
class BackupAndOpsTest extends TestCase
{
    protected ?string $tenant = null;

    private FakeDumper $dumper;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        // No real tenant uploads from storage/ leak into the archives under test.
        config(['backup.disk' => 'backups', 'backup.tenant_files_root' => sys_get_temp_dir().'/pokeun-no-files']);
        $this->dumper = new FakeDumper;
        $this->app->instance(DatabaseDumper::class, $this->dumper);
        $this->actingOnCentral();
    }

    public function test_a_tenant_backup_is_dumped_checked_stored_and_recorded(): void
    {
        $tenant = Tenant::findOrFail('test-a');

        $run = app(BackupService::class)->backupTenant($tenant);

        $this->assertSame('completed', $run->status);
        $this->assertSame('tenant', $run->scope);
        $this->assertSame('test-a', $run->tenant_id);
        $this->assertSame($tenant->database()->getName(), $run->database);
        $this->assertSame([$tenant->database()->getName()], $this->dumper->dumped);
        $this->assertMatchesRegularExpression('#^\d{4}/\d{2}/\d{2}/test-a-\d{6}\.dump$#', $run->path);
        Storage::disk('backups')->assertExists($run->path);
        $this->assertSame(hash('sha256', FakeDumper::CONTENT), $run->checksum);
        $this->assertSame(strlen(FakeDumper::CONTENT), $run->size_bytes);
        $this->assertNull($run->files_path);
        $this->assertNotNull($run->finished_at);
    }

    public function test_the_central_database_is_backed_up_in_its_own_scope(): void
    {
        $run = app(BackupService::class)->backupCentral();

        $this->assertSame('completed', $run->status);
        $this->assertSame('central', $run->scope);
        $this->assertNull($run->tenant_id);
        $this->assertSame(config('database.connections.central.database'), $run->database);
        $this->assertStringContainsString('/central-', $run->path);
    }

    public function test_tenant_uploads_are_archived_with_the_dump(): void
    {
        $root = sys_get_temp_dir().'/pokeun-files-'.uniqid();
        File::ensureDirectoryExists($root.'/tenanttest-a/app/public');
        File::put($root.'/tenanttest-a/app/public/logo.txt', 'logo');
        config(['backup.tenant_files_root' => $root]);

        try {
            $run = app(BackupService::class)->backupTenant(Tenant::findOrFail('test-a'));
        } finally {
            File::deleteDirectory($root);
        }

        $this->assertSame('completed', $run->status);
        $this->assertStringEndsWith('-files.tar.gz', $run->files_path);
        Storage::disk('backups')->assertExists($run->files_path);
        $this->assertGreaterThan(strlen(FakeDumper::CONTENT), $run->size_bytes);
    }

    public function test_a_failed_dump_is_recorded_with_a_safe_summary_and_leaves_nothing_on_the_disk(): void
    {
        $this->dumper->failOn[] = Tenant::findOrFail('test-a')->database()->getName();

        $run = app(BackupService::class)->backupTenant(Tenant::findOrFail('test-a'));

        $this->assertSame('failed', $run->status);
        $this->assertSame('pg_dump failed: connection refused', $run->error_summary);
        $this->assertNull($run->path);
        $this->assertSame([], Storage::disk('backups')->allFiles());
    }

    public function test_the_nightly_command_backs_up_everything_and_one_failure_does_not_stop_the_rest(): void
    {
        $this->dumper->failOn[] = Tenant::findOrFail('test-a')->database()->getName();

        $this->artisan('backups:run')
            ->expectsOutputToContain('[test-a] failed: pg_dump failed: connection refused')
            ->expectsOutputToContain('[test-b] ok')
            ->expectsOutputToContain('[central] ok')
            ->assertFailed();

        $this->assertSame('failed', BackupRun::query()->where('tenant_id', 'test-a')->sole()->status);
        $this->assertSame('completed', BackupRun::query()->where('tenant_id', 'test-b')->sole()->status);
        $this->assertSame('completed', BackupRun::query()->where('scope', 'central')->sole()->status);
    }

    public function test_one_tenant_can_be_backed_up_before_a_migration(): void
    {
        $this->artisan('backups:run', ['--tenant' => 'test-b'])->assertSuccessful();

        $this->assertSame(['test-b'], BackupRun::query()->pluck('tenant_id')->all());
        $this->artisan('backups:run', ['--tenant' => 'nope'])->assertFailed();
    }

    public function test_suspended_tenants_are_backed_up_but_provisioning_ones_are_not(): void
    {
        $suspended = Tenant::create(['id' => 'bk-susp', 'name' => 'Suspended', 'status' => Tenant::STATUS_SUSPENDED]);
        $provisioning = Tenant::create(['id' => 'bk-prov', 'name' => 'Provisioning', 'status' => Tenant::STATUS_PROVISIONING]);

        $this->artisan('backups:run')->assertSuccessful();

        $this->assertTrue(BackupRun::query()->where('tenant_id', $suspended->id)->exists());
        $this->assertFalse(BackupRun::query()->where('tenant_id', $provisioning->id)->exists());
    }

    public function test_retention_deletes_old_backups_but_always_keeps_the_newest_of_each_database(): void
    {
        $old = $this->completedRun('test-a', now()->subDays(40), 'old');
        $oldButNewest = $this->completedRun('test-b', now()->subDays(45), 'only-b');
        $recent = $this->completedRun('test-a', now()->subDays(2), 'recent');

        $this->assertSame(1, app(BackupService::class)->prune());

        Storage::disk('backups')->assertMissing('old.dump');
        $this->assertNotNull($old->fresh()->pruned_at);
        Storage::disk('backups')->assertExists('only-b.dump');
        $this->assertNull($oldButNewest->fresh()->pruned_at);
        Storage::disk('backups')->assertExists('recent.dump');
        $this->assertNull($recent->fresh()->pruned_at);

        $this->assertSame(0, app(BackupService::class)->prune());
    }

    public function test_a_drill_restores_the_newest_backup_checks_it_and_always_drops_the_scratch_database(): void
    {
        $run = app(BackupService::class)->backupTenant(Tenant::findOrFail('test-a'));

        $verified = app(BackupService::class)->drill('test-a');

        $this->assertSame($run->id, $verified->id);
        $this->assertNotNull($verified->verified_at);
        $this->assertSame('restore ok: 12 tables, 34 migrations', $verified->verified_note);
        $this->assertCount(1, $this->dumper->dropped);
        $this->assertStringStartsWith('pos_drill_', $this->dumper->dropped[0]);
        $this->artisan('backups:drill', ['tenant' => 'test-a'])->expectsOutputToContain('restore ok')->assertSuccessful();
    }

    public function test_a_drill_refuses_a_missing_backup_a_corrupted_dump_and_an_empty_restore(): void
    {
        $this->artisan('backups:drill', ['tenant' => 'test-a'])->assertFailed();

        $run = app(BackupService::class)->backupTenant(Tenant::findOrFail('test-a'));
        Storage::disk('backups')->put($run->path, 'tampered');

        try {
            app(BackupService::class)->drill('test-a');
            $this->fail('A dump that does not match its checksum must not pass a drill.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('checksum', $e->getMessage());
        }
        $this->assertNull($run->fresh()->verified_at);
        $this->assertCount(1, $this->dumper->dropped, 'The scratch database is dropped even when the drill fails.');

        Storage::disk('backups')->put($run->path, FakeDumper::CONTENT);
        $this->dumper->tables = 0;
        $this->expectException(BackupException::class);
        app(BackupService::class)->drill('test-a');
    }

    public function test_backup_status_per_database_is_fresh_stale_missing_or_failed(): void
    {
        config(['backup.stale_after_hours' => 26]);
        Tenant::query()->whereNotIn('id', ['test-a', 'test-b'])->update(['status' => Tenant::STATUS_ARCHIVED]);
        Tenant::query()->update(['created_at' => now()->subDays(30)]);
        $this->completedRun(null, now()->subHours(3), 'c');
        $this->completedRun('test-a', now()->subHours(30), 'a');
        // test-b: fresh success followed by a failed attempt.
        $this->completedRun('test-b', now()->subHours(5), 'b');
        BackupRun::create(['scope' => 'tenant', 'tenant_id' => 'test-b', 'database' => 'x', 'status' => 'failed', 'error_summary' => 'disk full', 'started_at' => now(), 'finished_at' => now()]);

        $status = app(OpsHealth::class)->backupStatuses();

        $this->assertSame('ok', $status['central']['status']);
        $this->assertSame('stale', $status['test-a']['status']);
        $this->assertSame('failed', $status['test-b']['status']);
        $this->assertSame('disk full', $status['test-b']['error']);

        BackupRun::query()->where('tenant_id', 'test-a')->delete();
        $this->assertSame('missing', app(OpsHealth::class)->backupStatuses()['test-a']['status']);

        Tenant::query()->where('id', 'test-a')->update(['created_at' => now()->subHours(2)]);
        $this->assertSame('ok', app(OpsHealth::class)->backupStatuses()['test-a']['status'], 'A tenant created today has not had its first nightly run yet.');
    }

    public function test_health_checks_fail_on_stale_backups_and_a_stopped_scheduler_and_warn_on_failed_jobs_and_no_drill(): void
    {
        $this->completedRun(null, now()->subHours(1), 'c');
        $this->freshBackupsForTestTenants();
        Cache::put(OpsHealth::HEARTBEAT_KEY, now()->timestamp);

        $checks = collect(app(OpsHealth::class)->checks())->keyBy('key');
        $this->assertSame('ok', $checks['backup.central']['status']);
        $this->assertSame('ok', $checks['backup.tenants']['status']);
        $this->assertSame('ok', $checks['scheduler']['status']);
        $this->assertSame('warn', $checks['restore_drill']['status']);

        Cache::put(OpsHealth::HEARTBEAT_KEY, now()->subMinutes(30)->timestamp);
        BackupRun::query()->where('tenant_id', 'test-a')->update(['finished_at' => now()->subDays(3)]);
        DB::connection('central')->table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'x', 'queue' => 'x', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $checks = collect(app(OpsHealth::class)->checks())->keyBy('key');
        $this->assertSame('fail', $checks['scheduler']['status']);
        $this->assertSame('fail', $checks['backup.tenants']['status']);
        $this->assertStringContainsString('test-a', $checks['backup.tenants']['message']);
        $this->assertSame('warn', $checks['failed_jobs']['status']);

        BackupRun::query()->where('tenant_id', 'test-b')->update(['verified_at' => now()->subDays(10)]);
        $this->assertSame('ok', collect(app(OpsHealth::class)->checks())->keyBy('key')['restore_drill']['status']);
    }

    public function test_ops_check_exits_nonzero_alerts_in_the_log_and_mails_once_per_distinct_failure_set(): void
    {
        config(['backup.alert_email' => 'ops@example.test', 'mail.default' => 'array']);
        Mail::purge();
        Cache::put(OpsHealth::HEARTBEAT_KEY, now()->subHours(1)->timestamp);

        $this->artisan('ops:check')->expectsOutputToContain('scheduler')->assertFailed();
        $this->artisan('ops:check')->assertFailed();

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages, 'The same failure is not mailed again the same day.');
        $this->assertStringContainsString('scheduler', $messages[0]->getOriginalMessage()->getBody()->bodyToString());
    }

    public function test_ops_check_is_quiet_and_successful_when_nothing_needs_action(): void
    {
        $this->completedRun(null, now()->subHours(1), 'c');
        $this->freshBackupsForTestTenants();
        Cache::put(OpsHealth::HEARTBEAT_KEY, now()->timestamp);

        $this->artisan('ops:check')->assertSuccessful();
    }

    public function test_the_platform_console_shows_backups_and_health(): void
    {
        $this->completedRun('test-a', now()->subHours(2), 'a');
        $operator = PlatformUser::create(['name' => 'Ops', 'email' => 'ops@pokeun.test', 'password' => 'secret-pass', 'role' => 'owner']);

        $this->actingAs($operator, 'platform')->get('http://localhost/platform')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Platform/Tenants')
                ->has('health', 5)
                ->where('health.0.key', 'backup.central')
                ->where('centralBackup.status', 'missing')
                ->where('tenants.0.backup.status', 'ok')
                ->has('tenants.0.backup.finished_at'));
    }

    public function test_backups_and_the_health_check_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());
        $backup = $events->first(fn ($e) => str_contains($e->command, 'backups:run'));

        $this->assertNotNull($backup);
        $this->assertSame('0 2 * * *', $backup->expression);
        $this->assertNotNull($events->first(fn ($e) => str_contains($e->command, 'ops:check')));
        $this->assertNotNull($events->first(fn ($e) => $e->description === 'ops-heartbeat'));
    }

    public function test_the_real_postgresql_tools_back_up_and_restore_a_tenant(): void
    {
        $dumper = new PgDumper;
        $serverMajor = intdiv((int) DB::connection('central')->selectOne('show server_version_num')->server_version_num, 10000);

        $version = trim((string) @shell_exec(config('backup.pg_dump').' --version 2>&1'));
        if (! preg_match('/(\d+)(?:\.\d+)?\s*(?:\(|$)/', $version, $m) || (int) $m[1] !== $serverMajor) {
            $this->markTestSkipped("pg_dump '{$version}' does not match server major {$serverMajor}; the CI backup/restore job covers the real tools.");
        }

        $this->app->instance(DatabaseDumper::class, $dumper);

        $run = app(BackupService::class)->backupTenant(Tenant::findOrFail('test-a'));
        $this->assertSame('completed', $run->status, (string) $run->error_summary);
        $this->assertGreaterThan(1000, $run->size_bytes);

        $verified = app(BackupService::class)->drill('test-a');
        $this->assertStringContainsString('restore ok', $verified->verified_note);
        $this->assertSame(0, (int) DB::connection('central')->selectOne("select count(*) c from pg_database where datname like 'pos_drill_%'")->c);
    }

    private function completedRun(?string $tenantId, $finishedAt, string $name): BackupRun
    {
        Storage::disk('backups')->put($name.'.dump', FakeDumper::CONTENT);

        return BackupRun::query()->create([
            'scope' => $tenantId ? 'tenant' : 'central',
            'tenant_id' => $tenantId,
            'database' => 'db',
            'status' => 'completed',
            'path' => $name.'.dump',
            'size_bytes' => strlen(FakeDumper::CONTENT),
            'checksum' => hash('sha256', FakeDumper::CONTENT),
            'started_at' => $finishedAt,
            'finished_at' => $finishedAt,
        ]);
    }

    private function freshBackupsForTestTenants(): void
    {
        Tenant::query()->whereNotIn('id', ['test-a', 'test-b'])->update(['status' => Tenant::STATUS_ARCHIVED]);
        $this->completedRun('test-a', now()->subHours(1), 'fa');
        $this->completedRun('test-b', now()->subHours(1), 'fb');
    }
}

/** Stands in for pg_dump / pg_restore: writes a small fixed file and records what it was asked to do. */
class FakeDumper implements DatabaseDumper
{
    public const CONTENT = 'PGDMP-fake-archive';

    /** @var string[] */
    public array $dumped = [];

    /** @var string[] */
    public array $dropped = [];

    /** @var string[] databases whose dump fails */
    public array $failOn = [];

    public int $tables = 12;

    public function dump(string $database, string $file): void
    {
        if (in_array($database, $this->failOn, true)) {
            throw new BackupException('pg_dump failed: connection refused');
        }

        $this->dumped[] = $database;
        file_put_contents($file, self::CONTENT);
    }

    public function verifyArchive(string $file): void {}

    public function restoreIntoNew(string $file, string $database): void {}

    public function scalar(string $database, string $sql): string
    {
        return str_contains($sql, 'information_schema') ? (string) $this->tables : (str_contains($sql, 'migrations') ? '34' : '1');
    }

    public function drop(string $database): void
    {
        $this->dropped[] = $database;
    }
}
